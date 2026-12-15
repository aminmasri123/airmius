<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TeamBulkOrderResource;
use App\Models\Club;
use App\Models\MarketplaceProduct;
use App\Models\Team;
use App\Models\TeamBulkOrder;
use App\Support\ClubPermissions;
use App\Support\Performance\ResourceReadCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeamBulkOrderController extends Controller
{
    public function index(Request $request)
    {
        if ($request->has('choices')) {
            return $this->choices($request);
        }

        $clubId = $request->integer('club_id');
        $teamId = $request->integer('team_id');
        $viewerId = $request->user()->id;
        $orders = TeamBulkOrder::query()
            ->with([
                'club:id,name,owner_id',
                'team' => fn ($teams) => $teams->select('id', 'name', 'club_id')
                    ->withExists(['users as viewer_is_member' => fn ($users) => $users->where('users.id', $viewerId)]),
                'product:id,title,sku',
                'items' => fn ($items) => $items->where('user_id', $viewerId)->with('user:id,name'),
            ])
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->whereIn('club_id', $this->accessibleClubs($request)->select('clubs.id'))
            ->when($clubId, fn ($query) => $query->where('club_id', $clubId))
            ->when($teamId, fn ($query) => $query->where('team_id', $teamId))
            ->latest('order_deadline_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ResourceReadCache::render($request, fn () => TeamBulkOrderResource::collection($orders)
            ->toResponse($request)->header('Cache-Control', 'private, no-store'));
    }

    private function accessibleClubs(Request $request): Builder
    {
        $viewerId = $request->user()->id;

        return Club::query()->where(function ($clubs) use ($request, $viewerId) {
            $clubs->where('owner_id', $request->user()->id)
                ->orWhere(function ($club) use ($viewerId) {
                    $club->whereHas('users', fn ($members) => $members->where('users.id', $viewerId)
                        ->where(fn ($status) => $status->whereNull('club_user.membership_status')
                            ->orWhereIn('club_user.membership_status', ['active', 'non_member'])))
                        ->whereDoesntHave('externalMembers', fn ($members) => $members->where('linked_user_id', $viewerId)
                            ->whereIn('membership_status', ['removal_pending', 'removal_objected']));
                });
        });
    }

    private function products(int $clubId): Builder
    {
        return MarketplaceProduct::query()
            ->where('club_id', $clubId)
            ->where('product_type', 'teamwear')
            ->where('status', 'published')
            ->where('moderation_status', 'approved');
    }

    private function choices(Request $request)
    {
        $data = $request->validate([
            'choices' => ['required', 'in:clubs,products'],
            'club_id' => ['required_if:choices,products', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        if ($data['choices'] === 'clubs') {
            $page = $this->accessibleClubs($request)->orderBy('name')->orderBy('id')
                ->paginate($this->perPage($request), ['id', 'name', 'owner_id']);
            $rows = ResourceReadCache::render($request, fn () => $page->getCollection()->map(fn ($club) => [
                'id' => $club->id,
                'name' => $club->name,
                'can_manage_shop_products' => ClubPermissions::allows($club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT),
            ]));
        } else {
            $club = $this->accessibleClubs($request)->findOrFail($data['club_id']);
            abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT), 403);
            $page = $this->products($club->id)->orderBy('title')->orderBy('id')
                ->paginate($this->perPage($request), ['id', 'title', 'club_id', 'sku']);
            $rows = $page->getCollection()->map(fn ($product) => $product->only(['id', 'title', 'club_id', 'sku']));
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'club_id' => ['required', 'integer', 'exists:clubs,id'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'marketplace_product_id' => ['required', 'integer', 'exists:marketplace_products,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'order_window_starts_at' => ['nullable', 'date'],
            'order_deadline_at' => [
                'required', 'date', 'after:now',
                ...($request->filled('order_window_starts_at') ? ['after:order_window_starts_at'] : []),
            ],
        ]);

        $club = Club::query()->findOrFail($data['club_id']);
        $team = Team::query()->where('club_id', $club->id)->findOrFail($data['team_id']);
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT), 403);

        $product = $this->products($club->id)->findOrFail($data['marketplace_product_id']);

        $unitPrice = (int) $product->price_cents;
        $fundedShare = max(0, min($unitPrice, (int) $product->teamwear_funded_share_cents));

        $order = TeamBulkOrder::query()->create([
            'club_id' => $club->id,
            'team_id' => $team->id,
            'marketplace_product_id' => $product->id,
            'created_by' => $request->user()->id,
            'status' => 'open',
            'title' => $data['title'] ?? $product->title,
            'order_window_starts_at' => $data['order_window_starts_at'] ?? now(),
            'order_deadline_at' => $data['order_deadline_at'],
            'supplier_name' => $product->teamwear_supplier,
            'supplier_reference' => $product->sku,
            'unit_price_cents' => $unitPrice,
            'funded_share_cents' => $fundedShare,
            'currency' => $product->currency ?: 'EUR',
            'price_snapshot' => [
                'product_id' => $product->id,
                'title' => $product->title,
                'sku' => $product->sku,
                'price_cents' => $unitPrice,
                'funded_share_cents' => $fundedShare,
                'currency' => $product->currency ?: 'EUR',
                'supplier' => $product->teamwear_supplier,
                'variants' => $product->variants,
                'personalization_rules' => $product->teamwear_personalization_rules,
                'captured_at' => now()->toIso8601String(),
            ],
        ]);

        return (new TeamBulkOrderResource($order->load('items.user')->loadCount('items')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, TeamBulkOrder $bulkOrder)
    {
        $this->authorizeClubAccess($request, $bulkOrder);

        $manager = ClubPermissions::allows($bulkOrder->club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT);
        $bulkOrder->load(['items' => fn ($items) => $items
            ->when(! $manager, fn ($query) => $query->where('user_id', $request->user()->id))
            ->with('user:id,name')])->loadCount('items')->loadSum('items', 'quantity');

        return (new TeamBulkOrderResource($bulkOrder))->response()->header('Cache-Control', 'private, no-store');
    }

    public function order(Request $request, TeamBulkOrder $bulkOrder)
    {
        $this->authorizeTeamMember($request, $bulkOrder);

        if (! $bulkOrder->isAcceptingOrders()) {
            throw ValidationException::withMessages([
                'order_deadline_at' => __('validation.after', ['attribute' => 'order_deadline_at', 'date' => now()->toDateTimeString()]),
            ]);
        }

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'personalization' => ['nullable', 'array'],
        ]);

        $item = DB::transaction(function () use ($bulkOrder, $request, $data) {
            return $bulkOrder->items()->updateOrCreate(
                ['user_id' => $request->user()->id],
                [
                    'quantity' => (int) $data['quantity'],
                    'personalization' => $data['personalization'] ?? null,
                    'unit_price_cents' => $bulkOrder->unit_price_cents,
                    'funded_share_cents' => $bulkOrder->funded_share_cents,
                    'payable_unit_price_cents' => max(0, $bulkOrder->unit_price_cents - $bulkOrder->funded_share_cents),
                    'currency' => $bulkOrder->currency,
                ]
            );
        });

        return response()->json([
            'data' => [
                'id' => $item->id,
                'team_bulk_order_id' => $bulkOrder->id,
                'quantity' => $item->quantity,
                'unit_price_cents' => $item->unit_price_cents,
                'funded_share_cents' => $item->funded_share_cents,
                'payable_unit_price_cents' => $item->payable_unit_price_cents,
                'currency' => $item->currency,
            ],
        ], 201);
    }

    public function supplierExport(Request $request, TeamBulkOrder $bulkOrder)
    {
        $this->authorizeClubManager($request, $bulkOrder);

        $bulkOrder->load(['team:id,name', 'club:id,name', 'items.user:id,name,email']);

        return response()->json([
            'data' => [
                'bulk_order_id' => $bulkOrder->id,
                'club' => ['id' => $bulkOrder->club_id, 'name' => $bulkOrder->club?->name],
                'team' => ['id' => $bulkOrder->team_id, 'name' => $bulkOrder->team?->name],
                'supplier' => [
                    'name' => $bulkOrder->supplier_name,
                    'reference' => $bulkOrder->supplier_reference,
                ],
                'deadline_at' => $bulkOrder->order_deadline_at?->toIso8601String(),
                'price_snapshot' => $bulkOrder->price_snapshot,
                'lines' => $bulkOrder->items->map(fn ($item) => [
                    'member_name' => $item->user?->name,
                    'member_email' => $item->user?->email,
                    'quantity' => $item->quantity,
                    'personalization' => $item->personalization,
                    'unit_price_cents' => $item->unit_price_cents,
                    'funded_share_cents' => $item->funded_share_cents,
                    'payable_unit_price_cents' => $item->payable_unit_price_cents,
                    'currency' => $item->currency,
                ])->values(),
            ],
        ]);
    }

    private function authorizeClubAccess(Request $request, TeamBulkOrder $bulkOrder): void
    {
        abort_unless($this->accessibleClubs($request)->whereKey($bulkOrder->club_id)->exists(), 404);
    }

    private function authorizeTeamMember(Request $request, TeamBulkOrder $bulkOrder): void
    {
        $this->authorizeClubAccess($request, $bulkOrder);
        abort_unless($bulkOrder->team()->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))->exists(), 403);
    }

    private function authorizeClubManager(Request $request, TeamBulkOrder $bulkOrder): void
    {
        $this->authorizeClubAccess($request, $bulkOrder);
        abort_unless(ClubPermissions::allows($bulkOrder->club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT), 403);
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->integer('per_page', 20), 1), 50);
    }
}
