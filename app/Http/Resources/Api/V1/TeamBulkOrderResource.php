<?php

namespace App\Http\Resources\Api\V1;

use App\Support\ClubPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeamBulkOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $viewerItem = $this->relationLoaded('items')
            ? $this->items->firstWhere('user_id', $viewer?->id)
            : null;
        $teamMembersCount = $this->relationLoaded('team') && $this->team
            ? (int) ($this->team->users_count ?? $this->team->users()->count())
            : null;
        $submittedCount = $this->relationLoaded('items')
            ? $this->items->count()
            : (isset($this->items_count) ? (int) $this->items_count : null);
        $completionPercent = ($teamMembersCount && $submittedCount !== null)
            ? min(100, (int) round(($submittedCount / $teamMembersCount) * 100))
            : null;

        return [
            'id' => $this->id,
            'club_id' => $this->club_id,
            'team_id' => $this->team_id,
            'marketplace_product_id' => $this->marketplace_product_id,
            'title' => $this->title,
            'status' => $this->status,
            'accepting_orders' => $this->resource->isAcceptingOrders(),
            'order_window_starts_at' => $this->order_window_starts_at?->toIso8601String(),
            'order_deadline_at' => $this->order_deadline_at?->toIso8601String(),
            'supplier_name' => $this->supplier_name,
            'supplier_reference' => $this->supplier_reference,
            'unit_price_cents' => $this->unit_price_cents,
            'funded_share_cents' => $this->funded_share_cents,
            'payable_unit_price_cents' => max(0, $this->unit_price_cents - $this->funded_share_cents),
            'currency' => $this->currency,
            'price_snapshot' => $this->price_snapshot,
            'team' => $this->whenLoaded('team', fn () => [
                'id' => $this->team?->id,
                'name' => $this->team?->name,
            ]),
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product?->id,
                'title' => $this->product?->title,
                'sku' => $this->product?->sku,
            ]),
            'items_count' => $this->whenCounted('items'),
            'team_members_count' => $teamMembersCount,
            'completion_percent' => $completionPercent,
            'total_quantity' => $this->when(
                $this->relationLoaded('items'),
                fn () => (int) ($this->items_sum_quantity ?? $this->items->sum('quantity'))
            ),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'user_id' => $item->user_id,
                'user_name' => $item->user?->name,
                'quantity' => $item->quantity,
                'personalization' => $item->personalization,
                'unit_price_cents' => $item->unit_price_cents,
                'funded_share_cents' => $item->funded_share_cents,
                'payable_unit_price_cents' => $item->payable_unit_price_cents,
                'currency' => $item->currency,
            ])->values()),
            'viewer' => [
                'can_manage' => (bool) ($viewer && ClubPermissions::allows(
                    $this->club,
                    $viewer,
                    ClubPermissions::COMMERCE_PRODUCTS_EDIT,
                )),
                'is_team_member' => (bool) ($viewer && $this->team
                    && ($this->team->viewer_is_member ?? $this->team->users()->whereKey($viewer->id)->exists())),
                'item' => $viewerItem ? [
                    'id' => $viewerItem->id,
                    'quantity' => $viewerItem->quantity,
                    'personalization' => $viewerItem->personalization,
                ] : null,
                'defaults' => $viewer ? [
                    'name' => $viewer->name,
                ] : null,
            ],
        ];
    }
}
