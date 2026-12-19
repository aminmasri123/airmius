<?php

namespace App\Http\Controllers;

use App\Http\Resources\Api\V1\CommerceOrderResource;
use App\Models\AdCampaign;
use App\Models\AdCampaignStat;
use App\Models\AdCreative;
use App\Models\AdEvent;
use App\Models\AdGroup;
use App\Models\Club;
use App\Models\CommerceCart;
use App\Models\CommerceCartItem;
use App\Models\CommerceOrder;
use App\Models\CommerceOrderItem;
use App\Models\CommerceReturnRequest;
use App\Models\CommerceShippingAddress;
use App\Models\CommerceStockMovement;
use App\Models\CommerceWarehouse;
use App\Models\LearningCourse;
use App\Models\MarketplacePayout;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use App\Models\MarketplaceProviderLocation;
use App\Models\MarketplaceProviderProfile;
use App\Models\MarketplaceSellerApplication;
use App\Models\OutfitSubscription;
use App\Models\OutfitSubscriptionPlan;
use App\Models\PaymentCheckout;
use App\Models\PayoutProfile;
use App\Models\Setting;
use App\Models\Sponsor;
use App\Models\Sport;
use App\Models\SubscriptionAddon;
use App\Models\SubscriptionAddonPurchase;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Notifications\CommerceOrderAwaitingTransfer;
use App\Notifications\CommerceOrderCompleted;
use App\Services\ClubShopOrderNumberService;
use App\Services\ClubShopProductNumberService;
use App\Services\CommerceAuditService;
use App\Services\CommerceCartService;
use App\Services\CommerceCheckoutPayloadService;
use App\Services\CommerceDocumentService;
use App\Services\CommerceLearningOrderService;
use App\Services\CommercePaymentGatewayService;
use App\Services\MarketplacePayoutService;
use App\Services\MarketplacePricingService;
use App\Services\MarketplaceProductImportService;
use App\Services\MediaOptimizer;
use App\Services\ModerationService;
use App\Services\ProviderWebhookEventService;
use App\Services\RevenueTrustService;
use App\Services\SponsorOrganizationService;
use App\Services\WebsiteRequestService;
use App\Support\AppNotification;
use App\Support\ClubPermissions;
use App\Support\CommerceOrderNotifier;
use App\Support\CommerceOrderSupport;
use App\Support\MarketplaceProductInput;
use App\Support\MarketplaceTaxonomy;
use App\Support\MarketplaceProductQualityGate;
use App\Support\MarketplaceSellerReadiness;
use App\Support\Roles;
use App\Support\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CommerceCheckoutController extends Controller
{
    public function __construct(
        private ModerationService $moderation,
        private CommerceCartService $cartService,
        private MarketplacePricingService $pricing,
        private CommerceAuditService $audit,
        private CommerceDocumentService $documents,
        private MediaOptimizer $mediaOptimizer,
        private CommerceOrderSupport $orderSupport,
        private CommerceCheckoutPayloadService $checkoutPayload,
        private CommerceLearningOrderService $learningOrders,
        private MarketplaceProductImportService $productImport,
        private MarketplacePayoutService $payouts,
        private CommercePaymentGatewayService $payments,
        private WebsiteRequestService $websiteRequests,
        private SponsorOrganizationService $sponsorOrganizations,
    ) {}

    public function index(Request $request)
    {
        $sponsorContext = $this->sponsorContext($request);
        [$products, $productsMeta] = $this->ownProductPage($request, 20);
        $sellerApplication = MarketplaceSellerApplication::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        return inertia('Auth/Dashboard/Commerce/Index', [
            'clubs' => $this->commerceClubsFor($request->user())
                ->sortBy('name')
                ->values(),
            'sports' => Sport::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'slug', 'name', 'category']),
            'learningCourses' => LearningCourse::query()
                ->where('user_id', $request->user()->id)
                ->where('status', 'published')
                ->where('is_public', true)
                ->orderBy('title')
                ->get(['id', 'title', 'status', 'is_public', 'is_free', 'price_cents']),
            'addons' => SubscriptionAddon::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'accountPlans' => $this->checkoutPayload->accountPlansFor($request),
            'products' => MarketplaceProduct::query()
                ->where('status', 'published')
                ->where('moderation_status', 'approved')
                ->where(fn ($query) => $query
                    ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                    ->orWhere('product_type', 'digital')
                    ->orWhere(fn ($query) => $query
                        ->where('manages_stock', true)
                        ->whereNotNull('stock_quantity')
                        ->where('stock_quantity', '>', 0))
                    ->orWhere('manages_stock', false))
                ->latest('id')
                ->get(),
            'outfitPlans' => OutfitSubscriptionPlan::query()
                ->with('sponsor:id,name,logo,website')
                ->where('is_active', true)
                ->where('is_public', true)
                ->orderBy('sort_order')
                ->orderBy('monthly_price_cents')
                ->get()
                ->map(fn (OutfitSubscriptionPlan $plan) => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'monthly_price_cents' => $plan->monthly_price_cents,
                    'sponsor_discount_cents' => $plan->sponsor_discount_cents,
                    'effective_monthly_price_cents' => $plan->effectiveMonthlyPriceCents(),
                    'currency' => $plan->currency,
                    'items_per_box' => $plan->items_per_box,
                    'sports' => $plan->sports ?: [],
                    'branding_type' => $plan->branding_type,
                    'sponsor' => $plan->sponsor,
                ]),
            'orders' => CommerceOrder::query()
                ->with(['orderable', 'club:id,name', 'returnRequests', 'items.orderable'])
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(function (CommerceOrder $order) {
                    $order->setAttribute('learning_course', $this->learningCourseLinkForOrder($order));
                    $order->setAttribute('support_summary', $this->orderSupport->summary($order));

                    return $order;
                }),
            'purchaseHistory' => $this->purchaseHistoryFor($request->user()),
            'myProducts' => $products,
            'myProductsMeta' => $productsMeta,
            'sellerApplication' => MarketplaceSellerApplication::query()
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->get()
                ->map(fn (MarketplaceSellerApplication $application) => MarketplaceSellerReadiness::attach($application))
                ->first(),
            'sellerReadiness' => $sellerApplication ? MarketplaceSellerReadiness::forApplication($sellerApplication) : null,
            'sellerCanSell' => $this->userCanSellInMarketplace($request->user()),
            'marketplaceCategoryCommissions' => $this->marketplaceCategoryCommissionsForSeller(),
            'returnRequests' => CommerceReturnRequest::query()
                ->with(['order.orderable', 'item'])
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->limit(20)
                ->get(),
            'myCampaigns' => $this->accessibleCampaigns($request, $sponsorContext)
                ->with(['creatives', 'groups.creatives', 'stats' => fn ($query) => $query->latest('date')->limit(30)])
                ->withExists([
                    'commerceOrders as payment_completed' => fn ($query) => $query
                        ->where('type', 'ads_campaign')
                        ->where('status', 'completed'),
                    'commerceOrders as payment_pending' => fn ($query) => $query
                        ->where('type', 'ads_campaign')
                        ->whereIn('status', ['pending', 'awaiting_transfer']),
                ])
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (AdCampaign $campaign) => $this->campaignResourceWithPreviews($campaign)),
            'sponsorOrganizations' => $this->sponsorOrganizations->organizations($request->user())
                ->map(fn (Sponsor $sponsor) => $this->sponsorOrganizationResource($request, $sponsor))
                ->values(),
            'currentSponsor' => $sponsorContext
                ? $this->sponsorOrganizationResource($request, $sponsorContext)
                : null,
            'websiteRequests' => app(\App\Services\WebsiteProjectAccess::class)->requesterProjects($request->user())
                ->with('club:id,name')
                ->latest('id')
                ->limit(10)
                ->get(),
            'payoutProfile' => PayoutProfile::query()
                ->where('user_id', $request->user()->id)
                ->first(),
            'providerProfile' => $this->marketplaceProviderProfileResource(
                MarketplaceProviderProfile::query()->where('user_id', $request->user()->id)->whereNull('club_id')->first(),
                $request->user(),
            ),
            'providerLocations' => $this->providerLocationsForUser($request->user()),
            'payoutSummary' => $this->payouts->summary($request->user()),
            'myPayouts' => MarketplacePayout::query()
                ->where('user_id', $request->user()->id)
                ->withCount('orders')
                ->latest('id')
                ->limit(20)
                ->get(),
            'cart' => $this->checkoutPayload->cartResource($request),
            'pricingCountries' => $this->checkoutPayload->pricingCountries(),
            'checkoutAddress' => $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, []),
            'profileAddress' => $this->checkoutPayload->profileAddressFor($request->user()),
            'shippingAddresses' => $this->checkoutPayload->shippingAddressesFor($request->user()),
        ]);
    }

    public function clubAdvertising(Request $request, Club $club)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::ADVERTISING_EDIT), 403);

        return response()->json(['data' => [
            'club' => $club->only(['id', 'name']),
            'clubs' => [['id' => $club->id, 'name' => $club->name, 'can_manage_advertising' => true]],
            'ads_min_budget_cents' => (int) Setting::valueFor('ads_min_budget_cents', 1000),
            'campaigns' => AdCampaign::query()->where('club_id', $club->id)->whereNull('sponsor_id')
                ->with(['creatives', 'groups.creatives', 'stats' => fn ($query) => $query->latest('date')->limit(30)])
                ->withExists([
                    'commerceOrders as payment_completed' => fn ($query) => $query->where('type', 'ads_campaign')->where('status', 'completed'),
                    'commerceOrders as payment_pending' => fn ($query) => $query->where('type', 'ads_campaign')->whereIn('status', ['pending', 'awaiting_transfer']),
                ])
                ->latest('id')->limit(100)->get()
                ->map(fn (AdCampaign $campaign) => $this->campaignResourceWithPreviews($campaign)),
        ]]);
    }

    public function clubShop(Request $request, Club $club)
    {
        abort_unless(ClubPermissions::allows($club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT), 403);
        $active = app(\App\Services\PlanFeatureService::class)->allows($club, 'club_commerce');
        $clubProducts = fn ($query) => $query->where('club_id', $club->id)->where('is_club_shop_product', true);
        $orders = CommerceOrder::query()->whereIn('type', ['marketplace_product', 'marketplace_cart'])
            ->where(fn ($query) => $query->whereHasMorph('orderable', [MarketplaceProduct::class], $clubProducts)
                ->orWhereHas('items', fn ($items) => $items->where('shop_club_id', $club->id)))
            ->with(['items.orderable', 'orderable', 'returnRequests', 'user:id,name,email'])
            ->latest('id')->limit(100)->get();
        abort_unless($active || $orders->isNotEmpty(), 403);
        $profile = MarketplaceProviderProfile::where('club_id', $club->id)->first();
        $data = [
            'club' => $club->only('id', 'name'),
            'can_manage_bank' => $canManageBank = ClubPermissions::allows($club, $request->user(), ClubPermissions::FINANCE_MANAGE),
            'bank_account' => $canManageBank ? \App\Models\ClubPayoutAccount::where('club_id', $club->id)->latest('id')->first(['holder', 'last_four', 'status']) : null,
            'active' => $active,
            'seller_can_sell' => $active && ($club->verification_status === 'verified' || $this->userCanSellInMarketplace($request->user())),
            'products' => $active ? $clubProducts(MarketplaceProduct::query())->latest('id')->get() : [],
            'provider_profile' => $active ? $this->marketplaceProviderProfileResource($profile) : null,
            'provider_locations' => $active && $profile ? $profile->locations()->orderBy('sort_order')->get()
                ->map(fn ($location) => $this->marketplaceProviderLocationResource($location)) : [],
            'orders' => $orders->map(fn ($order) => $this->sellerOrderResource($order, $request->user(), $club)),
        ];
        return $request->routeIs('auth.club-shop')
            ? Inertia::render('Auth/Dashboard/ClubCockpit/Shop', $data)
            : response()->json(['data' => $data]);
    }

    public function fulfillClubShopItem(Request $request, Club $club, CommerceOrderItem $item)
    {
        abort_unless((int) $item->shop_club_id === (int) $club->id
            && ClubPermissions::allows($club, $request->user(), ClubPermissions::COMMERCE_PRODUCTS_EDIT), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'prepared', 'shipped', 'delivered'])]]);
        $item->club_fulfillment_status = $data['status'];
        if ($item->isDirty('club_fulfillment_status')) {
            $item->club_delivered_at = $data['status'] === 'delivered' ? now() : null;
        }
        $item->save();
        return $request->expectsJson() ? response()->json(['data' => $item->only('id', 'club_fulfillment_status')]) : back();
    }

    private function ownProductPage(Request $request, int $perPage): array
    {
        $query = MarketplaceProduct::query()->where('user_id', $request->user()->id);
        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, $request->integer('products_page', 1)));
        $products = $query->with(['inventories.warehouse:id,name,country_code,city,postal_code'])
            ->withCount('stockMovements')
            ->latest('id')
            ->forPage($page, $perPage)
            ->get();

        return [$products, [
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
        ]];
    }

    public function sellerDashboard(Request $request)
    {
        $user = $request->user();
        $sponsorContext = $this->sponsorContext($request);
        $sellerApplication = MarketplaceSellerApplication::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        // Keep the original first 100 products for clients without pagination.
        [$products, $productsMeta] = $this->ownProductPage(
            $request,
            min(100, max(1, $request->integer('products_per_page', 100))),
        );

        $orders = CommerceOrder::query()
            ->with([
                'user:id,name,email',
                'items.orderable',
                'returnRequests',
                'orderable',
            ])
            ->whereIn('type', ['marketplace_product', 'marketplace_cart'])
            ->where(function ($query) use ($user) {
                $query
                    ->whereHasMorph(
                        'orderable',
                        [MarketplaceProduct::class],
                        fn ($product) => $product->where('user_id', $user->id),
                    )
                    ->orWhereHas('items', fn ($items) => $items
                        ->where('orderable_type', MarketplaceProduct::class)
                        ->whereHasMorph(
                            'orderable',
                            [MarketplaceProduct::class],
                            fn ($product) => $product->where('user_id', $user->id),
                        ));
            })
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (CommerceOrder $order) => $this->sellerOrderResource($order, $user));

        return response()->json([
            'data' => [
                'seller_application' => $sellerApplication
                    ? MarketplaceSellerReadiness::attach($sellerApplication)
                    : null,
                'seller_readiness' => $sellerApplication
                    ? MarketplaceSellerReadiness::forApplication($sellerApplication)
                    : null,
                'seller_can_sell' => $this->userCanSellInMarketplace($user),
                'category_commissions' => $this->marketplaceCategoryCommissionsForSeller(),
                'products' => $products,
                'products_meta' => $productsMeta,
                'orders' => $orders,
                'payout_profile' => PayoutProfile::query()
                    ->where('user_id', $user->id)
                    ->first(),
                'payout_summary' => $this->payouts->summary($user),
                'payouts' => MarketplacePayout::query()
                    ->where('user_id', $user->id)
                    ->withCount('orders')
                    ->latest('id')
                    ->limit(100)
                    ->get(),
                'provider_profile' => $this->marketplaceProviderProfileResource(
                    MarketplaceProviderProfile::query()->where('user_id', $user->id)->whereNull('club_id')->first(),
                    $user,
                ),
                'provider_locations' => $this->providerLocationsForUser($user),
                'campaigns' => $this->accessibleCampaigns($request, $sponsorContext)
                    ->with([
                        'creatives',
                        'groups.creatives',
                        'stats' => fn ($query) => $query->latest('date')->limit(30),
                    ])
                    ->withExists([
                        'commerceOrders as payment_completed' => fn ($query) => $query
                            ->where('type', 'ads_campaign')
                            ->where('status', 'completed'),
                        'commerceOrders as payment_pending' => fn ($query) => $query
                            ->where('type', 'ads_campaign')
                            ->whereIn('status', ['pending', 'awaiting_transfer']),
                    ])
                    ->latest('id')
                    ->limit(100)
                    ->get()
                    ->map(fn (AdCampaign $campaign) => $this->campaignResourceWithPreviews($campaign)),
                'sponsor_organizations' => $this->sponsorOrganizations->organizations($user)
                    ->map(fn (Sponsor $sponsor) => $this->sponsorOrganizationResource($request, $sponsor))
                    ->values(),
                'current_sponsor' => $sponsorContext
                    ? $this->sponsorOrganizationResource($request, $sponsorContext)
                    : null,
                'website_requests' => app(\App\Services\WebsiteProjectAccess::class)->requesterProjects($user)
                    ->with('club:id,name')
                    ->latest('id')
                    ->limit(50)
                    ->get(),
                'clubs' => $this->commerceClubsFor($user)
                    ->sortBy('name')
                    ->values(),
                'ads_min_budget_cents' => (int) Setting::valueFor('ads_min_budget_cents', 1000),
            ],
        ]);
    }

    public function cart(Request $request)
    {
        if ($request->expectsJson()) {
            $preview = $request->validate([
                'coupon_code' => ['nullable', 'string', 'max:80'],
                'shipping_country' => ['nullable', 'string', 'size:2'],
                'shipping_state' => ['nullable', 'string', 'max:80'],
                'shipping_postal_code' => ['nullable', 'string', 'max:30'],
                'shipping_city' => ['nullable', 'string', 'max:120'],
                'customer_type' => ['nullable', Rule::in(['consumer', 'business'])],
                'customer_company' => ['nullable', 'string', 'max:255'],
                'customer_vat_id' => ['nullable', 'string', 'max:40'],
            ]);

            return response()->json([
                'data' => [
                    'cart' => $this->checkoutPayload->cartResource($request, $preview),
                    'pricing_countries' => $this->checkoutPayload->pricingCountries(),
                    'checkout_address' => $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, []),
                    'profile_address' => $this->checkoutPayload->profileAddressFor($request->user()),
                    'shipping_addresses' => $this->checkoutPayload->shippingAddressesFor($request->user()),
                    'payment_providers' => ['stripe', 'paypal', 'bank_transfer'],
                ],
            ]);
        }

        return inertia('Auth/Dashboard/Commerce/Cart', [
            'authUser' => $request->user() ? [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ] : null,
            'cart' => $this->checkoutPayload->cartResource($request),
            'pricingCountries' => $this->checkoutPayload->pricingCountries(),
            'checkoutAddress' => $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, []),
            'profileAddress' => $this->checkoutPayload->profileAddressFor($request->user()),
            'shippingAddresses' => $this->checkoutPayload->shippingAddressesFor($request->user()),
            'marketplaceVisuals' => $this->marketplaceVisuals(),
        ]);
    }

    private function commerceClubsFor(User $user)
    {
        $permissions = [
            'can_purchase_addons' => ClubPermissions::COMMERCE_ADDONS_PURCHASE,
            'can_manage_shop_products' => ClubPermissions::COMMERCE_PRODUCTS_EDIT,
            'can_manage_advertising' => ClubPermissions::ADVERTISING_EDIT,
            'can_request_website' => ClubPermissions::WEBSITE_REQUEST_CREATE,
        ];

        return Club::query()
            ->when(! $user->hasAnyRole(Roles::FULL_ACCESS), function ($query) use ($user) {
                $query->where(function ($clubQuery) use ($user) {
                    $clubQuery
                        ->where('owner_id', $user->id)
                        ->orWhereHas('users', fn ($memberQuery) => $memberQuery->where('users.id', $user->id));
                });
            })
            ->get(['id', 'name', 'owner_id'])
            ->map(function (Club $club) use ($user, $permissions) {
                foreach ($permissions as $attribute => $permission) {
                    $club->setAttribute($attribute, ClubPermissions::allows($club, $user, $permission));
                }

                return $club;
            })
            ->filter(fn (Club $club) => collect(array_keys($permissions))->contains(
                fn (string $attribute) => (bool) $club->getAttribute($attribute),
            ))
            ->values();
    }

    private function authorizedCommerceClub(Request $request, mixed $clubId, string $permission): ?Club
    {
        if (blank($clubId)) {
            return null;
        }

        $club = Club::query()->find($clubId);

        if (! $club || ! ClubPermissions::allows($club, $request->user(), $permission)) {
            throw ValidationException::withMessages([
                'club_id' => __('commerce.validation.club_unauthorized'),
            ]);
        }

        return $club;
    }

    private function userCanSellInMarketplace(User $user): bool
    {
        return MarketplaceSellerApplication::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->exists();
    }

    private function marketplaceCategoryCommissionsForSeller(): array
    {
        $labels = [
            'equipment' => 'Sportgeräte & Equipment',
            'apparel' => 'Bekleidung & Schuhe',
            'nutrition' => 'Ernährung & Supplements',
            'accessories' => 'Zubehör',
            'digital_products' => 'Digitale Produkte',
            'product' => 'Sonstige Produkte',
            'course' => 'Kurse / E-Learning',
            'camp' => 'Camps',
            'service' => 'Services / Airmius intern',
            'outfit_subscription' => 'Outfit-Abo',
        ];

        $raw = Setting::valueFor('marketplace_category_commissions', '{}');
        $configured = is_array($raw) ? $raw : json_decode((string) $raw, true);
        $configured = is_array($configured) ? $configured : [];
        $labelRaw = Setting::valueFor('marketplace_category_labels', '{}');
        $customLabels = is_array($labelRaw) ? $labelRaw : json_decode((string) $labelRaw, true);
        $customLabels = is_array($customLabels) ? $customLabels : [];
        $labels = array_merge($labels, $customLabels);
        $default = max(0, min(100, (int) Setting::valueFor('marketplace_default_commission_percent', 10)));

        return collect($labels)
            ->map(fn (string $label, string $category) => [
                'category' => $category,
                'label' => $label,
                'commission_percent' => max(0, min(100, (int) ($configured[$category] ?? $default))),
            ])
            ->values()
            ->all();
    }

    private function campaignResourceWithPreviews(AdCampaign $campaign): AdCampaign
    {
        $campaign->setAttribute(
            'preview_image_url',
            UploadStorage::url($campaign->creative_image_path) ?: $campaign->creative_image_url
        );

        $campaign->creatives->each(function (AdCreative $creative): void {
            $creative->setAttribute(
                'preview_image_url',
                UploadStorage::url($creative->creative_image_path) ?: $creative->creative_image_url
            );
        });

        $campaign->groups->each(function (AdGroup $group): void {
            $group->creatives->each(function (AdCreative $creative): void {
                $creative->setAttribute(
                    'preview_image_url',
                    UploadStorage::url($creative->creative_image_path) ?: $creative->creative_image_url
                );
            });
        });

        return $campaign;
    }

    public function storePayoutProfile(Request $request)
    {
        $data = $request->validate([
            'account_holder' => ['nullable', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:34'],
            'bic' => ['nullable', 'string', 'max:20'],
            'paypal_email' => ['nullable', 'email', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'tax_status' => ['nullable', Rule::in(['taxable', 'small_business', 'private_occasional', 'tax_exempt'])],
            'beneficial_owner_confirmed' => ['sometimes', 'accepted'],
            'payout_terms_accepted' => ['sometimes', 'accepted'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_if(blank($data['iban'] ?? null) && blank($data['paypal_email'] ?? null), 422, __('commerce.validation.payout_method_required'));

        $acceptsCurrentTerms = ($data['payout_terms_accepted'] ?? false) !== false;
        unset($data['payout_terms_accepted']);
        $data['country_code'] = filled($data['country_code'] ?? null)
            ? strtoupper((string) $data['country_code'])
            : null;
        $data['beneficial_owner_confirmed'] = (bool) ($data['beneficial_owner_confirmed'] ?? false);
        $data['terms_version'] = $acceptsCurrentTerms ? RevenueTrustService::CONTRACT_VERSION : null;
        $data['terms_accepted_at'] = $acceptsCurrentTerms ? now() : null;

        $profile = PayoutProfile::query()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [...$data, 'status' => 'review', 'verified_by' => null, 'verified_at' => null],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.payout_profile_saved'),
                'data' => $profile->fresh(),
            ]);
        }

        return back()->with('success', __('commerce.flash.payout_profile_saved'));
    }

    public function storeProviderProfile(Request $request)
    {
        $data = $request->validate($this->providerProfileRules());
        $profile = $this->providerProfileForRequest($request);

        $profile->forceFill([
            ...$data,
            'provider_type' => $profile->club_id ? 'club' : $data['provider_type'],
            'legal_country' => strtoupper((string) ($data['legal_country'] ?? 'DE')),
            'status' => 'active',
        ])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.provider_profile_saved'),
                'data' => $this->marketplaceProviderProfileResource($profile->fresh(), $request->user()),
            ]);
        }

        return back()->with('success', __('commerce.flash.provider_profile_saved_web'));
    }

    public function storeProviderLocation(Request $request)
    {
        $profile = $this->providerProfileForRequest($request);
        $data = $request->validate($this->providerLocationRules());

        $location = $profile->locations()->create([
            ...$data,
            'country' => strtoupper((string) ($data['country'] ?? 'DE')),
            'sort_order' => ((int) MarketplaceProviderLocation::query()
                ->where('marketplace_provider_profile_id', $profile->id)
                ->max('sort_order')) + 1,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.location_saved'),
                'data' => $this->marketplaceProviderLocationResource($location),
            ], 201);
        }

        return back()->with('success', __('commerce.flash.location_saved_web'));
    }

    public function updateProviderLocation(Request $request, MarketplaceProviderLocation $location)
    {
        $this->authorizeProviderLocation($request, $location);
        $data = $request->validate($this->providerLocationRules());

        $location->forceFill([
            ...$data,
            'country' => strtoupper((string) ($data['country'] ?? 'DE')),
        ])->save();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.location_updated'),
                'data' => $this->marketplaceProviderLocationResource($location->fresh()),
            ]);
        }

        return back()->with('success', __('commerce.flash.location_updated'));
    }

    public function destroyProviderLocation(Request $request, MarketplaceProviderLocation $location)
    {
        $this->authorizeProviderLocation($request, $location);
        $location->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.location_removed'),
            ]);
        }

        return back()->with('success', __('commerce.flash.location_removed'));
    }

    public function requestPayout(Request $request)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['bank_transfer', 'paypal'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $profile = PayoutProfile::query()
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $profile || $profile->status !== 'approved') {
            throw ValidationException::withMessages([
                'payout' => __('commerce.validation.payout_profile_required'),
            ]);
        }

        $payout = $this->payouts->create(
            $request->user(),
            $data['method'],
            $data['notes'] ?? null,
            'requested',
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.payout_requested'),
                'data' => $payout,
            ], 201);
        }

        return back()->with('success', __('commerce.flash.payout_requested_web'));
    }

    public function storeSellerApplication(Request $request)
    {
        $existing = MarketplaceSellerApplication::query()
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existing?->status === 'approved') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('commerce.flash.seller_approved'),
                    'data' => MarketplaceSellerReadiness::attach($existing),
                ]);
            }

            return back()->with('success', __('commerce.flash.seller_approved'));
        }

        $data = $request->validate([
            'applicant_type' => ['required', Rule::in(['private', 'business', 'club'])],
            'business_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'rule_product_truth' => ['accepted'],
            'rule_rights' => ['accepted'],
            'rule_shipping_returns' => ['accepted'],
            'rule_commission' => ['accepted'],
            'rule_data_privacy' => ['accepted'],
        ]);

        $application = MarketplaceSellerApplication::query()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'applicant_type' => $data['applicant_type'],
                'business_name' => $data['business_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'accepted_rules' => [
                    'product_truth' => true,
                    'rights' => true,
                    'shipping_returns' => true,
                    'commission' => true,
                    'data_privacy' => true,
                    'accepted_at' => now()->toISOString(),
                ],
                'verification_version' => RevenueTrustService::CONTRACT_VERSION,
                'verification_snapshot' => null,
                'status' => 'pending',
                'review_note' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.seller_submitted'),
                'data' => MarketplaceSellerReadiness::attach($application->fresh()),
            ], 201);
        }

        return back()->with('success', __('commerce.flash.seller_submitted_web'));
    }

    public function storeAddon(Request $request, SubscriptionAddon $addon)
    {
        abort_unless($addon->is_active, 404);

        $data = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'billing_interval' => ['required', Rule::in(['monthly', 'yearly'])],
            'club_id' => ['nullable', Rule::exists('clubs', 'id')],
            'accepted_terms' => ['accepted'],
        ]);

        $club = $this->authorizedCommerceClub(
            $request,
            $data['club_id'] ?? null,
            ClubPermissions::COMMERCE_ADDONS_PURCHASE,
        );
        $targetActor = $addon->target_actor ?: 'verein';

        if ($targetActor === 'verein' && ! $club) {
            throw ValidationException::withMessages([
                'club_id' => __('commerce.validation.addon_club_required'),
            ]);
        }

        if ($targetActor !== 'verein' && $club) {
            throw ValidationException::withMessages([
                'club_id' => __('commerce.validation.addon_personal_only'),
            ]);
        }

        $amount = $data['billing_interval'] === 'yearly'
            ? (int) $addon->yearly_price_cents
            : (int) $addon->monthly_price_cents;

        $order = DB::transaction(function () use ($request, $club, $addon, $data, $amount) {
            $order = CommerceOrder::create([
                'user_id' => $request->user()->id,
                'club_id' => $club?->id,
                'orderable_type' => $addon::class,
                'orderable_id' => $addon->id,
                'type' => 'addon',
                'provider' => $data['provider'],
                'billing_interval' => $data['billing_interval'],
                'amount_cents' => $amount,
                'currency' => 'EUR',
                'status' => 'pending',
            ]);
            $order->items()->create([
                'orderable_type' => $addon::class,
                'orderable_id' => $addon->id,
                'title' => $addon->name,
                'quantity' => 1,
                'unit_gross_cents' => $amount,
                'net_cents' => $amount,
                'total_cents' => $amount,
                'currency' => 'EUR',
                'is_shippable' => false,
            ]);

            return $order;
        });

        return $this->startCheckout($order);
    }

    public function storeProduct(Request $request, MarketplaceProduct $product)
    {
        abort_unless($product->shopAcceptsOrders(), 404);
        abort_unless($product->status === 'published' && $product->moderation_status === 'approved', 404);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'accepted_terms' => ['accepted'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'shipping_country' => ['nullable', 'string', 'size:2'],
            'shipping_state' => ['nullable', 'string', 'max:80'],
            'shipping_postal_code' => ['nullable', 'string', 'max:30'],
            'shipping_city' => ['nullable', 'string', 'max:120'],
            'shipping_street' => ['nullable', 'string', 'max:180'],
            'shipping_house_number' => ['nullable', 'string', 'max:40'],
            'customer_type' => ['nullable', Rule::in(['consumer', 'business'])],
            'customer_company' => ['nullable', 'string', 'max:255'],
            'customer_vat_id' => ['nullable', 'string', 'max:40'],
            'save_shipping_address' => ['boolean'],
            'shipping_address_label' => ['nullable', 'string', 'max:80'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);
        $request->validate(['variant_key' => ['nullable', 'string', 'max:64']]);
        $variantKey = trim((string) $request->input('variant_key', ''));
        $product = $product->forVariant($variantKey);
        $quantity = (int) ($data['quantity'] ?? 1);
        $shippingAddress = $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, $data);
        if (! $this->cartService->hasSellableStock($product, $shippingAddress['country'], $quantity)) {
            throw ValidationException::withMessages([
                'quantity' => __('commerce.validation.stock_unavailable'),
            ]);
        }
        $fulfillmentInventory = $this->cartService->fulfillmentInventoryFor($product, $shippingAddress['country'], $quantity);

        $this->saveShippingAddressIfRequested($request, $data, $shippingAddress);
        $quote = $this->pricing->quoteForRequest($product, $request, $shippingAddress['country'], [
            ...$shippingAddress,
            'origin_country' => $fulfillmentInventory?->warehouse?->country_code,
        ]);
        $quote = $this->cartService->quoteWithQuantity($quote, $quantity);
        $quote = $this->learningOrders->applyCoupon($product, $quote, $data['coupon_code'] ?? null);
        $quote['variant_key'] = $product->getAttribute('selected_variant_key') ?? '';
        $quote['fulfillment_inventory'] = $fulfillmentInventory ? [
            'id' => $fulfillmentInventory->id,
            'commerce_warehouse_id' => $fulfillmentInventory->commerce_warehouse_id,
            'country_code' => $fulfillmentInventory->country_code,
        ] : null;
        $customer = $this->checkoutPayload->customerFromData($data);

        $order = DB::transaction(function () use ($request, $product, $data, $quote, $customer, $shippingAddress, $quantity) {
            $order = CommerceOrder::create([
                'user_id' => $request->user()->id,
                'club_id' => $product->club_id,
                'orderable_type' => $product::class,
                'orderable_id' => $product->id,
                'type' => 'marketplace_product',
                'provider' => $data['provider'],
                ...$this->checkoutPayload->orderAmountsFromQuote($quote),
                'commission_cents' => $this->pricing->commissionCents($product, (int) $quote['item_gross_cents']),
                'currency' => $quote['currency'],
                'tax_country' => $quote['country'],
                'tax_rate_percent' => $quote['tax_rate'],
                'customer_type' => $customer['type'],
                'customer_company' => $customer['company'] ?: null,
                'customer_vat_id' => $customer['vat_id'] ?: null,
                'customer_vat_is_valid' => $customer['vat_id'] ? $customer['vat_id_is_valid'] : null,
                'customer_vat_validated_at' => $customer['vat_id'] ? now() : null,
                'status' => 'pending',
                'payload' => ['pricing' => $quote, 'shipping_address' => $shippingAddress],
            ]);
            $this->createOrderItem($order, $product, $quote, $quantity);

            return $order;
        });
        app(CommerceOrderNotifier::class)->notifySalesRecipients($order);
        $this->rememberMarketplaceInterest($request, $product, 'checkout_started');
        $this->trackAttributedAdConversion($request, 'checkout_started', (int) ($quote['gross_cents'] ?? $order->amount_cents), [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_category' => $product->category,
            'quantity' => $quantity,
        ]);

        return $this->startCheckout($order);
    }

    public function addCartItem(Request $request, MarketplaceProduct $product)
    {
        abort_unless(
            $product->status === 'published' && $product->moderation_status === 'approved',
            404,
        );
        $request->validate(['variant_key' => ['nullable', 'string', 'max:64']]);
        $variantKey = trim((string) $request->input('variant_key', ''));
        $product = $product->forVariant($variantKey);
        $country = strtoupper((string) ($request->user()?->country ?: 'DE'));
        abort_unless($this->cartService->hasSellableStock($product, $country), 404);

        $data = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $cart = $this->cartService->cartFor($request->user());
        $quantity = (int) ($data['quantity'] ?? 1);
        $item = $cart->items()->firstOrNew(['marketplace_product_id' => $product->id, 'variant_key' => $variantKey]);
        $item->quantity = (int) $item->quantity + $quantity;

        if (! $this->cartService->hasSellableStock($product, $country, (int) $item->quantity)) {
            throw ValidationException::withMessages([
                'quantity' => __('commerce.validation.stock_unavailable'),
            ]);
        }

        $item->save();
        $this->rememberMarketplaceInterest($request, $product, 'cart_add');
        $this->trackAttributedAdConversion($request, 'cart_add', (int) $product->price_cents, [
            'product_id' => $product->id,
            'product_category' => $product->category,
            'quantity' => $quantity,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->checkoutPayload->cartResource($request),
                'message' => __('commerce.flash.cart_added'),
            ], 201);
        }

        return back()->with('success', __('commerce.flash.cart_added'));
    }

    public function updateCartItem(Request $request, CommerceCartItem $item)
    {
        abort_unless((int) $item->cart->user_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = $item->product?->forVariant($item->variant_key);
        $country = strtoupper((string) ($request->user()?->country ?: 'DE'));
        abort_unless($product && $this->cartService->hasSellableStock($product, $country), 404);
        if (! $this->cartService->hasSellableStock($product, $country, (int) $data['quantity'])) {
            throw ValidationException::withMessages([
                'quantity' => __('commerce.validation.stock_unavailable'),
            ]);
        }

        $item->update(['quantity' => (int) $data['quantity']]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->checkoutPayload->cartResource($request),
                'message' => __('commerce.flash.cart_updated'),
            ]);
        }

        return back()->with('success', __('commerce.flash.cart_updated'));
    }

    public function removeCartItem(Request $request, CommerceCartItem $item)
    {
        abort_unless((int) $item->cart->user_id === (int) $request->user()->id, 403);
        $item->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->checkoutPayload->cartResource($request),
                'message' => __('commerce.flash.cart_removed'),
            ]);
        }

        return back()->with('success', __('commerce.flash.cart_removed'));
    }

    private function guestCartModel(Request $request): \App\Models\CommerceCart
    {
        $data = $request->validate([
            'items' => ['present', 'array', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_key' => ['nullable', 'string', 'max:64'],
            'items.*.cart_item_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        $products = MarketplaceProduct::query()->whereKey(collect($data['items'])->pluck('product_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($request->routeIs('api.v1.public.commerce.cart.checkout') && $products->contains('is_shippable', true)) {
            $request->validate([
                'shipping_country' => ['required', 'string', 'size:2'],
                'shipping_postal_code' => ['required', 'string', 'max:30'],
                'shipping_city' => ['required', 'string', 'max:120'],
                'shipping_street' => ['required', 'string', 'max:180'],
                'shipping_house_number' => ['required', 'string', 'max:40'],
            ]);
        }
        $country = strtoupper($request->input('shipping_country', 'DE'));
        $items = collect($data['items'])->map(function ($entry) use ($products, $country) {
            $product = $products->get($entry['product_id'])?->forVariant($entry['variant_key'] ?? '');
            abort_unless($product && $product->status === 'published' && $product->moderation_status === 'approved'
                && $this->cartService->hasSellableStock($product, $country, $entry['quantity']), 422, __('commerce.validation.product_unavailable', ['product' => $product?->title ?? '']));
            if ($product->learning_course_id) {
                throw ValidationException::withMessages(['items' => 'Bitte melde dich für den Kauf eines Kurses an, damit er deinem Konto zugeordnet werden kann.']);
            }
            $item = new CommerceCartItem(['marketplace_product_id' => $product->id, 'quantity' => $entry['quantity'], 'variant_key' => $entry['variant_key'] ?? '']);
            $item->id = $entry['cart_item_id'] ?? $product->id;
            return $item->setRelation('product', $product);
        });
        return (new \App\Models\CommerceCart())->setRelation('items', $items);
    }

    public function guestCart(Request $request)
    {
        $data = $request->validate([
            'shipping_country' => ['nullable', 'string', 'size:2'],
            'shipping_state' => ['nullable', 'string', 'max:80'],
            'shipping_postal_code' => ['nullable', 'string', 'max:30'],
            'shipping_city' => ['nullable', 'string', 'max:120'],
            'customer_type' => ['nullable', Rule::in(['consumer', 'business'])],
            'customer_company' => ['nullable', 'string', 'max:255'],
            'customer_vat_id' => ['nullable', 'string', 'max:40'],
            'coupon_code' => ['nullable', 'string', 'max:80'],
        ]);
        $address = $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, $data);
        return response()->json(['data' => [
            'cart' => $this->cartService->resourceForCart($this->guestCartModel($request), $address, $this->checkoutPayload->customerFromData($data), $data['coupon_code'] ?? null),
            'pricing_countries' => $this->checkoutPayload->pricingCountries(),
            'checkout_address' => $address,
            'shipping_addresses' => [],
            'payment_providers' => array_column(app(PublicMarketplaceController::class)->paymentProviders(), 'value'),
        ]]);
    }

    public function guestOrder(Request $request, CommerceOrder $order, string $token)
    {
        abort_unless($order->user_id === null && filled($order->access_token) && hash_equals($order->access_token, $token), 404);
        $response = $this->orderJsonResponse($order->load(['club', 'items.orderable', 'returnRequests']));
        $payload = $response->getData(true);
        $payload['data']['guest_status_url'] = $this->payments->orderRoute($order, 'success');
        return $response->setData($payload);
    }

    public function checkoutCart(Request $request)
    {
        $guest = $request->routeIs('api.v1.public.commerce.cart.checkout');
        if (! $guest && $request->user()) {
            \App\Support\GuardianConsentState::sync($request->user());
            abort_if($request->user()->fresh()->hasRole('minor_pending_consent'), 403, __('server.guardian.consent_required'));
        }
        $data = $request->validate([
            'quote_token' => ['sometimes', 'required', 'string', 'size:64'],
            'guest_name' => [$guest ? 'required' : 'nullable', 'string', 'max:255'],
            'guest_email' => [$guest ? 'required' : 'nullable', 'email', 'max:255'],
            'coupon_code' => ['nullable', 'string', 'max:80'],
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'accepted_terms' => ['accepted'],
            'shipping_country' => ['nullable', 'string', 'size:2'],
            'shipping_state' => ['nullable', 'string', 'max:80'],
            'shipping_postal_code' => ['nullable', 'string', 'max:30'],
            'shipping_city' => ['nullable', 'string', 'max:120'],
            'shipping_street' => ['nullable', 'string', 'max:180'],
            'shipping_house_number' => ['nullable', 'string', 'max:40'],
            'customer_type' => ['nullable', Rule::in(['consumer', 'business'])],
            'customer_company' => ['nullable', 'string', 'max:255'],
            'customer_vat_id' => ['nullable', 'string', 'max:40'],
            'save_shipping_address' => ['nullable', 'boolean'],
            'shipping_address_label' => ['nullable', 'string', 'max:120'],
        ]);

        if ($guest) {
            abort_unless(in_array($data['provider'], array_column(app(PublicMarketplaceController::class)->paymentProviders(), 'value'), true), 422);
        }
        $cart = $guest ? null : $this->cartService->cartFor($request->user());
        $shippingAddress = $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, $data);
        $customer = $this->checkoutPayload->customerFromData($data);

        [$order, $summary] = DB::transaction(function () use ($request, $cart, $data, $shippingAddress, $customer, $guest) {
            $lockedCart = $guest ? $this->guestCartModel($request) : CommerceCart::query()->lockForUpdate()->findOrFail($cart->id);
            $items = $guest ? $lockedCart->items : $lockedCart->items()->lockForUpdate()->get();
            abort_if($items->isEmpty(), 422, __('commerce.validation.cart_empty'));

            $products = MarketplaceProduct::query()
                ->whereKey($items->pluck('marketplace_product_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($items as $item) {
                $product = $products->get($item->marketplace_product_id)?->forVariant($item->variant_key);
                abort_unless(
                    $product
                        && $product->status === 'published'
                        && $product->moderation_status === 'approved'
                        && $this->cartService->hasSellableStock($product, $shippingAddress['country'], (int) $item->quantity),
                    422,
                    __('commerce.validation.product_unavailable', ['product' => $product?->title ?: (string) $item->marketplace_product_id]),
                );

                $item->setRelation('product', $product);
            }
            $lockedCart->setRelation('items', $items);
            $summary = $this->cartService->quote($lockedCart, $shippingAddress, $customer);
            abort_unless(count($summary['items']) === $items->count(), 422, __('commerce.validation.stock_unavailable'));
            $summary = $this->cartService->applyCoupon($summary, $data['coupon_code'] ?? null, reserve: true);

            // Older clients omit the token. Never trust a client-supplied amount.
            if (isset($data['quote_token']) && ! hash_equals($this->cartService->quoteToken($lockedCart, $summary), $data['quote_token'])) {
                $message = __('commerce.validation.quote_changed');
                // Throw inside the transaction so coupon usage is rolled back as well.
                throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                    'message' => $message,
                    'errors' => ['quote_token' => [$message]],
                    'cart' => $this->cartService->resourceFromSummary($lockedCart, $summary),
                ], 422));
            }
            if (! $guest) {
                $this->saveShippingAddressIfRequested($request, $data, $shippingAddress);
            }

            $order = CommerceOrder::create([
                ...($guest ? [
                    'guest_name' => $data['guest_name'],
                    'guest_email' => strtolower($data['guest_email']),
                    'access_token' => Str::random(64),
                ] : ['user_id' => $request->user()->id]),
                'type' => 'marketplace_cart',
                'provider' => $data['provider'],
                'item_gross_cents' => $summary['item_gross_cents'],
                'shipping_cents' => $summary['shipping_cents'],
                'net_cents' => $summary['net_cents'],
                'tax_cents' => $summary['tax_cents'],
                'amount_cents' => $summary['amount_cents'],
                'commission_cents' => $summary['commission_cents'],
                'currency' => $summary['currency'],
                'tax_country' => $summary['tax_country'],
                'tax_rate_percent' => $summary['tax_rate_percent'],
                'customer_type' => $customer['type'],
                'customer_company' => $customer['company'] ?: null,
                'customer_vat_id' => $customer['vat_id'] ?: null,
                'customer_vat_is_valid' => $customer['vat_id'] ? $customer['vat_id_is_valid'] : null,
                'customer_vat_validated_at' => $customer['vat_id'] ? now() : null,
                'status' => 'pending',
                'payload' => ['pricing' => $summary, 'shipping_address' => $shippingAddress, 'cart_id' => $lockedCart->id],
            ]);

            foreach ($summary['items'] as $item) {
                $this->createOrderItem($order, $item['product'], $item['quote'], $item['quantity']);
            }

            if (! $guest) {
                $lockedCart->items()->delete();
            }

            return [$order, $summary];
        });

        foreach ($summary['items'] as $item) {
            $this->rememberMarketplaceInterest($request, $item['product'], 'checkout_started');
        }
        app(CommerceOrderNotifier::class)->notifySalesRecipients($order);
        $this->trackAttributedAdConversion($request, 'checkout_started', (int) $summary['amount_cents'], [
            'order_id' => $order->id,
            'cart_id' => $cart?->id,
            'items' => collect($summary['items'])->map(fn ($item) => [
                'product_id' => $item['product']->id,
                'category' => $item['product']->category,
                'quantity' => $item['quantity'],
            ])->values()->all(),
        ]);

        $response = $this->startCheckout($order);
        if ($guest && $response instanceof \Illuminate\Http\JsonResponse) {
            $payload = $response->getData(true);
            $payload['data']['guest_access_token'] = $order->access_token;
            $payload['data']['guest_status_url'] = $this->payments->orderRoute($order, 'success');
            $response->setData($payload);
        }
        return $response;
    }

    public function storeOwnProduct(Request $request)
    {
        $shopClub = $request->boolean('club_shop') ? $this->authorizedShopClub($request) : null;
        if ($shopClub?->verification_status !== 'verified' && ! $this->userCanSellInMarketplace($request->user())) {
            throw ValidationException::withMessages([
                'seller_application' => 'Bitte stelle zuerst einen Shop-Antrag und warte auf die Freigabe.',
            ]);
        }

        $data = $request->validate([
            'club_id' => ['nullable', Rule::exists('clubs', 'id')],
            'learning_course_id' => [
                'nullable',
                Rule::exists('learning_courses', 'id')->where('user_id', $request->user()->id),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'attributes_text' => ['nullable', 'string', 'max:2000'],
            'attribute_options' => ['nullable', 'array', 'max:20'],
            'attribute_options.*.name' => ['nullable', 'string', 'max:80'],
            'attribute_options.*.values' => ['nullable', 'array', 'max:30'],
            'attribute_options.*.values.*' => ['nullable', 'string', 'max:80'],
            'variants' => ['nullable', 'array', 'max:80'],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'variants.*.price_cents' => ['nullable', 'integer', 'min:0'],
            'variants.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'variants.*.image_url' => ['nullable', 'url', 'max:2048'],
            'variants.*.attributes' => ['nullable', 'array', 'max:20'],
            'variants.*.attributes.*.name' => ['nullable', 'string', 'max:80'],
            'variants.*.attributes.*.value' => ['nullable', 'string', 'max:80'],
            'teamwear_supplier' => ['nullable', 'string', 'max:160'],
            'teamwear_funded_share_cents' => ['nullable', 'integer', 'min:0'],
            'teamwear_personalization_rules' => ['nullable', 'array'],
            'teamwear_personalization_rules.allowed_types' => ['nullable', 'array', 'max:3'],
            'teamwear_personalization_rules.allowed_types.*' => ['nullable', Rule::in(['name', 'initials', 'number'])],
            'teamwear_personalization_rules.requires_team_member' => ['boolean'],
            'teamwear_personalization_rules.privacy_acknowledgement_required' => ['boolean'],
            'teamwear_personalization_rules.number_min' => ['nullable', 'integer', 'min:0', 'max:999'],
            'teamwear_personalization_rules.number_max' => ['nullable', 'integer', 'min:0', 'max:999'],
            'teamwear_personalization_rules.blocked_terms' => ['nullable', 'array', 'max:50'],
            'teamwear_personalization_rules.blocked_terms.*' => ['nullable', 'string', 'max:80'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'image_urls_text' => ['nullable', 'string', 'max:4000'],
            'image_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'image_uploads' => ['nullable', 'array', 'max:8'],
            'image_uploads.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            ...MarketplaceTaxonomy::productRules($request),
            'category' => ['required', 'string', 'max:80'],
            'offer_type' => ['nullable', Rule::in(['physical_product', 'online_course', 'training_plan', 'camp', 'service'])],
            'product_type' => ['nullable', Rule::in(['single', 'variable', 'digital'])],
            'sku' => ['nullable', 'string', 'max:80'],
            'is_shippable' => ['boolean'],
            'manages_stock' => ['boolean'],
            'stock_quantity' => [
                Rule::requiredIf(fn () => $request->input('offer_type', 'physical_product') === 'physical_product'
                    && $request->input('product_type', 'single') !== 'digital'),
                'nullable',
                'integer',
                'min:1',
            ],
            'inventories' => ['nullable', 'array', 'max:20'],
            'inventories.*.country_code' => ['required_with:inventories', 'string', 'size:2'],
            'inventories.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'inventories.*.low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'inventories.*.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'inventories.*.city' => ['nullable', 'string', 'max:120'],
            'inventories.*.postal_code' => ['nullable', 'string', 'max:30'],
            'tax_class' => ['nullable', 'string', 'max:30'],
            'return_policy_type' => ['nullable', Rule::in(['standard', 'digital', 'service', 'hygiene', 'custom'])],
            'return_window_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'digital_delivery_note' => ['nullable', 'string', 'max:2000'],
            'course_outline_text' => ['nullable', 'string', 'max:4000'],
            'learning_goals_text' => ['nullable', 'string', 'max:4000'],
            'coaching_enabled' => ['boolean'],
            'coach_feedback_instructions' => ['nullable', 'string', 'max:2000'],
            'price_cents' => ['required', 'integer', 'min:0'],
        ]);

        $this->authorizedCommerceClub(
            $request,
            $data['club_id'] ?? null,
            ClubPermissions::COMMERCE_PRODUCTS_EDIT,
        );
        $attributesText = (string) ($data['attributes_text'] ?? '');
        $imageUrlsText = (string) ($data['image_urls_text'] ?? '');
        $courseOutlineText = (string) ($data['course_outline_text'] ?? '');
        $learningGoalsText = (string) ($data['learning_goals_text'] ?? '');
        $inventories = $data['inventories'] ?? [];
        $offerType = $data['offer_type'] ?? match ($data['category']) {
            'course' => 'online_course',
            'camp' => 'camp',
            'service' => 'service',
            default => 'physical_product',
        };

        if (in_array($offerType, ['online_course', 'training_plan'], true)) {
            $data['category'] = $data['category'] === 'course' ? 'course' : ($data['category'] ?: 'course');
            $data['product_type'] = 'digital';
            $data['is_shippable'] = false;
            $data['manages_stock'] = false;
            $data['stock_quantity'] = null;
        } elseif ($offerType === 'camp') {
            $data['category'] = 'camp';
            $data['learning_course_id'] = null;
        } elseif ($offerType === 'service') {
            throw ValidationException::withMessages([
                'offer_type' => 'Dienstleistungen werden aktuell nur intern von Airmius angelegt.',
            ]);
        } else {
            $data['learning_course_id'] = null;
            if (in_array($data['category'], ['course', 'camp', 'service', 'outfit_subscription'], true)) {
                $data['category'] = 'equipment';
            }
            if (($data['product_type'] ?? 'single') !== 'digital') {
                $data['manages_stock'] = true;
                $data['stock_quantity'] = max(1, (int) ($data['stock_quantity'] ?? 0));
            }
        }

        if (($data['learning_course_id'] ?? null) && $offerType !== 'online_course') {
            throw ValidationException::withMessages([
                'learning_course_id' => 'Ein Learning-Kurs kann nur mit einem Kurs / E-Learning Angebot verknüpft werden.',
            ]);
        }

        if ($data['learning_course_id'] ?? null) {
            $linkedCourse = LearningCourse::query()
                ->where('user_id', $request->user()->id)
                ->find($data['learning_course_id']);

            if (! $linkedCourse || $linkedCourse->status !== 'published' || ! $linkedCourse->is_public) {
                throw ValidationException::withMessages([
                    'learning_course_id' => 'Bitte verknüpfe nur veröffentlichte und öffentliche Lernplattform-Kurse.',
                ]);
            }
        }

        $attributeOptions = MarketplaceProductInput::normalizeAttributeOptions($data['attribute_options'] ?? []);
        $variants = MarketplaceProductInput::normalizeVariants($data['variants'] ?? [], $attributeOptions, (int) $data['price_cents']);
        $teamwearRules = MarketplaceProductInput::normalizeTeamwearPersonalizationRules($data['teamwear_personalization_rules'] ?? []);
        $teamwearConflicts = MarketplaceProductInput::teamwearPersonalizationConflicts($teamwearRules);
        if ($teamwearConflicts !== []) {
            throw ValidationException::withMessages([
                'teamwear_personalization_rules' => implode(' ', array_values($teamwearConflicts)),
            ]);
        }
        unset($teamwearRules['has_duplicate_types']);
        if (($data['teamwear_funded_share_cents'] ?? 0) > (int) $data['price_cents']) {
            throw ValidationException::withMessages([
                'teamwear_funded_share_cents' => 'Der vereinsfinanzierte Anteil darf den Verkaufspreis nicht überschreiten.',
            ]);
        }
        unset($data['attributes_text']);
        unset($data['course_outline_text']);
        unset($data['learning_goals_text']);
        unset($data['attribute_options']);
        unset($data['variants']);
        unset($data['teamwear_personalization_rules']);
        unset($data['inventories']);
        unset($data['image_urls_text']);
        unset($data['image_upload']);
        unset($data['image_uploads']);

        $galleryImages = collect(preg_split('/\r\n|\r|\n/', $imageUrlsText))
            ->map(fn (string $url) => trim($url))
            ->filter()
            ->take(12)
            ->values()
            ->all();

        if ($request->hasFile('image_upload')) {
            $stored = app(MediaOptimizer::class)->store($request->file('image_upload'), 'marketplace/products');
            $data['image_url'] = UploadStorage::url($stored['path']);
        }

        foreach ($request->file('image_uploads', []) as $file) {
            if (! $file) {
                continue;
            }

            $stored = app(MediaOptimizer::class)->store($file, 'marketplace/products');
            $galleryImages[] = UploadStorage::url($stored['path']);
        }

        $galleryImages = collect([$data['image_url'] ?? null, ...$galleryImages])
            ->filter()
            ->unique()
            ->take(12)
            ->values()
            ->all();
        $data['gallery_images'] = $galleryImages;
        $data['image_url'] = ($data['image_url'] ?? null) ?: ($galleryImages[0] ?? null);

        $product = DB::transaction(function () use ($request, $data, $attributesText, $attributeOptions, $variants, $teamwearRules, $offerType, $courseOutlineText, $learningGoalsText, $inventories) {
            $product = app(ClubShopProductNumberService::class)->create([
                ...$data,
                'is_club_shop_product' => $request->boolean('club_shop'),
                'product_attributes' => MarketplaceProductInput::attributesFromText($attributesText),
                'attribute_options' => $attributeOptions,
                'variants' => ($data['product_type'] ?? 'single') === 'variable' ? $variants : [],
                'teamwear_supplier' => filled($data['teamwear_supplier'] ?? null) ? trim((string) $data['teamwear_supplier']) : null,
                'teamwear_funded_share_cents' => (int) ($data['teamwear_funded_share_cents'] ?? 0),
                'teamwear_personalization_rules' => $teamwearRules,
                'product_type' => $data['product_type'] ?? 'single',
                'offer_type' => $offerType,
                'course_outline' => MarketplaceProductInput::linesFromText($courseOutlineText, 20),
                'learning_goals' => MarketplaceProductInput::linesFromText($learningGoalsText, 12),
                'coaching_enabled' => $offerType === 'training_plan' ? (bool) ($data['coaching_enabled'] ?? true) : (bool) ($data['coaching_enabled'] ?? false),
                'coach_feedback_instructions' => $data['coach_feedback_instructions'] ?? null,
                'user_id' => $request->boolean('club_shop') ? null : $request->user()->id,
                'currency' => 'EUR',
                'is_shippable' => ($data['product_type'] ?? 'single') === 'digital' ? false : (bool) ($data['is_shippable'] ?? $data['category'] === 'product'),
                'manages_stock' => (bool) ($data['manages_stock'] ?? false),
                'tax_class' => $data['tax_class'] ?? 'standard',
                'return_policy_type' => ($data['product_type'] ?? 'single') === 'digital' ? 'digital' : ($data['return_policy_type'] ?? 'standard'),
                'return_window_days' => ($data['product_type'] ?? 'single') === 'digital' ? 0 : (int) ($data['return_window_days'] ?? 14),
                'status' => 'published',
                'moderation_status' => 'approved',
                'commission_percent' => $this->pricing->commissionPercentFor((new MarketplaceProduct)->forceFill(['category' => $data['category']])),
                'payout_status' => 'pending_sales',
            ], $request->user());

            $this->syncSellerInventories($product, $inventories);

            return MarketplaceProductQualityGate::applyPublicationGate($product);
        });

        $this->moderation->flagIfNeeded(
            $product,
            trim($product->title.' '.$product->description),
            $request->user()->id,
            'marketplace_auto_check',
        );

        if ($product->fresh()->moderation_status === 'removed') {
            $product->forceFill([
                'status' => 'rejected',
                'rejection_reason' => 'Automatische Ablehnung wegen schwerem Moderationsrisiko. Der Fall wurde für Admins markiert.',
            ])->save();
        }

        if ($request->expectsJson()) {
            $product = $product->fresh(['inventories.warehouse:id,name,country_code,city,postal_code']);

            return response()->json([
                'message' => $product->status === 'published'
                    ? 'Produkt wurde veröffentlicht.'
                    : 'Produkt wurde geprüft und abgelehnt.',
                'data' => $product,
            ], 201);
        }

        return back()->with('success', $product->fresh()->status === 'published'
            ? 'Produkt wurde automatisch geprüft und im Marketplace veröffentlicht.'
            : 'Produkt wurde automatisch geprüft und abgelehnt.');
    }

    private function syncSellerInventories(MarketplaceProduct $product, array $inventories): void
    {
        if (! (bool) $product->manages_stock || $product->isDigitalDelivery()) {
            $product->inventories()->update(['is_active' => false]);
            $product->forceFill(['available_countries' => null])->save();

            return;
        }

        if ($product->shipping_rules !== null) return;

        $activeIds = [];
        $totalStock = 0;
        $countries = [];

        foreach ($inventories as $inventoryData) {
            $country = strtoupper(trim((string) ($inventoryData['country_code'] ?? '')));

            if (! preg_match('/^[A-Z]{2}$/', $country)) {
                continue;
            }

            $stock = max(0, (int) ($inventoryData['stock_quantity'] ?? 0));
            $warehouse = CommerceWarehouse::query()->firstOrCreate(
                [
                    'user_id' => $product->user_id,
                    'club_id' => $product->club_id,
                    'country_code' => $country,
                    'name' => 'Marketplace Lager '.$country,
                ],
                [
                    'city' => trim((string) ($inventoryData['city'] ?? '')) ?: null,
                    'postal_code' => trim((string) ($inventoryData['postal_code'] ?? '')) ?: null,
                    'is_active' => true,
                ],
            );

            $warehouse->forceFill([
                'city' => trim((string) ($inventoryData['city'] ?? '')) ?: $warehouse->city,
                'postal_code' => trim((string) ($inventoryData['postal_code'] ?? '')) ?: $warehouse->postal_code,
                'is_active' => true,
            ])->save();

            $inventory = MarketplaceProductInventory::query()->updateOrCreate(
                [
                    'marketplace_product_id' => $product->id,
                    'commerce_warehouse_id' => $warehouse->id,
                    'country_code' => $country,
                ],
                [
                    'stock_quantity' => $stock,
                    'low_stock_threshold' => max(0, (int) ($inventoryData['low_stock_threshold'] ?? 0)),
                    'lead_time_days' => ($inventoryData['lead_time_days'] ?? null) === null || $inventoryData['lead_time_days'] === ''
                        ? null
                        : max(0, (int) $inventoryData['lead_time_days']),
                    'is_active' => true,
                ],
            );

            $activeIds[] = $inventory->id;
            $totalStock += $stock;
            if ($stock > 0) {
                $countries[] = $country;
            }
        }

        $product->inventories()
            ->when($activeIds !== [], fn ($query) => $query->whereNotIn('id', $activeIds))
            ->update(['is_active' => false]);

        if ($activeIds !== []) {
            $product->forceFill([
                'stock_quantity' => $totalStock,
                'available_countries' => array_values(array_unique($countries)),
            ])->save();
        }
    }

    public function downloadProductImportTemplate(Request $request)
    {
        abort_unless($this->userCanSellInMarketplace($request->user()), 403);

        $path = $this->productImport->buildTemplate($this->marketplaceCategoryCommissionsForSeller());

        return response()
            ->download($path, 'airmius-marketplace-produkte-import.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function importOwnProducts(Request $request)
    {
        if (! $this->userCanSellInMarketplace($request->user())) {
            throw ValidationException::withMessages([
                'import_file' => 'Bitte stelle zuerst einen Shop-Antrag und warte auf die Freigabe.',
            ]);
        }

        $data = $request->validate([
            // Validate the client extension here and let the importer validate the
            // actual workbook/CSV contents. Some valid XLSX uploads (including
            // browser/API uploads) do not provide a reliable MIME type; applying
            // `mimes` first hides the useful row-level validation errors.
            'import_file' => ['required', 'file', 'extensions:xlsx,csv,txt', 'max:8192'],
        ]);

        $file = $data['import_file'];
        $rows = $this->productImport->readRows($file->getRealPath(), $file->getClientOriginalExtension());

        if ($rows === []) {
            throw ValidationException::withMessages([
                'import_file' => 'Die Datei enthält keine gültigen Produktzeilen. Bitte nutze die Airmius-Vorlage.',
            ]);
        }

        $errors = [];
        $products = [];
        foreach ($rows as $row) {
            $products[] = $this->productImport->productDataFromRow(
                $row,
                $request->user(),
                fn (mixed $clubId) => $this->authorizedCommerceClub(
                    $request,
                    $clubId,
                    ClubPermissions::COMMERCE_PRODUCTS_EDIT,
                ),
                $row['_import_line'],
                $errors,
            );
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'import_file' => implode(' ', array_slice($errors, 0, 8)),
            ]);
        }

        DB::transaction(function () use ($products, $request) {
            foreach ($products as $prepared) {
                $product = app(ClubShopProductNumberService::class)->create($prepared, $request->user());
                $this->moderation->flagIfNeeded(
                    $product,
                    trim($product->title.' '.$product->description),
                    $request->user()->id,
                    'marketplace_excel_import',
                );

                if ($product->fresh()->moderation_status === 'removed') {
                    $product->forceFill([
                        'status' => 'rejected',
                        'rejection_reason' => 'Automatische Ablehnung wegen schwerem Moderationsrisiko. Der Fall wurde für Admins markiert.',
                    ])->save();
                }
            }
        });

        return redirect()->route('auth.commerce.index', ['tab' => 'create'])
            ->with('success', count($products).' Produkte wurden importiert und automatisch geprüft.');
    }

    public function updateOwnProduct(Request $request, MarketplaceProduct $product)
    {
        $this->authorizeOwnProduct($request, $product);

        if ($product->is_club_shop_product && $request->routeIs('auth.commerce.my-products.update')) {
            $changes = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:2000'],
                'price_cents' => ['required', 'integer', 'min:'.(int) $product->teamwear_funded_share_cents],
            ]);
            $product->update([...$changes, 'status' => $product->status === 'archived' ? 'archived' : 'review', 'rejection_reason' => null]);
            return back()->with('success', __('commerce.flash.product_updated'));
        }

        $data = $request->validate([
            ...MarketplaceTaxonomy::productRules($request),
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'image_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'sku' => ['nullable', 'string', 'max:80'],
            'price_cents' => ['required', 'integer', 'min:0'],
            'manages_stock' => ['boolean'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'inventories' => ['nullable', 'array', 'max:20'],
            'inventories.*.country_code' => ['required_with:inventories', 'string', 'size:2'],
            'inventories.*.stock_quantity' => ['nullable', 'integer', 'min:0'],
            'inventories.*.low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'inventories.*.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'inventories.*.city' => ['nullable', 'string', 'max:120'],
            'inventories.*.postal_code' => ['nullable', 'string', 'max:30'],
            'teamwear_supplier' => ['nullable', 'string', 'max:160'],
            'teamwear_funded_share_cents' => ['nullable', 'integer', 'min:0'],
            'teamwear_personalization_rules' => ['nullable', 'array'],
            'teamwear_personalization_rules.allowed_types' => ['nullable', 'array', 'max:3'],
            'teamwear_personalization_rules.allowed_types.*' => ['nullable', Rule::in(['name', 'initials', 'number'])],
            'teamwear_personalization_rules.requires_team_member' => ['boolean'],
            'teamwear_personalization_rules.privacy_acknowledgement_required' => ['boolean'],
            'teamwear_personalization_rules.number_min' => ['nullable', 'integer', 'min:0', 'max:999'],
            'teamwear_personalization_rules.number_max' => ['nullable', 'integer', 'min:0', 'max:999'],
            'teamwear_personalization_rules.blocked_terms' => ['nullable', 'array', 'max:50'],
            'teamwear_personalization_rules.blocked_terms.*' => ['nullable', 'string', 'max:80'],
        ]);

        if ($request->hasFile('image_upload')) {
            $stored = app(MediaOptimizer::class)->store($request->file('image_upload'), 'marketplace/products');
            $data['image_url'] = UploadStorage::url($stored['path']);
        }

        $data['manages_stock'] = (bool) ($data['manages_stock'] ?? false);
        $data['stock_quantity'] = $data['manages_stock'] ? (int) ($data['stock_quantity'] ?? 0) : null;
        $data['sku'] = filled($data['sku'] ?? null) ? trim((string) $data['sku']) : null;
        $data['teamwear_supplier'] = filled($data['teamwear_supplier'] ?? null) ? trim((string) $data['teamwear_supplier']) : null;
        $data['teamwear_funded_share_cents'] = (int) ($data['teamwear_funded_share_cents'] ?? 0);
        if ($data['teamwear_funded_share_cents'] > (int) $data['price_cents']) {
            throw ValidationException::withMessages([
                'teamwear_funded_share_cents' => 'Der vereinsfinanzierte Anteil darf den Verkaufspreis nicht überschreiten.',
            ]);
        }
        $teamwearRules = MarketplaceProductInput::normalizeTeamwearPersonalizationRules($data['teamwear_personalization_rules'] ?? []);
        $teamwearConflicts = MarketplaceProductInput::teamwearPersonalizationConflicts($teamwearRules);
        if ($teamwearConflicts !== []) {
            throw ValidationException::withMessages([
                'teamwear_personalization_rules' => implode(' ', array_values($teamwearConflicts)),
            ]);
        }
        unset($teamwearRules['has_duplicate_types']);
        $data['teamwear_personalization_rules'] = $teamwearRules;
        $data['gallery_images'] = collect([$data['image_url'] ?? $product->image_url, ...($product->gallery_images ?? [])])
            ->filter()
            ->unique()
            ->take(12)
            ->values()
            ->all();
        $data['status'] = $product->status === 'archived' ? 'archived' : 'review';
        $data['rejection_reason'] = null;
        $inventories = $data['inventories'] ?? [];
        unset($data['inventories']);

        DB::transaction(function () use ($product, $data, $inventories) {
            $product->update($data);
            $this->syncSellerInventories($product->fresh(), $inventories);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.product_updated'),
                'data' => $product->fresh(['inventories.warehouse:id,name,country_code,city,postal_code']),
            ]);
        }

        return back()->with('success', __('commerce.flash.product_updated'));
    }

    public function updateOwnProductStatus(Request $request, MarketplaceProduct $product)
    {
        $this->authorizeOwnProduct($request, $product);

        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'review', 'archived'])],
        ]);

        $product->update([
            'status' => $data['status'],
            'rejection_reason' => $data['status'] === 'review' ? null : $product->rejection_reason,
        ]);

        $message = match ($data['status']) {
            'archived' => 'Produkt wurde archiviert.',
            'review' => 'Produkt wurde zur Prüfung eingereicht.',
            default => 'Produkt wurde als Entwurf gespeichert.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'data' => $product->fresh(),
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroyOwnProduct(Request $request, MarketplaceProduct $product)
    {
        $this->authorizeOwnProduct($request, $product);

        $hasOrders = CommerceOrder::query()
            ->where('orderable_type', MarketplaceProduct::class)
            ->where('orderable_id', $product->id)
            ->exists()
            || CommerceOrderItem::query()
                ->where('orderable_type', MarketplaceProduct::class)
                ->where('orderable_id', $product->id)
                ->exists();

        if ($hasOrders) {
            $product->update(['status' => 'archived']);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('commerce.flash.product_archived_orders'),
                    'data' => $product->fresh(),
                ]);
            }

            return back()->with('success', __('commerce.flash.product_archived_orders'));
        }

        $product->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('commerce.flash.product_deleted'),
            ]);
        }

        return back()->with('success', __('commerce.flash.product_deleted'));
    }

    public function showProduct(Request $request, MarketplaceProduct $product)
    {
        abort_unless(
            ($product->status === 'published' && $product->moderation_status === 'approved')
                || $product->user_id === $request->user()->id
                || $request->user()->can('subscriptions.manage'),
            404,
        );

        $product->load(['user:id,name', 'club:id,name']);
        $shippingAddress = $this->checkoutPayload->shippingAddressForAuthenticatedUser($request, []);
        $quote = $this->pricing->quoteForRequest($product, $request, $shippingAddress['country'], $shippingAddress);
        $this->rememberMarketplaceInterest($request, $product, 'view');

        return inertia('Auth/Dashboard/Commerce/ProductShow', [
            'product' => [
                ...$product->toArray(),
                'gallery_images' => $product->gallery_images ?: array_values(array_filter([$product->image_url])),
                'user' => $product->user,
                'club' => $product->club,
                'price' => $quote,
            ],
            'pricingCountries' => $this->checkoutPayload->pricingCountries(),
            'checkoutAddress' => $shippingAddress,
            'profileAddress' => $this->checkoutPayload->profileAddressFor($request->user()),
            'shippingAddresses' => $this->checkoutPayload->shippingAddressesFor($request->user()),
        ]);
    }

    public function reportOrderIssue(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless($order->status === 'completed', 422, __('commerce.validation.issue_paid_order_required'));

        $support = $this->orderSupport->summary($order->loadMissing(['items.orderable', 'returnRequests']));
        abort_unless($support['can_report_issue'], 422, __('commerce.validation.issue_already_open'));

        $data = $request->validate([
            'issue_note' => ['required', 'string', 'max:2000'],
        ]);

        $order->update([
            'issue_status' => 'reported',
            'issue_note' => $data['issue_note'],
            'issue_reported_at' => now(),
        ]);

        app(CommerceOrderNotifier::class)->notifyIssueReported($order->fresh(['items.orderable', 'orderable', 'user']));

        if ($request->expectsJson()) {
            return $this->orderJsonResponse(
                $order->fresh(['club', 'items.orderable', 'returnRequests']),
            );
        }

        return back()->with('success', __('commerce.flash.issue_reported'));
    }

    public function changeOrderPaymentMethod(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
        ]);

        [$updatedOrder, $url] = DB::transaction(function () use ($order, $data) {
            $current = CommerceOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($current->canChangePaymentMethod(), 422, __('commerce.validation.payment_method_unavailable'));
            if ($current->provider === $data['provider']) {
                return [$current, $current->checkout_url];
            }

            $previous = clone $current;
            $current->update([
                'provider' => $data['provider'],
                'provider_checkout_id' => null,
                'checkout_url' => null,
                'payload' => [
                    ...($current->payload ?: []),
                    'payment_attempt' => (string) Str::uuid(),
                ],
            ]);
            if ($current->provider === 'bank_transfer') {
                $this->payments->prepareBankTransfer($current);
                $url = $this->payments->orderRoute($current, 'bank-transfer');
            } else {
                $url = $this->payments->createProviderCheckout($current);
            }
            abort_unless($this->payments->retireUnpaidCheckout($previous), 422, __('commerce.validation.payment_method_unavailable'));

            return [$current, $url];
        });

        if ($updatedOrder->provider === 'bank_transfer') {
            $this->notifyBankTransferBuyer($updatedOrder, $url);
        }

        return $this->orderJsonResponse($updatedOrder->load(['items.orderable', 'returnRequests']), 200, $url);
    }

    public function cancelOrder(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        abort_unless(in_array($order->type, ['marketplace_product', 'marketplace_cart'], true), 422, __('commerce.validation.marketplace_order_required'));
        abort_unless(in_array($order->status, ['pending', 'awaiting_transfer', 'completed'], true), 422, __('commerce.validation.order_not_cancellable'));
        abort_if($order->items()->whereIn('shipping_status', ['shipped', 'delivered'])->exists() || in_array($order->shipping_status, ['shipped', 'delivered'], true), 422, __('commerce.validation.order_already_shipped'));

        $order->loadMissing(['items.orderable', 'orderable', 'user']);
        $hasShippableItems = $order->items->contains(fn (CommerceOrderItem $item) => (bool) $item->is_shippable);
        $hasLearningProduct = $this->learningOrders->productsForOrder($order)->isNotEmpty();
        abort_unless($hasShippableItems || $hasLearningProduct, 422, __('commerce.validation.order_cancellation_unsupported'));

        DB::transaction(function () use ($order, $request) {
            $order = CommerceOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless(in_array($order->status, ['pending', 'awaiting_transfer', 'completed'], true)
                && ! $order->refunded_cents, 422, __('commerce.validation.order_not_cancellable'));
            abort_if($order->items()->whereIn('shipping_status', ['shipped', 'delivered'])->exists()
                || in_array($order->shipping_status, ['shipped', 'delivered'], true), 422, __('commerce.validation.order_already_shipped'));
            $previousStatus = $order->status;
            if ($previousStatus === 'completed' && $order->items->contains(fn (CommerceOrderItem $item) => (bool) $item->is_shippable)) {
                $this->restoreMarketplaceStock($order, 'Storno vor Versand Bestellung #'.$order->id);
            }

            $creditNoteNumber = $order->credit_note_number ?: app(ClubShopOrderNumberService::class)->assign(
                $order,
                'shop_credit_note',
                fn () => $this->nextDocumentNumber('commerce_credit_note_number_next', 'AIR-GS'),
                $request->user(),
            );
            $order->forceFill([
                'status' => 'cancelled',
                'issue_status' => 'cancelled',
                'issue_note' => $order->issue_note ?: __('commerce.validation.buyer_cancelled_note'),
                'issue_reported_at' => $order->issue_reported_at ?: now(),
                'credit_note_number' => $creditNoteNumber,
                'payout_status' => 'cancelled',
            ])->save();

            $this->learningOrders->revokeAccessForOrder($order, $previousStatus, 'cancelled');
        });

        AppNotification::sendLocalized(
            $order->user ?? $order->user_id,
            'commerce.order.cancelled',
            'commerce.notifications.cancelled_title',
            'commerce.notifications.cancelled_body',
            ['id' => $order->id],
            [
                'url' => route('auth.commerce.index', ['tab' => 'invoices', 'order' => $order->id]),
                'order_id' => $order->id,
            ],
        );

        app(CommerceOrderNotifier::class)->notifyBuyerCancelled($order->fresh(['items.orderable', 'orderable', 'user']));

        if ($request->expectsJson()) {
            return $this->orderJsonResponse(
                $order->fresh(['club', 'items.orderable', 'returnRequests']),
            );
        }

        return back()->with('success', __('commerce.flash.order_cancelled'));
    }

    public function requestReturn(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $this->createItemReturn($request, $order);

        if ($request->expectsJson()) {
            return $this->orderJsonResponse(
                $order->fresh(['club', 'items.orderable', 'returnRequests']),
                201,
            );
        }

        return back()->with('success', __('commerce.flash.return_requested'));
    }

    public function downloadInvoice(Request $request, CommerceOrder $order)
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);
        abort_unless($order->invoice_number, 404);

        return response($this->documents->pdf($order, 'invoice'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$order->invoice_number.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function downloadCreditNote(Request $request, CommerceOrder $order)
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);
        abort_unless($order->credit_note_number, 404);

        return response($this->documents->pdf($order, 'credit_note'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$order->credit_note_number.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function downloadSignedDocument(CommerceOrder $order, string $type)
    {
        abort_unless(in_array($type, ['invoice', 'credit-note'], true), 404);

        $documentType = $type === 'credit-note' ? 'credit_note' : 'invoice';
        $documentNumber = $documentType === 'credit_note'
            ? $order->credit_note_number
            : $order->invoice_number;

        abort_unless($documentNumber, 404);

        return response($this->documents->pdf($order, $documentType), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$documentNumber.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function storeOwnCampaign(Request $request)
    {
        $minimumBudget = (int) Setting::valueFor('ads_min_budget_cents', 1000);

        $data = $request->validate([
            'promoted_post_id' => ['nullable', 'integer', 'exists:posts,id'],
            'sponsor_id' => ['nullable', 'integer', Rule::exists('sponsors', 'id')],
            'club_id' => ['nullable', Rule::exists('clubs', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'headline' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'primary_text' => ['nullable', 'string', 'max:500'],
            'target_url' => ['nullable', 'url:http,https', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'objective' => ['required', Rule::in(['traffic', 'awareness', 'leads', 'sales'])],
            'placement' => ['nullable', Rule::in(['marketplace_card', 'feed', 'sidebar', 'sponsor_section'])],
            'creative_format' => ['nullable', Rule::in(['feed_square', 'feed_portrait', 'story_vertical', 'banner_wide'])],
            'creative_image_url' => ['nullable', 'url:http,https', 'max:255'],
            'creative_image_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'creatives' => ['nullable', 'array', 'max:6'],
            'creatives.*.name' => ['nullable', 'string', 'max:80'],
            'creatives.*.headline' => ['nullable', 'string', 'max:120'],
            'creatives.*.description' => ['nullable', 'string', 'max:2000'],
            'creatives.*.primary_text' => ['nullable', 'string', 'max:500'],
            'creatives.*.target_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.cta_label' => ['nullable', 'string', 'max:80'],
            'creatives.*.creative_image_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.weight' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'creatives.*.is_active' => ['boolean'],
            'audience_locations' => ['nullable', 'string', 'max:255'],
            'audience_interests' => ['nullable', 'string', 'max:500'],
            'audience_age_min' => ['nullable', 'integer', 'min:13', 'max:100'],
            'audience_age_max' => ['nullable', 'integer', 'min:13', 'max:100', 'gte:audience_age_min'],
            'budget_cents' => ['required', 'integer', 'min:'.$minimumBudget],
            'daily_budget_cents' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'provider' => ['nullable', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'accepted_terms' => ['accepted_if:start_payment,1'],
            'client_reference' => ['nullable', 'string', 'max:120'],
            'start_payment' => ['boolean'],
        ]);

        $promotedPost = null;
        if (! empty($data['promoted_post_id'])) {
            $promotedPost = \App\Models\Post::findOrFail($data['promoted_post_id']);
            abort_unless($promotedPost->user_id === $request->user()->id, 403);
            abort_unless($promotedPost->visibility === 'public' && $promotedPost->moderation_status === 'approved', 422, 'Nur freigegebene öffentliche Beiträge können beworben werden.');
            $data['placement'] = 'feed';
            $data['target_url'] = route('auth.posts.index', ['post' => $promotedPost->id]);
        }
        $this->authorizedCommerceClub(
            $request,
            $data['club_id'] ?? null,
            ClubPermissions::ADVERTISING_EDIT,
        );
        $sponsor = ! empty($data['club_id']) && empty($data['sponsor_id'])
            ? null
            : $this->campaignSponsorForWrite($request, isset($data['sponsor_id']) ? (int) $data['sponsor_id'] : null);
        $startPayment = (bool) ($data['start_payment'] ?? false);

        if ($startPayment && ! ($data['accepted_terms'] ?? false)) {
            throw ValidationException::withMessages([
                'accepted_terms' => __('commerce.validation.terms_required'),
            ]);
        }

        $clientReference = $data['client_reference'] ?? null;
        if ($clientReference) {
            $existingOrder = CommerceOrder::query()
                ->where('user_id', $request->user()->id)
                ->where('type', 'ads_campaign')
                ->where('payload->ads_client_reference', $clientReference)
                ->whereIn('status', ['pending', 'awaiting_transfer', 'completed'])
                ->latest('id')
                ->first();

            if ($existingOrder) {
                if ($existingOrder->status === 'completed') {
                    return redirect()->route('auth.commerce.index')->with('success', __('commerce.flash.ads_payment_processed'));
                }

                return $this->startCheckout($existingOrder);
            }
        }

        $data['audience'] = [
            'promoted_post_id' => $promotedPost?->id,
            'locations' => $this->splitCampaignList($data['audience_locations'] ?? ''),
            'interests' => $this->splitCampaignList($data['audience_interests'] ?? ''),
            'age_min' => $data['audience_age_min'] ?? null,
            'age_max' => $data['audience_age_max'] ?? null,
        ];
        unset($data['promoted_post_id']);
        $creativeRows = $data['creatives'] ?? [];
        $provider = $data['provider'] ?? 'bank_transfer';
        if ($startPayment && $provider === 'bank_transfer') {
            abort_if(blank($this->payments->bankTransferSettings()['iban']), 422, __('commerce.validation.bank_not_configured'));
        }
        unset($data['sponsor_id'], $data['audience_locations'], $data['audience_interests'], $data['audience_age_min'], $data['audience_age_max'], $data['creative_image_upload'], $data['creatives'], $data['provider'], $data['accepted_terms'], $data['client_reference'], $data['start_payment']);

        if ($request->hasFile('creative_image_upload')) {
            $data['creative_image_path'] = $this->mediaOptimizer->store($request->file('creative_image_upload'), 'ads/creatives')['path'];
            $data['creative_image_url'] = null;
        }

        $campaign = AdCampaign::create([
            ...$data,
            'sponsor_id' => $sponsor?->id,
            'user_id' => $request->user()->id,
            'placement' => $data['placement'] ?? 'feed',
            'creative_format' => $data['creative_format'] ?? 'feed_square',
            'daily_budget_cents' => (int) ($data['daily_budget_cents'] ?? 0),
            'billing_event' => 'impression',
            'status' => $startPayment ? 'pending_payment' : 'draft',
        ]);

        if ($sponsor) {
            $this->sponsorOrganizations->audit($sponsor, $request->user(), 'campaign.created', [
                'campaign_id' => $campaign->id,
                'name' => $campaign->name,
            ]);
        }

        $this->syncAdCreatives($campaign, $creativeRows);

        if (! $startPayment) {
            if ($request->expectsJson()) {
                return response()->json([
                    'data' => $this->campaignResourceWithPreviews(
                        $campaign->fresh(['creatives', 'groups.creatives', 'stats']),
                    ),
                ], 201);
            }

            return redirect()
                ->route('auth.commerce.index', ['tab' => 'ads', 'sponsor_id' => $campaign->sponsor_id])
                ->with('success', __('commerce.flash.ads_draft_created'));
        }

        return $this->startCampaignPayment($request, $campaign, $provider, $clientReference);
    }

    public function startOwnCampaignPayment(Request $request, AdCampaign $campaign)
    {
        $this->authorizeOwnCampaign($request, $campaign);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'paypal', 'bank_transfer'])],
            'accepted_terms' => ['accepted'],
            'client_reference' => ['nullable', 'string', 'max:120'],
        ]);
        abort_unless(in_array($campaign->status, ['draft', 'pending_payment'], true), 422);

        $existing = CommerceOrder::query()
            ->where('type', 'ads_campaign')
            ->where('orderable_type', AdCampaign::class)
            ->where('orderable_id', $campaign->id)
            ->whereIn('status', ['pending', 'awaiting_transfer', 'completed'])
            ->latest('id')
            ->first();
        if ($existing) {
            abort_if($existing->provider !== $data['provider'], 409);
            abort_if($existing->status === 'completed', 409);
            if ($existing->provider === 'bank_transfer' || filled($existing->checkout_url)) {
                $url = $existing->provider === 'bank_transfer'
                    ? $this->payments->orderRoute($existing, 'bank-transfer')
                    : $existing->checkout_url;

                return $request->expectsJson()
                    ? $this->orderJsonResponse($existing->load(['club', 'items.orderable', 'returnRequests']), 200, $url)
                    : redirect()->to($url);
            }

            return $this->startCheckout($existing);
        }

        return $this->startCampaignPayment($request, $campaign, $data['provider'], $data['client_reference'] ?? null);
    }

    private function startCampaignPayment(Request $request, AdCampaign $campaign, string $provider, ?string $clientReference)
    {
        if ($provider === 'bank_transfer') {
            abort_if(blank($this->payments->bankTransferSettings()['iban']), 422, __('commerce.validation.bank_not_configured'));
        }

        $order = CommerceOrder::create([
            'user_id' => $request->user()->id,
            'club_id' => $campaign->club_id,
            'orderable_type' => $campaign::class,
            'orderable_id' => $campaign->id,
            'type' => 'ads_campaign',
            'provider' => $provider,
            'item_gross_cents' => (int) $campaign->budget_cents,
            'net_cents' => (int) $campaign->budget_cents,
            'tax_cents' => 0,
            'amount_cents' => (int) $campaign->budget_cents,
            'currency' => 'EUR',
            'status' => 'pending',
            'payload' => [
                'campaign_id' => $campaign->id,
                'sponsor_id' => $campaign->sponsor_id,
                'campaign_name' => $campaign->name,
                'budget_cents' => (int) $campaign->budget_cents,
                'ads_client_reference' => $clientReference,
            ],
        ]);

        $order->items()->create([
            'orderable_type' => $campaign::class,
            'orderable_id' => $campaign->id,
            'title' => __('commerce.order_items.ads_campaign', ['name' => $campaign->name]),
            'quantity' => 1,
            'unit_gross_cents' => (int) $campaign->budget_cents,
            'net_cents' => (int) $campaign->budget_cents,
            'total_cents' => (int) $campaign->budget_cents,
            'currency' => 'EUR',
            'is_shippable' => false,
        ]);

        $campaign->update(['status' => 'pending_payment']);

        return $this->startCheckout($order);
    }

    public function updateOwnCampaignStatus(Request $request, AdCampaign $campaign)
    {
        $this->authorizeOwnCampaign($request, $campaign);

        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'pending_review', 'active', 'paused', 'completed'])],
        ]);

        if ($data['status'] === 'paused' && $campaign->status !== 'active') {
            throw ValidationException::withMessages([
                'campaign_status' => __('commerce.validation.campaign_active_required'),
            ]);
        }

        if ($data['status'] === 'completed' && ! in_array($campaign->status, ['active', 'paused'], true)) {
            throw ValidationException::withMessages([
                'campaign_status' => __('commerce.validation.campaign_active_or_paused_required'),
            ]);
        }

        if ($data['status'] === 'active') {
            if ($campaign->status !== 'paused' || ! $campaign->reviewed_at || ! $this->campaignPaymentCompleted($campaign)) {
                throw ValidationException::withMessages([
                    'campaign_status' => __('commerce.validation.campaign_paid_and_approved_required'),
                ]);
            }
        }

        if ($data['status'] === 'pending_review' && ! $this->campaignPaymentCompleted($campaign)) {
            throw ValidationException::withMessages([
                'campaign_status' => __('commerce.validation.campaign_payment_required'),
            ]);
        }

        $campaign->forceFill([
            'status' => $data['status'],
        ])->save();

        $this->auditSponsorCampaign($request, $campaign, 'campaign.status_changed', [
            'status' => $data['status'],
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->campaignResourceWithPreviews(
                    $campaign->fresh(['creatives', 'groups.creatives', 'stats']),
                ),
            ]);
        }

        return back()->with('success', __('commerce.flash.campaign_status_updated'));
    }

    public function storeOwnCampaignGroup(Request $request, AdCampaign $campaign)
    {
        $this->authorizeOwnCampaign($request, $campaign);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'placement' => ['required', Rule::in(['marketplace_card', 'feed', 'sidebar', 'sponsor_section'])],
            'sports' => ['nullable', 'array', 'max:20'],
            'sports.*' => ['string', 'max:120'],
            'interests' => ['nullable', 'string', 'max:500'],
            'gender' => ['nullable', Rule::in(['all', 'female', 'male', 'diverse'])],
            'age_min' => ['nullable', 'integer', 'min:13', 'max:100'],
            'age_max' => ['nullable', 'integer', 'min:13', 'max:100', 'gte:age_min'],
            'locations' => ['nullable', 'string', 'max:500'],
            'zones' => ['nullable', 'string', 'max:500'],
            'daily_budget_cents' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        AdGroup::create([
            'ad_campaign_id' => $campaign->id,
            'name' => $data['name'],
            'placement' => $data['placement'],
            'audience' => [
                'sports' => array_values(array_filter($data['sports'] ?? [])),
                'interests' => $this->splitCampaignList($data['interests'] ?? ''),
                'gender' => $data['gender'] ?? 'all',
                'age_min' => $data['age_min'] ?? null,
                'age_max' => $data['age_max'] ?? null,
                'locations' => $this->splitCampaignList($data['locations'] ?? ''),
                'zones' => $this->splitCampaignList($data['zones'] ?? ''),
            ],
            'daily_budget_cents' => (int) ($data['daily_budget_cents'] ?? 0),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'status' => 'draft',
        ]);

        return redirect()
            ->route('auth.commerce.index', ['tab' => 'ads', 'sponsor_id' => $campaign->sponsor_id])
            ->with('success', __('commerce.flash.ad_group_created'));
    }

    public function storeOwnCampaignGroupCreatives(Request $request, AdCampaign $campaign, AdGroup $group)
    {
        $this->authorizeOwnCampaign($request, $campaign);
        abort_unless((int) $group->ad_campaign_id === (int) $campaign->id, 404);

        $data = $request->validate([
            'ad_name' => ['required', 'string', 'max:120'],
            'creatives' => ['required', 'array', 'min:1', 'max:6'],
            'creatives.*.name' => ['nullable', 'string', 'max:80'],
            'creatives.*.headline' => ['nullable', 'string', 'max:120'],
            'creatives.*.description' => ['nullable', 'string', 'max:2000'],
            'creatives.*.primary_text' => ['nullable', 'string', 'max:500'],
            'creatives.*.target_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.cta_label' => ['nullable', 'string', 'max:80'],
            'creatives.*.creative_image_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.weight' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'creatives.*.is_active' => ['boolean'],
        ]);

        $created = $this->syncAdCreatives(
            $campaign,
            $data['creatives'],
            $group,
            trim((string) $data['ad_name']),
            false,
        );

        if ($created === 0) {
            throw ValidationException::withMessages([
                'creatives' => __('commerce.validation.creative_required'),
            ]);
        }

        return redirect()
            ->route('auth.commerce.index', ['tab' => 'ads', 'sponsor_id' => $campaign->sponsor_id])
            ->with('success', __('commerce.flash.ad_creatives_created'));
    }

    public function updateOwnCampaign(Request $request, AdCampaign $campaign)
    {
        $this->authorizeOwnCampaign($request, $campaign);

        abort_if($campaign->status === 'completed', 422, __('commerce.validation.campaign_completed'));

        $minimumBudget = (int) Setting::valueFor('ads_min_budget_cents', 1000);
        $paymentCompleted = $this->campaignPaymentCompleted($campaign);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'headline' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'primary_text' => ['nullable', 'string', 'max:500'],
            'target_url' => ['nullable', 'url:http,https', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'objective' => ['required', Rule::in(['traffic', 'awareness', 'leads', 'sales'])],
            'placement' => ['required', Rule::in(['marketplace_card', 'feed', 'sidebar', 'sponsor_section'])],
            'creative_format' => ['required', Rule::in(['feed_square', 'feed_portrait', 'story_vertical', 'banner_wide'])],
            'creative_image_url' => ['nullable', 'url:http,https', 'max:255'],
            'creative_image_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'creatives' => ['nullable', 'array', 'max:6'],
            'creatives.*.name' => ['nullable', 'string', 'max:80'],
            'creatives.*.headline' => ['nullable', 'string', 'max:120'],
            'creatives.*.description' => ['nullable', 'string', 'max:2000'],
            'creatives.*.primary_text' => ['nullable', 'string', 'max:500'],
            'creatives.*.target_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.cta_label' => ['nullable', 'string', 'max:80'],
            'creatives.*.creative_image_url' => ['nullable', 'url:http,https', 'max:255'],
            'creatives.*.weight' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'creatives.*.is_active' => ['boolean'],
            'audience_locations' => ['nullable', 'string', 'max:255'],
            'audience_interests' => ['nullable', 'string', 'max:500'],
            'audience_age_min' => ['nullable', 'integer', 'min:13', 'max:100'],
            'audience_age_max' => ['nullable', 'integer', 'min:13', 'max:100', 'gte:audience_age_min'],
            'budget_cents' => [$paymentCompleted ? 'nullable' : 'required', 'integer', 'min:'.$minimumBudget],
            'daily_budget_cents' => ['nullable', 'integer', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);

        if (! $paymentCompleted && isset($data['budget_cents'])) {
            $paymentOrder = CommerceOrder::query()
                ->where('type', 'ads_campaign')
                ->where('orderable_type', AdCampaign::class)
                ->where('orderable_id', $campaign->id)
                ->whereIn('status', ['pending', 'awaiting_transfer'])
                ->latest('id')
                ->first();

            if ($paymentOrder && (int) $data['budget_cents'] !== (int) $paymentOrder->amount_cents) {
                throw ValidationException::withMessages([
                    'budget_cents' => 'Nach Zahlungsstart kann das Budget nicht mehr geändert werden. Bitte erstelle eine neue Kampagne.',
                ]);
            }
        }

        $creativeRows = $data['creatives'] ?? [];
        $data['audience'] = [
            'promoted_post_id' => $campaign->audience['promoted_post_id'] ?? null,
            'locations' => $this->splitCampaignList($data['audience_locations'] ?? ''),
            'interests' => $this->splitCampaignList($data['audience_interests'] ?? ''),
            'age_min' => $data['audience_age_min'] ?? null,
            'age_max' => $data['audience_age_max'] ?? null,
        ];
        unset($data['audience_locations'], $data['audience_interests'], $data['audience_age_min'], $data['audience_age_max'], $data['creative_image_upload'], $data['creatives']);

        if ($request->hasFile('creative_image_upload')) {
            $data['creative_image_path'] = $this->mediaOptimizer->store($request->file('creative_image_upload'), 'ads/creatives')['path'];
            $data['creative_image_url'] = null;
        }

        $data['daily_budget_cents'] = (int) ($data['daily_budget_cents'] ?? 0);

        if ($paymentCompleted) {
            unset($data['budget_cents']);
            $data['status'] = 'pending_review';
            $data['reviewed_at'] = null;
            $data['review_note'] = 'Nach Bearbeitung erneut zur Prüfung eingereicht.';
        } else {
            $data['status'] = $campaign->status === 'draft' ? 'draft' : 'pending_payment';
            $data['reviewed_at'] = null;
        }

        $campaign->update($data);
        $this->syncAdCreatives($campaign, $creativeRows);

        if (! $paymentCompleted) {
            $order = CommerceOrder::query()
                ->where('type', 'ads_campaign')
                ->where('orderable_type', AdCampaign::class)
                ->where('orderable_id', $campaign->id)
                ->whereIn('status', ['pending', 'awaiting_transfer'])
                ->latest('id')
                ->first();

            if ($order) {
                $amount = (int) $campaign->fresh()->budget_cents;
                $order->forceFill([
                    'item_gross_cents' => $amount,
                    'net_cents' => $amount,
                    'tax_cents' => 0,
                    'amount_cents' => $amount,
                    'payload' => [
                        ...($order->payload ?: []),
                        'campaign_name' => $campaign->name,
                        'budget_cents' => $amount,
                    ],
                ])->save();

                $order->items()->update([
                    'title' => __('commerce.order_items.ads_campaign', ['name' => $campaign->name]),
                    'unit_gross_cents' => $amount,
                    'net_cents' => $amount,
                    'total_cents' => $amount,
                ]);
            }
        }

        $this->auditSponsorCampaign($request, $campaign, 'campaign.updated');

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $this->campaignResourceWithPreviews(
                    $campaign->fresh(['creatives', 'groups.creatives', 'stats']),
                ),
            ]);
        }

        return back()->with('success', $paymentCompleted
            ? __('commerce.flash.campaign_updated_review')
            : __('commerce.flash.campaign_updated_payment'));
    }

    public function destroyOwnCampaign(Request $request, AdCampaign $campaign)
    {
        $this->authorizeOwnCampaign($request, $campaign);

        $request->validate([
            'confirmation' => ['required', 'in:delete'],
        ]);

        $paths = collect([$campaign->creative_image_path])
            ->merge($campaign->creatives()->pluck('creative_image_path'))
            ->filter()
            ->unique()
            ->values();

        foreach ($paths as $path) {
            Storage::disk(UploadStorage::disk())->delete($path);
        }

        $sponsor = $campaign->sponsor;
        $campaignId = $campaign->id;
        $campaignName = $campaign->name;
        $campaign->delete();

        if ($sponsor) {
            $this->sponsorOrganizations->audit($sponsor, $request->user(), 'campaign.deleted', [
                'campaign_id' => $campaignId,
                'name' => $campaignName,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => ['deleted' => true]]);
        }

        return back()->with('success', __('commerce.flash.campaign_deleted'));
    }

    public function storeWebsiteRequest(Request $request)
    {
        $data = $request->validate(WebsiteRequestService::authenticatedRules());

        $this->authorizedCommerceClub(
            $request,
            $data['club_id'] ?? null,
            ClubPermissions::WEBSITE_REQUEST_CREATE,
        );

        $websiteRequest = $this->websiteRequests->createForUser($request->user(), $data);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $websiteRequest->fresh('club:id,name'),
            ], 201);
        }

        return back()->with('success', $websiteRequest->status === 'draft' ? __('website_project.draft_saved') : __('commerce.flash.website_request_sent'));
    }

    public function storePublicWebsiteRequest(Request $request)
    {
        $data = $request->validate(WebsiteRequestService::publicRules());
        $this->websiteRequests->createPublic($data, $request->user());

        return back()->with('success', __('agency.flash.request_sent'));
    }

    public function success(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        DB::transaction(function () use ($request, $order) {
            $current = CommerceOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($current->status !== 'pending') {
                return;
            }

            $sessionId = $request->query('session_id');
            if ($current->provider === 'stripe' && (! $sessionId || $sessionId === $current->provider_checkout_id)) {
                $this->payments->syncStripeOrder($current, $sessionId, fn (CommerceOrder $paidOrder) => $this->activate($paidOrder));
            }

            $token = $request->query('token');
            if ($current->provider === 'paypal' && ($token === $current->provider_checkout_id
                || (! $token && ! data_get($current->payload, 'payment_attempt')))) {
                $this->payments->capturePayPalOrder($current, fn (CommerceOrder $paidOrder) => $this->activate($paidOrder));
            }
        });

        return redirect()->route('auth.commerce.index')->with('success', __('commerce.flash.order_processed'));
    }

    public function cancel(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $this->cancelPendingProviderOrder($order, $request->user()->id, $request->query('attempt'));

        return redirect()->route('auth.commerce.index')->with('success', __('commerce.flash.order_payment_cancelled'));
    }

    public function bankTransfer(Request $request, CommerceOrder $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $bank = $this->payments->bankTransferSettings();

        return inertia('Auth/Dashboard/Commerce/BankTransfer', [
            'order' => $this->orderResource($order->load(['orderable', 'items', 'returnRequests'])),
            'bank' => $bank,
            'epcQrPayload' => \App\Support\EpcQrPayload::make(
                $bank['bank_account_holder'] ?? null,
                $bank['iban'] ?? null,
                $bank['bic'] ?? null,
                (int) $order->amount_cents,
                (string) ($order->currency ?: 'EUR'),
                $order->payment_reference,
            ),
        ]);
    }

    public function guestSuccess(Request $request, CommerceOrder $order, string $token)
    {
        $this->authorizeGuestOrder($order, $token);

        if ($order->provider === 'stripe' && $order->status === 'pending') {
            $this->payments->syncStripeOrder($order, $request->query('session_id'), fn (CommerceOrder $paidOrder) => $this->activate($paidOrder));
        }

        if ($order->provider === 'paypal' && $order->status === 'pending') {
            $this->payments->capturePayPalOrder($order, fn (CommerceOrder $paidOrder) => $this->activate($paidOrder));
        }

        return $this->privateGuestOrderPage($request, 'Guest/MarketplaceOrderStatus', [
            'status' => 'success',
            'order' => $this->orderResource($order->refresh()->load(['orderable', 'items', 'returnRequests'])),
        ]);
    }

    public function guestCancel(Request $request, CommerceOrder $order, string $token)
    {
        $this->authorizeGuestOrder($order, $token);

        $this->cancelPendingProviderOrder($order);

        return $this->privateGuestOrderPage($request, 'Guest/MarketplaceOrderStatus', [
            'status' => 'cancelled',
            'order' => $this->orderResource($order->load(['orderable', 'items', 'returnRequests'])),
        ]);
    }

    public function guestBankTransfer(Request $request, CommerceOrder $order, string $token)
    {
        $this->authorizeGuestOrder($order, $token);

        $bank = $this->payments->bankTransferSettings();

        return $this->privateGuestOrderPage($request, 'Guest/MarketplaceBankTransfer', [
            'order' => $this->orderResource($order->load(['orderable', 'items', 'returnRequests'])),
            'bank' => $bank,
            'epcQrPayload' => \App\Support\EpcQrPayload::make(
                $bank['bank_account_holder'] ?? null,
                $bank['iban'] ?? null,
                $bank['bic'] ?? null,
                (int) $order->amount_cents,
                (string) ($order->currency ?: 'EUR'),
                $order->payment_reference,
            ),
        ]);
    }

    private function privateGuestOrderPage(Request $request, string $component, array $props): Response
    {
        $response = Inertia::render($component, $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function guestReturn(Request $request, CommerceOrder $order, string $token)
    {
        $this->authorizeGuestOrder($order, $token);
        $this->createItemReturn($request, $order);

        return back()->with('success', __('commerce.flash.return_requested'));
    }

    private function createItemReturn(Request $request, CommerceOrder $order): void
    {
        DB::transaction(function () use ($request, $order) {
            $locked = CommerceOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($locked->status === 'completed', 422, __('commerce.validation.paid_order_required'));
            $support = $this->orderSupport->summary($locked);
            abort_unless($support['can_request_return'], 422, $this->orderSupport->returnBlockedReasonMessage($support['return_blocked_reason']));

            $eligible = collect($support['returnable_items'])->keyBy('id');
            $data = $request->validate([
                'reason' => ['required', 'string', 'max:2000'],
                'commerce_order_item_id' => [
                    Rule::requiredIf($eligible->count() > 1), 'nullable', 'integer', Rule::in($eligible->keys()->all()),
                ],
            ]);
            // Older clients omit the item when there is a single eligible line.
            $itemId = $data['commerce_order_item_id'] ?? $eligible->keys()->first();
            $item = $locked->items->find($itemId);
            $remaining = $eligible->get($itemId)['quantity'];
            $request->validate(['quantity' => ['nullable', 'integer', 'min:1', 'max:'.$remaining]]);
            $quantity = $request->integer('quantity') ?: 1;

            // Allocate any fractional cent once across successive partial returns.
            $returned = $item->quantity - $remaining;
            $amount = (int) round($item->total_cents * ($returned + $quantity) / $item->quantity)
                - (int) round($item->total_cents * $returned / $item->quantity);
            $locked->returnRequests()->create([
                'commerce_order_item_id' => $item->id,
                'user_id' => $locked->user_id,
                'guest_email' => $locked->user_id ? null : $locked->guest_email,
                'status' => 'requested',
                'reason' => $data['reason'],
                'quantity' => $quantity,
                'requested_amount_cents' => $amount,
                'currency' => $locked->currency,
                'requested_at' => now(),
            ]);
        });
    }

    public function activeAd(Request $request)
    {
        $sessionKey = null;
        if ($request->filled('feed_session')) {
            $request->validate(['feed_session' => ['string', 'max:80']]);
            $sessionKey = 'ad-feed:'.hash('sha256', ($request->user()?->id ?? 'guest').':'.$request->string('feed_session'));
            if (! $request->attributes->get('ad_feed_locked')) {
                return \Illuminate\Support\Facades\Cache::lock($sessionKey.':lock', 15)->block(5, function () use ($request) {
                    $request->attributes->set('ad_feed_locked', true);
                    return $this->activeAd($request);
                });
            }
        }
        $excludedPosts = array_slice(array_filter(array_map('intval', explode(',', $request->string('exclude_posts')->toString()))), 0, 200);
        $excludedCampaigns = array_slice(array_filter(array_map('intval', explode(',', $request->string('exclude_campaigns')->toString()))), 0, 200);
        if ($sessionKey) $excludedCampaigns = array_merge($excludedCampaigns, \Illuminate\Support\Facades\Cache::get($sessionKey, []));
        $placement = $request->string('placement')->toString();
        $objective = $request->string('objective')->toString();

        $campaigns = AdCampaign::query()
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('is_internal', true)
                    ->orWhereColumn('spent_cents', '<', 'budget_cents');
            })
            ->where(function ($query) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->when($placement, fn ($query) => $query->where('placement', $placement))
            ->when($objective, fn ($query) => $query->where('objective', $objective))
            ->orderByDesc('force_priority')
            ->orderByDesc('is_internal')
            ->latest('id')
            ->with('creatives')
            ->with(['stats' => fn ($query) => $query->where('date', today()->toDateString())])
            ->limit(50)
            ->get();

        $this->loadCampaignDeliverySignals($campaigns, $request);

        $campaigns = $campaigns
            ->reject(fn (AdCampaign $campaign) => in_array($campaign->id, $excludedCampaigns, true))
            ->filter(function (AdCampaign $campaign) use ($excludedPosts, $request) {
                $postId = $campaign->audience['promoted_post_id'] ?? null;
                if (! $postId) return true;
                if (! $request->user() || in_array((int) $postId, $excludedPosts, true)) return false;
                return \App\Models\Post::whereKey($postId)->where('visibility', 'public')->where('moderation_status', 'approved')->exists();
            })
            ->filter(fn (AdCampaign $campaign) => $this->campaignHasBudgetFor($campaign, 'impression'))
            ->filter(fn (AdCampaign $campaign) => $this->campaignPassesFrequencyCap($request, $campaign))
            ->filter(fn (AdCampaign $campaign) => $this->campaignPassesBudgetPacing($campaign))
            ->filter(fn (AdCampaign $campaign) => $this->campaignMatchesAudience($request, $campaign));

        $campaign = $this->chooseCampaignForDelivery($campaigns, $request);

        if (! $campaign) {
            return response()->json(null)->header('Cache-Control', 'private, no-store');
        }

        $this->loadCreativeDeliverySignals($campaign);
        if ($sessionKey) \Illuminate\Support\Facades\Cache::put($sessionKey, array_slice([...$excludedCampaigns, $campaign->id], -200), now()->addHours(2));
        $creative = $this->chooseCreativeForDelivery($campaign);
        $imageUrl = $this->creativeImageUrl($creative) ?: (UploadStorage::url($campaign->creative_image_path) ?: $campaign->creative_image_url);
        $logoVariants = [];
        if ($imageUrl && $campaign->sponsor_id) {
            $sponsor = $campaign->sponsor()->publiclyVerified()
                ->whereNull('club_id')
                ->where(fn ($query) => $query->whereNull('starts_at')->orWhereDate('starts_at', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', today()))
                ->first(['logo', 'logo_light', 'logo_dark']);
            // A standalone creative must never be replaced by a sponsor logo.
            if ($sponsor && $imageUrl === UploadStorage::url($sponsor->logo)) {
                $logoVariants = [
                    'image_light_url' => UploadStorage::url($sponsor->logo_light) ?: $imageUrl,
                    'image_dark_url' => UploadStorage::url($sponsor->logo_dark ?: $sponsor->logo_light) ?: $imageUrl,
                ];
            }
        }
        $deferred = $request->boolean('defer_impression');
        if (! $deferred) $this->recordAdEvent($request, $campaign, 'impression', 0, [], $creative);

        return response()->json([
            'id' => $campaign->id,
            'promoted_post_id' => $campaign->audience['promoted_post_id'] ?? null,
            'impression_token' => $deferred ? \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
                'campaign' => $campaign->id, 'creative' => $creative?->id,
                'viewer' => $request->user()?->id, 'expires' => now()->addHours(2)->timestamp,
                'nonce' => (string) \Illuminate\Support\Str::uuid(),
            ])) : null,
            'creative_id' => $creative?->id,
            'name' => $campaign->name,
            'creative_name' => $creative?->name,
            'headline' => $creative?->headline ?: ($campaign->headline ?: $campaign->name),
            'description' => $creative?->description ?: $campaign->description,
            'primary_text' => $creative?->primary_text ?: $campaign->primary_text,
            'cta_label' => $creative?->cta_label ?: ($campaign->cta_label ?: __('commerce.ads.default_cta')),
            'objective' => $campaign->objective,
            'placement' => $campaign->placement,
            'creative_format' => $creative?->creative_format ?: $campaign->creative_format,
            'ends_at' => $campaign->ends_at?->toIso8601String(),
            'image_url' => $imageUrl,
            ...$logoVariants,
            'click_url' => route('ads.click', array_filter(['campaign' => $campaign->id, 'c' => $creative?->id])),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function confirmAdImpression(Request $request)
    {
        $request->validate(['token' => ['required', 'string', 'max:4096']]);
        try {
            $delivery = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($request->input('token')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) { abort(422); }
        abort_unless(($delivery['viewer'] ?? null) === $request->user()?->id && ($delivery['expires'] ?? 0) >= now()->timestamp, 403);
        return \Illuminate\Support\Facades\Cache::lock('ad-visible:'.$delivery['nonce'], 10)->block(3, function () use ($request, $delivery) {
            $key = 'ad-counted:'.$delivery['nonce'];
            if (\Illuminate\Support\Facades\Cache::has($key)) return response()->noContent();
            $campaign = AdCampaign::findOrFail($delivery['campaign']);
            $postId = $campaign->audience['promoted_post_id'] ?? null;
            abort_if($postId && ! \App\Models\Post::whereKey($postId)->where('visibility', 'public')->where('moderation_status', 'approved')->exists(), 404);
            if ($this->campaignPassesFrequencyCap($request, $campaign)) {
                $creative = $delivery['creative'] ? $campaign->creatives()->find($delivery['creative']) : null;
                $this->recordAdEvent($request, $campaign, 'impression', 0, ['delivery' => $delivery['nonce']], $creative);
            }
            \Illuminate\Support\Facades\Cache::put($key, true, now()->addHours(3));
            return response()->noContent();
        });
    }

    public function clickDeliveredAd(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:4096']]);
        try {
            $delivery = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($data['token']), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422);
        }
        abort_unless(($delivery['viewer'] ?? null) === $request->user()?->id && ($delivery['expires'] ?? 0) >= now()->timestamp, 403);
        $campaign = AdCampaign::findOrFail($delivery['campaign']);
        abort_unless($campaign->status === 'active'
            && (! $campaign->starts_at || $campaign->starts_at->lte(now()))
            && (! $campaign->ends_at || $campaign->ends_at->gt(now())), 404);
        $creative = ! empty($delivery['creative']) ? $campaign->creatives()->findOrFail($delivery['creative']) : null;
        // Return the destination instead of redirecting the authenticated API
        // request: the bearer token must never be forwarded to the advertiser.
        $this->recordAdEvent($request, $campaign, 'click', 0, ['delivery' => $delivery['nonce'] ?? null], $creative);
        $this->rememberAdClick($request, $campaign, $creative);

        return response()->json([
            'target_url' => $this->safeAdTargetUrl($creative?->target_url ?: $campaign->target_url),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function clickAd(Request $request, AdCampaign $campaign)
    {
        $creative = $this->creativeFromRequest($request, $campaign);

        if ($campaign->status === 'active'
            && (! $campaign->starts_at || $campaign->starts_at->lte(now()))
            && (! $campaign->ends_at || $campaign->ends_at->gt(now()))
            && $this->campaignHasBudgetFor($campaign, 'click')) {
            $this->recordAdEvent($request, $campaign, 'click', 0, [], $creative);
            $this->rememberAdClick($request, $campaign, $creative);
        }

        return redirect()->away($this->safeAdTargetUrl($creative?->target_url ?: $campaign->target_url));
    }

    public function conversionAd(Request $request, AdCampaign $campaign)
    {
        abort_unless($campaign->status === 'active', 404);
        abort_unless($this->allowsAdMeasurement($request), 403);

        $data = $request->validate([
            'event_type' => ['required', Rule::in(['lead', 'sale'])],
            'value_cents' => ['nullable', 'integer', 'min:0'],
            'metadata' => ['nullable', 'array'],
        ]);

        $creative = $this->creativeFromRequest($request, $campaign, $data['metadata']['creative_id'] ?? null);
        $this->recordAdEvent($request, $campaign, $data['event_type'], (int) ($data['value_cents'] ?? 0), $data['metadata'] ?? [], $creative);

        return response()->json(['ok' => true]);
    }

    public function trackAttributedAdConversion(Request $request, string $conversionType, int $valueCents = 0, array $metadata = []): ?AdEvent
    {
        $hasMeasurementConsent = $this->allowsAdMeasurement($request);
        $click = $this->attributedAdClick($request);

        if (! is_array($click) || empty($click['campaign_id']) || empty($click['clicked_at'])) {
            return null;
        }

        $attributionDays = $hasMeasurementConsent ? 14 : 1;
        if (! $this->adTimestampWithinDays($click['clicked_at'], $attributionDays)) {
            if ($request->hasSession()) {
                $request->session()->forget('last_ad_click');
            }

            return null;
        }

        $campaign = AdCampaign::query()->find($click['campaign_id']);

        if (! $campaign || $campaign->status !== 'active') {
            return null;
        }

        $creative = $this->creativeFromRequest($request, $campaign, $click['creative_id'] ?? null);
        $eventType = $conversionType === 'sale' ? 'sale' : 'lead';

        if (! $hasMeasurementConsent) {
            $dedupeKey = $this->anonymousAdCacheKey('conversion', implode('|', [
                $click['nonce'] ?? '',
                $conversionType,
                $metadata['order_id'] ?? $metadata['product_id'] ?? '',
            ]));
            if (\Illuminate\Support\Facades\Cache::has($dedupeKey)) {
                return null;
            }

            if ($conversionType === 'checkout_started' && ! empty($metadata['order_id'])) {
                \Illuminate\Support\Facades\Cache::put(
                    $this->anonymousAdCacheKey('order', (string) $metadata['order_id']),
                    ['campaign_id' => $campaign->id, 'creative_id' => $creative?->id],
                    now()->addDay(),
                );
            }

            $event = $this->recordAdEvent($request, $campaign, $eventType, $this->anonymousAdValue($valueCents), [
                'aggregate_only' => true,
                'conversion_type' => $conversionType,
                'attribution' => 'ephemeral_last_click',
            ], $creative);
            if ($event) {
                \Illuminate\Support\Facades\Cache::put($dedupeKey, true, now()->addDay());
            }

            return $event;
        }

        return $this->recordAdEvent($request, $campaign, $eventType, $valueCents, [
            ...$metadata,
            'conversion_type' => $conversionType,
            'attribution' => 'last_click',
            'clicked_at' => $click['clicked_at'],
            'target_url' => $click['target_url'] ?? null,
        ], $creative);
    }

    public function rememberMarketplaceInterest(Request $request, MarketplaceProduct $product, string $eventType = 'view'): void
    {
        if (! $this->allowsAdPersonalization($request)) {
            return;
        }

        $interests = collect($request->session()->get('ad_marketplace_interests', []))
            ->filter(fn ($row) => is_array($row) && ! empty($row['at']))
            ->filter(fn ($row) => $this->adTimestampWithinDays($row['at'], 14))
            ->reject(fn ($row) => (int) ($row['product_id'] ?? 0) === (int) $product->id)
            ->prepend([
                'product_id' => $product->id,
                'category' => $product->category,
                'title' => $product->title,
                'event_type' => $eventType,
                'at' => now()->toIso8601String(),
            ])
            ->take(20)
            ->values()
            ->all();

        $request->session()->put('ad_marketplace_interests', $interests);
    }

    private function trackAdStat(AdCampaign $campaign, ?string $metric, int $costCents = 0): void
    {
        $stat = AdCampaignStat::query()->firstOrCreate([
            'ad_campaign_id' => $campaign->id,
            // Eloquent serializes date casts as midnight timestamps on
            // SQLite. Query with that exact representation as well, or a
            // second event can miss the row and violate the daily unique key.
            'date' => today()->startOfDay(),
        ]);

        if (in_array($metric, ['impressions', 'clicks'], true)) {
            $stat->increment($metric);
        }

        if ($costCents > 0) {
            $stat->increment('spent_cents', $costCents);
        }
    }

    private function recordAdEvent(Request $request, AdCampaign $campaign, string $eventType, int $valueCents = 0, array $metadata = [], ?AdCreative $creative = null): ?AdEvent
    {
        $hasMeasurementConsent = $this->allowsAdMeasurement($request);
        $isAggregateCampaignMetric = in_array($eventType, ['impression', 'click'], true)
            || (! $hasMeasurementConsent
                && ($metadata['aggregate_only'] ?? false) === true
                && in_array($eventType, ['lead', 'sale'], true));

        if (! $hasMeasurementConsent && ! $isAggregateCampaignMetric) {
            return null;
        }

        return DB::transaction(function () use ($request, $campaign, $eventType, $valueCents, $metadata, $creative, $hasMeasurementConsent): ?AdEvent {
            $campaign = AdCampaign::query()->lockForUpdate()->find($campaign->id);
            if (! $campaign || $campaign->status !== 'active'
                || ($campaign->starts_at && $campaign->starts_at->isFuture())
                || ($campaign->ends_at && $campaign->ends_at->lte(now()))) {
                return null;
            }

            $deliveryNonce = $metadata['delivery'] ?? null;
            $isDuplicateAggregateDelivery = ! $hasMeasurementConsent && $deliveryNonce
                && AdEvent::query()
                    ->where('ad_campaign_id', $campaign->id)
                    ->where('event_type', $eventType)
                    ->where('metadata->delivery', $deliveryNonce)
                    ->exists();
            if ($isDuplicateAggregateDelivery || ($hasMeasurementConsent
                && ($this->isDuplicateAdEvent($request, $campaign, $eventType, $creative, $metadata)
                    || $this->isSuspiciousAdTraffic($request, $campaign, $eventType)))) {
                return null;
            }

            $costCents = $this->costForAdEvent($campaign, $eventType, $valueCents);
            if ($costCents > 0 && ! $this->campaignHasBudgetFor($campaign, $eventType, $costCents)) {
                return null;
            }

            $eventMetadata = $hasMeasurementConsent
                ? $metadata
                : array_filter([
                    'aggregate_only' => true,
                    'delivery' => $deliveryNonce,
                    'conversion_type' => $metadata['conversion_type'] ?? null,
                    'attribution' => $metadata['attribution'] ?? null,
                ], fn ($value) => $value !== null);
            $event = AdEvent::create([
            'ad_campaign_id' => $campaign->id,
            'ad_creative_id' => $creative?->id,
            'user_id' => $hasMeasurementConsent ? $request->user()?->id : null,
            'event_type' => $eventType,
            'objective' => $campaign->objective,
            'placement' => $campaign->placement,
            'cost_cents' => $costCents,
            'value_cents' => $valueCents,
            'currency' => 'EUR',
            'session_hash' => $hasMeasurementConsent ? $this->adViewerSessionHash($request) : null,
            'ip_hash' => $hasMeasurementConsent ? $this->adHash($request->ip()) : null,
            'user_agent_hash' => $hasMeasurementConsent ? $this->adHash((string) $request->userAgent()) : null,
            'metadata' => $eventMetadata,
            'occurred_at' => now(),
            ]);

            match ($eventType) {
                'impression' => $campaign->increment('impressions'),
                'click' => $campaign->increment('clicks'),
                default => null,
            };

            if ($creative && in_array($eventType, ['impression', 'click'], true)) {
                $creative->increment($eventType === 'impression' ? 'impressions' : 'clicks');
            }

            $this->trackAdStat($campaign, $eventType === 'impression' ? 'impressions' : ($eventType === 'click' ? 'clicks' : null), $costCents);

            if ($costCents > 0) {
                $campaign->increment('spent_cents', $costCents);
                $creative?->increment('spent_cents', $costCents);
            }

            return $event;
        });
    }

    private function rememberAdClick(Request $request, AdCampaign $campaign, ?AdCreative $creative = null): void
    {
        $click = [
            'campaign_id' => $campaign->id,
            'creative_id' => $creative?->id,
            'nonce' => (string) Str::uuid(),
            'clicked_at' => now()->toIso8601String(),
        ];
        if ($this->allowsAdMeasurement($request) || $this->allowsAdPersonalization($request)) {
            $click += [
                'placement' => $campaign->placement,
                'objective' => $campaign->objective,
                'target_url' => $creative?->target_url ?: $campaign->target_url,
            ];
        }

        if ($request->hasSession()) {
            $request->session()->put('last_ad_click', $click);
        }
        if ($request->user()) {
            \Illuminate\Support\Facades\Cache::put(
                $this->anonymousAdCacheKey('viewer', (string) $request->user()->id),
                $click,
                $this->allowsAdMeasurement($request) ? now()->addDays(14) : now()->addDay(),
            );
        }
    }

    private function attributedAdClick(Request $request): ?array
    {
        $sessionClick = $request->hasSession() ? $request->session()->get('last_ad_click') : null;
        if (is_array($sessionClick)) {
            return $sessionClick;
        }

        if (! $request->user()) {
            return null;
        }

        $cached = \Illuminate\Support\Facades\Cache::get(
            $this->anonymousAdCacheKey('viewer', (string) $request->user()->id),
        );

        return is_array($cached) ? $cached : null;
    }

    private function anonymousAdCacheKey(string $scope, string $value): string
    {
        return 'ads:anonymous:'.$scope.':'.hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function anonymousAdValue(int $valueCents): int
    {
        return max(0, (int) (round($valueCents / 500) * 500));
    }

    private function isSuspiciousAdTraffic(Request $request, AdCampaign $campaign, string $eventType): bool
    {
        if (! in_array($eventType, ['impression', 'click'], true)) {
            return false;
        }

        $sessionHash = $this->adViewerSessionHash($request);
        $ipHash = $this->adHash($request->ip());
        $userAgentHash = $this->adHash((string) $request->userAgent());
        $limit = $eventType === 'click' ? 5 : 20;

        $recentEvents = AdEvent::query()
            ->where('ad_campaign_id', $campaign->id)
            ->where('event_type', $eventType)
            ->where('occurred_at', '>=', now()->subMinute())
            ->where(function ($query) use ($request, $sessionHash, $ipHash, $userAgentHash) {
                if ($request->user()) {
                    $query->where('user_id', $request->user()->id);

                    return;
                }

                $query->where('session_hash', $sessionHash)
                    ->orWhere(function ($fallback) use ($ipHash, $userAgentHash) {
                        $fallback->where('ip_hash', $ipHash)
                            ->where('user_agent_hash', $userAgentHash);
                    });
            })
            ->count();

        return $recentEvents >= $limit;
    }

    private function costForAdEvent(AdCampaign $campaign, string $eventType, int $valueCents = 0): int
    {
        if ($campaign->is_internal) {
            return 0;
        }

        return match ($eventType) {
            'impression' => $this->cpmImpressionCost($campaign),
            'click' => $campaign->objective === 'traffic' ? $this->adPrice('ads_cpc_cents', 30) : 0,
            'lead' => $campaign->objective === 'leads' ? $this->adPrice('ads_cpl_cents', 200) : 0,
            'sale' => $campaign->objective === 'sales' ? (int) round($valueCents * ($this->adPrice('ads_cpa_percent', 10) / 100)) : 0,
            default => 0,
        };
    }

    private function cpmImpressionCost(AdCampaign $campaign): int
    {
        if ($campaign->objective !== 'awareness') {
            return 0;
        }

        $cpmCents = max(1, $this->adPrice('ads_cpm_cents', 500));
        $interval = max(1, (int) floor(1000 / $cpmCents));
        $todayImpressions = (int) $this->todayAdStat($campaign)?->impressions;

        return (($todayImpressions + 1) % $interval) === 0 ? 1 : 0;
    }

    private function campaignHasBudgetFor(AdCampaign $campaign, string $eventType, ?int $costCents = null): bool
    {
        if ($campaign->is_internal) {
            return true;
        }

        $cost = $costCents ?? $this->costForAdEvent($campaign, $eventType);
        $remaining = max(0, (int) $campaign->budget_cents - (int) $campaign->spent_cents);

        if ($cost > $remaining) {
            return false;
        }

        if ((int) $campaign->daily_budget_cents <= 0) {
            return true;
        }

        $todaySpent = (int) ($this->todayAdStat($campaign)?->spent_cents ?? 0);

        return ($todaySpent + $cost) <= (int) $campaign->daily_budget_cents;
    }

    private function campaignPassesFrequencyCap(Request $request, AdCampaign $campaign): bool
    {
        $cap = $this->frequencyCapForPlacement((string) $campaign->placement);

        if ($cap <= 0) {
            return true;
        }

        if (array_key_exists('viewer_impressions_today', $campaign->getAttributes())) {
            return (int) $campaign->getAttribute('viewer_impressions_today') < $cap;
        }

        $sessionHash = $this->adViewerSessionHash($request);
        $ipHash = $this->adHash($request->ip());
        $userAgentHash = $this->adHash((string) $request->userAgent());

        $seenToday = AdEvent::query()
            ->where('ad_campaign_id', $campaign->id)
            ->where('event_type', 'impression')
            ->where('occurred_at', '>=', today())
            ->where(function ($query) use ($request, $sessionHash, $ipHash, $userAgentHash) {
                if ($request->user()) {
                    $query->where('user_id', $request->user()->id);

                    return;
                }

                $query->where('session_hash', $sessionHash)
                    ->orWhere(function ($fallback) use ($ipHash, $userAgentHash) {
                        $fallback->where('ip_hash', $ipHash)
                            ->where('user_agent_hash', $userAgentHash);
                    });
            })
            ->count();

        return $seenToday < $cap;
    }

    private function frequencyCapForPlacement(?string $placement): int
    {
        $fallback = (int) $this->adSetting('ads_frequency_cap_per_day', 3);

        return match ($placement) {
            'feed' => (int) $this->adSetting('ads_frequency_cap_feed', $fallback ?: 3),
            'sidebar' => (int) $this->adSetting('ads_frequency_cap_sidebar', $fallback ?: 6),
            'marketplace_card' => (int) $this->adSetting('ads_frequency_cap_marketplace_card', $fallback ?: 3),
            'sponsor_section' => (int) $this->adSetting('ads_frequency_cap_sponsor_section', $fallback ?: 4),
            default => $fallback,
        };
    }

    private function campaignPassesBudgetPacing(AdCampaign $campaign): bool
    {
        if ($campaign->is_internal || (int) $campaign->daily_budget_cents <= 0) {
            return true;
        }

        $todaySpent = (int) ($this->todayAdStat($campaign)?->spent_cents ?? 0);
        $minutesElapsed = max(1, today()->diffInMinutes(now()));
        $dayProgress = min(1, $minutesElapsed / 1440);
        $dailyBudget = (int) $campaign->daily_budget_cents;
        $buffer = max(100, (int) round($dailyBudget * 0.12));
        $allowedSpend = (int) round($dailyBudget * $dayProgress) + $buffer;

        return $todaySpent <= $allowedSpend;
    }

    private function campaignMatchesAudience(Request $request, AdCampaign $campaign): bool
    {
        $score = $this->campaignAudienceScore($request, $campaign);

        return $score > 0;
    }

    private function campaignAudienceScore(Request $request, AdCampaign $campaign): float
    {
        $audience = is_array($campaign->audience) ? $campaign->audience : [];

        if ($campaign->is_internal || $audience === []) {
            return 1.0;
        }

        $user = $request->user();
        $locations = collect($audience['locations'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $interests = collect($audience['interests'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $excludedLocations = collect($audience['excluded_locations'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $excludedInterests = collect($audience['excluded_interests'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $devices = collect($audience['devices'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $languages = collect($audience['languages'] ?? [])->map(fn ($value) => Str::lower(trim((string) $value)))->filter();
        $hours = collect($audience['hours'] ?? [])->map(fn ($value) => trim((string) $value))->filter();
        $ageMin = filled($audience['age_min'] ?? null) ? (int) $audience['age_min'] : null;
        $ageMax = filled($audience['age_max'] ?? null) ? (int) $audience['age_max'] : null;

        $hasTargeting = $locations->isNotEmpty()
            || $interests->isNotEmpty()
            || $excludedLocations->isNotEmpty()
            || $excludedInterests->isNotEmpty()
            || $devices->isNotEmpty()
            || $languages->isNotEmpty()
            || $hours->isNotEmpty()
            || $ageMin
            || $ageMax;

        if (! $hasTargeting) {
            return 1.0;
        }

        $requestDevice = $this->requestDevice($request);

        if ($devices->isNotEmpty() && ! $devices->contains($requestDevice)) {
            return 0.0;
        }

        if ($languages->isNotEmpty()) {
            $requestLanguages = $this->requestLanguages($request);
            $matchesLanguage = $languages->contains(function (string $language) use ($requestLanguages) {
                return $requestLanguages->contains(fn (string $requestLanguage) => $requestLanguage === $language || Str::startsWith($requestLanguage, $language.'-') || Str::startsWith($language, $requestLanguage.'-'));
            });

            if (! $matchesLanguage) {
                return 0.0;
            }
        }

        if ($hours->isNotEmpty() && ! $this->matchesAnyAdHourWindow($hours)) {
            return 0.0;
        }

        if (! $user) {
            return ($ageMin || $ageMax || $interests->isNotEmpty()) ? 0.35 : 0.7;
        }

        $score = 1.0;

        if ($devices->isNotEmpty()) {
            $score *= 1.1;
        }

        if ($languages->isNotEmpty()) {
            $score *= 1.08;
        }

        if ($ageMin || $ageMax) {
            $age = $user->birth_date?->age;

            if (! $age) {
                $score *= 0.7;
            } elseif (($ageMin && $age < $ageMin) || ($ageMax && $age > $ageMax)) {
                return 0.0;
            } else {
                $score *= 1.15;
            }
        }

        $userLocations = collect([$user->country, $user->city, $user->state])
            ->map(fn ($value) => Str::lower(trim((string) $value)))
            ->filter();

        if ($excludedLocations->isNotEmpty() && $excludedLocations->contains(function (string $location) use ($userLocations) {
            return $userLocations->contains(fn (string $userLocation) => $userLocation !== '' && (str_contains($userLocation, $location) || str_contains($location, $userLocation)));
        })) {
            return 0.0;
        }

        if ($locations->isNotEmpty()) {
            $matchesLocation = $locations->contains(function (string $location) use ($userLocations) {
                return $userLocations->contains(fn (string $userLocation) => $userLocation !== '' && (str_contains($userLocation, $location) || str_contains($location, $userLocation)));
            });

            if (! $matchesLocation) {
                return 0.0;
            }

            $score *= 1.25;
        }

        $userInterests = collect($user->event_default_sport_ids ?? [])
            ->map(fn ($value) => (string) $value)
            ->merge($user->sportProfiles()->with('sport:id,name,slug,category')->get()->flatMap(function ($profile) {
                return [
                    $profile->sport_id,
                    $profile->sport?->name,
                    $profile->sport?->slug,
                    $profile->sport?->category,
                ];
            }))
            ->map(fn ($value) => Str::lower(trim((string) $value)))
            ->filter()
            ->unique();

        if ($excludedInterests->isNotEmpty() && $excludedInterests->contains(function (string $interest) use ($userInterests) {
            return $userInterests->contains(fn (string $userInterest) => $userInterest !== '' && (str_contains($userInterest, $interest) || str_contains($interest, $userInterest)));
        })) {
            return 0.0;
        }

        if ($interests->isNotEmpty()) {
            $matchesInterest = $interests->contains(function (string $interest) use ($userInterests) {
                return $userInterests->contains(fn (string $userInterest) => $userInterest !== '' && (str_contains($userInterest, $interest) || str_contains($interest, $userInterest)));
            });

            if (! $matchesInterest) {
                $score *= 0.45;
            } else {
                $score *= 1.35;
            }
        }

        return max(0.0, min(2.5, $score));
    }

    private function requestDevice(Request $request): string
    {
        $nativeDevice = $request->header('X-Airmius-Ad-Device');
        if ($request->is('api/v1/*') && in_array($nativeDevice, ['mobile', 'tablet', 'desktop'], true)) {
            return $nativeDevice;
        }

        $agent = Str::lower((string) $request->userAgent());

        if (str_contains($agent, 'ipad') || str_contains($agent, 'tablet')) {
            return 'tablet';
        }

        if (str_contains($agent, 'mobile') || str_contains($agent, 'iphone') || str_contains($agent, 'android')) {
            return 'mobile';
        }

        return 'desktop';
    }

    private function requestLanguages(Request $request)
    {
        $languages = $request->header('X-Locale')
            ?: $request->header('X-App-Locale')
            ?: $request->header('X-Airmius-Locale')
            ?: $request->header('Accept-Language')
            ?: app()->getLocale();

        return collect(explode(',', (string) $languages))
            ->map(fn (string $language) => Str::lower(trim(explode(';', $language)[0] ?? '')))
            ->filter()
            ->flatMap(fn (string $language) => [$language, Str::before($language, '-')])
            ->filter()
            ->unique()
            ->values();
    }

    private function matchesAnyAdHourWindow($windows): bool
    {
        $currentMinutes = ((int) now()->format('H')) * 60 + (int) now()->format('i');

        return collect($windows)->contains(function (string $window) use ($currentMinutes) {
            if (! preg_match('/^(\d{1,2})(?::(\d{2}))?\s*-\s*(\d{1,2})(?::(\d{2}))?$/', trim($window), $matches)) {
                return false;
            }

            $start = min(23, (int) $matches[1]) * 60 + min(59, (int) ($matches[2] ?? 0));
            $end = min(23, (int) $matches[3]) * 60 + min(59, (int) ($matches[4] ?? 59));

            if ($start <= $end) {
                return $currentMinutes >= $start && $currentMinutes <= $end;
            }

            return $currentMinutes >= $start || $currentMinutes <= $end;
        });
    }

    private function campaignPaymentCompleted(AdCampaign $campaign): bool
    {
        return CommerceOrder::query()
            ->where('type', 'ads_campaign')
            ->where('orderable_type', AdCampaign::class)
            ->where('orderable_id', $campaign->id)
            ->where('status', 'completed')
            ->exists();
    }

    private function authorizeOwnCampaign(Request $request, AdCampaign $campaign): void
    {
        if ($campaign->club_id && ! $campaign->sponsor_id) {
            abort_unless(ClubPermissions::allows(Club::findOrFail($campaign->club_id), $request->user(), ClubPermissions::ADVERTISING_EDIT), 403);
            return;
        }
        if ($campaign->sponsor_id) {
            $sponsor = $campaign->sponsor()->first();
            abort_unless($sponsor && $this->sponsorOrganizations->can($request->user(), $sponsor, 'campaigns'), 403);

            return;
        }

        abort_unless((int) $campaign->user_id === (int) $request->user()->id, 403);
    }

    private function sponsorContext(Request $request): ?Sponsor
    {
        $requestedId = $request->integer('sponsor_id') ?: null;
        if (! $requestedId
            && ($request->user()->can('system.manage') || $request->user()->hasRole('sponsor_manager'))
            && ! $request->user()->hasRole('sponsor')) {
            return null;
        }
        $sponsor = $this->sponsorOrganizations->resolve($request->user(), $requestedId);

        abort_if($requestedId && ! $sponsor, 403);

        return $sponsor;
    }

    private function campaignSponsorForWrite(Request $request, ?int $requestedId): ?Sponsor
    {
        if (! $requestedId
            && ($request->user()->can('system.manage') || $request->user()->hasRole('sponsor_manager'))
            && ! $request->user()->hasRole('sponsor')) {
            return null;
        }

        $organizations = $this->sponsorOrganizations->organizations($request->user())
            ->filter(fn (Sponsor $sponsor) => $this->sponsorOrganizations->can($request->user(), $sponsor, 'campaigns'))
            ->values();

        $sponsor = $requestedId
            ? $organizations->firstWhere('id', $requestedId)
            : ($organizations->count() === 1 ? $organizations->first() : null);

        abort_if($requestedId && ! $sponsor, 403);

        if (! $requestedId && $organizations->count() > 1) {
            throw ValidationException::withMessages([
                'sponsor_id' => 'Bitte wähle den Sponsor-Arbeitsbereich für diese Kampagne aus.',
            ]);
        }

        return $sponsor;
    }

    private function accessibleCampaigns(Request $request, ?Sponsor $sponsor = null)
    {
        if ($sponsor) {
            return AdCampaign::query()->where('sponsor_id', $sponsor->id);
        }

        $organizationIds = $this->sponsorOrganizations->organizations($request->user())->pluck('id');

        return AdCampaign::query()->where(function ($query) use ($request, $organizationIds): void {
            $query->where('user_id', $request->user()->id);
            if ($organizationIds->isNotEmpty()) {
                $query->orWhereIn('sponsor_id', $organizationIds);
            }
        });
    }

    private function sponsorOrganizationResource(Request $request, Sponsor $sponsor): array
    {
        return [
            'id' => $sponsor->id,
            'name' => $sponsor->name,
            'role' => $this->sponsorOrganizations->role($request->user(), $sponsor),
            'can_manage_campaigns' => $this->sponsorOrganizations->can($request->user(), $sponsor, 'campaigns'),
            'can_manage_finance' => $this->sponsorOrganizations->can($request->user(), $sponsor, 'finance'),
        ];
    }

    private function auditSponsorCampaign(Request $request, AdCampaign $campaign, string $action, array $metadata = []): void
    {
        if (! $campaign->sponsor_id) {
            return;
        }

        $sponsor = $campaign->sponsor()->first();
        if ($sponsor) {
            $this->sponsorOrganizations->audit($sponsor, $request->user(), $action, [
                'campaign_id' => $campaign->id,
                ...$metadata,
            ]);
        }
    }

    private function todayAdStat(AdCampaign $campaign): ?AdCampaignStat
    {
        if ($campaign->relationLoaded('stats')) {
            return $campaign->stats->firstWhere('date', today()->toDateString()) ?: $campaign->stats->first();
        }

        return $campaign->stats()->where('date', today()->toDateString())->first();
    }

    private function chooseCampaignForDelivery($campaigns, Request $request): ?AdCampaign
    {
        $priorityCampaigns = $campaigns
            ->filter(fn (AdCampaign $campaign) => $campaign->is_internal && $campaign->force_priority)
            ->values();

        if ($priorityCampaigns->isNotEmpty()) {
            return $this->chooseWeightedCampaign($priorityCampaigns, $request);
        }

        $weighted = $campaigns
            ->map(fn (AdCampaign $campaign) => ['campaign' => $campaign, 'weight' => $this->campaignDeliveryWeight($campaign, $request)])
            ->filter(fn (array $item) => $item['weight'] > 0)
            ->values();

        $total = (int) $weighted->sum('weight');

        if ($total <= 0) {
            return null;
        }

        $pick = random_int(1, $total);

        foreach ($weighted as $item) {
            $pick -= $item['weight'];

            if ($pick <= 0) {
                return $item['campaign'];
            }
        }

        return $weighted->first()['campaign'] ?? null;
    }

    private function chooseWeightedCampaign($campaigns, Request $request): ?AdCampaign
    {
        $weighted = $campaigns
            ->map(fn (AdCampaign $campaign) => ['campaign' => $campaign, 'weight' => $this->campaignDeliveryWeight($campaign, $request)])
            ->filter(fn (array $item) => $item['weight'] > 0)
            ->values();

        $total = (int) $weighted->sum('weight');

        if ($total <= 0) {
            return null;
        }

        $pick = random_int(1, $total);

        foreach ($weighted as $item) {
            $pick -= $item['weight'];

            if ($pick <= 0) {
                return $item['campaign'];
            }
        }

        return $weighted->first()['campaign'] ?? null;
    }

    private function campaignDeliveryWeight(AdCampaign $campaign, Request $request): int
    {
        if ($campaign->is_internal) {
            return $campaign->force_priority ? 10000 : 500;
        }

        $impressions = max(1, (int) $campaign->impressions);
        $clicks = (int) $campaign->clicks;
        $ctr = $clicks / $impressions;
        $budgetRemainingRatio = max(0.1, ((int) $campaign->budget_cents - (int) $campaign->spent_cents) / max(1, (int) $campaign->budget_cents));
        $freshnessBoost = $impressions < 100 ? 1.5 : 1;
        $pacingBoost = $this->campaignPacingWeight($campaign);
        $fairnessBoost = $this->campaignFairnessWeight($campaign);
        $conversionBoost = $this->campaignConversionWeight($campaign);
        $retargetingBoost = $this->campaignRetargetingWeight($request, $campaign);

        $objectiveWeight = match ($campaign->objective) {
            'traffic' => 1 + min(3, $ctr * 100),
            'awareness' => 1 + min(2, 100 / $impressions),
            'leads', 'sales' => 1 + min(2, $ctr * 45),
            default => 1,
        };

        return max(1, (int) round(100 * $objectiveWeight * $budgetRemainingRatio * $freshnessBoost * $pacingBoost * $fairnessBoost * $conversionBoost * $retargetingBoost));
    }

    private function campaignPacingWeight(AdCampaign $campaign): float
    {
        if ((int) $campaign->daily_budget_cents <= 0) {
            return 1.0;
        }

        $todaySpent = (int) ($this->todayAdStat($campaign)?->spent_cents ?? 0);
        $minutesElapsed = max(1, today()->diffInMinutes(now()));
        $expectedSpend = max(1, (int) round((int) $campaign->daily_budget_cents * min(1, $minutesElapsed / 1440)));

        if ($todaySpent < $expectedSpend * 0.55) {
            return 1.45;
        }

        if ($todaySpent > $expectedSpend * 1.25) {
            return 0.45;
        }

        return 1.0;
    }

    private function campaignConversionWeight(AdCampaign $campaign): float
    {
        if ($campaign->is_internal || ! in_array($campaign->objective, ['leads', 'sales'], true)) {
            return 1.0;
        }

        $metrics = $this->campaignRecentEventMetrics($campaign);
        $clicks = max(1, (int) ($metrics['click'] ?? 0));
        $leads = (int) ($metrics['lead'] ?? 0);
        $sales = (int) ($metrics['sale'] ?? 0);
        $conversions = $leads + ($sales * 2);

        if ($clicks < 10 && $conversions === 0) {
            return 1.0;
        }

        if ($conversions === 0) {
            return 0.72;
        }

        return min(2.6, 1 + (($conversions / $clicks) * 7));
    }

    private function campaignRetargetingWeight(Request $request, AdCampaign $campaign): float
    {
        if (! $request->hasSession() || ! $this->allowsAdPersonalization($request)) {
            return 1.0;
        }

        $boost = 1.0;
        $lastClick = $request->session()->get('last_ad_click');

        if (is_array($lastClick) && (int) ($lastClick['campaign_id'] ?? 0) === (int) $campaign->id && ! empty($lastClick['clicked_at'])) {
            $boost *= $this->adTimestampWithinDays($lastClick['clicked_at'], 7) ? 1.75 : 1.2;
        }

        $audience = is_array($campaign->audience) ? $campaign->audience : [];
        $campaignInterests = collect($audience['interests'] ?? [])
            ->map(fn ($value) => Str::lower(trim((string) $value)))
            ->filter();

        if ($campaignInterests->isNotEmpty()) {
            $marketplaceInterests = collect($request->session()->get('ad_marketplace_interests', []))
                ->filter(fn ($row) => is_array($row) && ! empty($row['at']) && $this->adTimestampWithinDays($row['at'], 14))
                ->flatMap(fn ($row) => [$row['category'] ?? null, $row['title'] ?? null])
                ->map(fn ($value) => Str::lower(trim((string) $value)))
                ->filter();

            $matches = $campaignInterests->contains(function (string $interest) use ($marketplaceInterests) {
                return $marketplaceInterests->contains(fn (string $value) => $value !== '' && (str_contains($value, $interest) || str_contains($interest, $value)));
            });

            if ($matches) {
                $boost *= 1.45;
            }
        }

        return min(2.4, $boost);
    }

    private function allowsAdPersonalization(Request $request): bool
    {
        return (bool) $request->user()?->ads_personalization_consent;
    }

    private function allowsAdMeasurement(Request $request): bool
    {
        return (bool) $request->user()?->ads_measurement_consent;
    }

    private function adTimestampWithinDays(?string $timestamp, int $days): bool
    {
        if (! $timestamp) {
            return false;
        }

        try {
            return now()->diffInDays(Carbon::parse($timestamp)) <= $days;
        } catch (\Throwable) {
            return false;
        }
    }

    private function campaignRecentEventMetrics(AdCampaign $campaign): array
    {
        if (array_key_exists('delivery_recent_metrics', $campaign->getAttributes())) {
            return (array) $campaign->getAttribute('delivery_recent_metrics');
        }

        static $cache = [];

        if (array_key_exists($campaign->id, $cache)) {
            return $cache[$campaign->id];
        }

        return $cache[$campaign->id] = AdEvent::query()
            ->select('event_type', DB::raw('COUNT(*) as total'))
            ->where('ad_campaign_id', $campaign->id)
            ->where('occurred_at', '>=', now()->subDays(14))
            ->whereIn('event_type', ['click', 'lead', 'sale'])
            ->groupBy('event_type')
            ->pluck('total', 'event_type')
            ->map(fn ($value) => (int) $value)
            ->all();
    }

    private function campaignFairnessWeight(AdCampaign $campaign): float
    {
        if ($campaign->is_internal) {
            return 1.0;
        }

        $impressions = (int) $campaign->impressions;
        $budgetCents = max(1, (int) $campaign->budget_cents);
        $smallBudget = $budgetCents <= (int) $this->adSetting('ads_small_campaign_budget_cents', 5000);

        if ($impressions < 50) {
            return $smallBudget ? 1.9 : 1.35;
        }

        if ($smallBudget && $impressions < 250) {
            return 1.35;
        }

        return 1.0;
    }

    private function creativeConversionWeight(AdCreative $creative): float
    {
        $metrics = $this->creativeRecentEventMetrics($creative);
        $clicks = max(1, (int) ($metrics['click'] ?? 0));
        $conversions = (int) ($metrics['lead'] ?? 0) + (((int) ($metrics['sale'] ?? 0)) * 2);

        if ($conversions === 0) {
            return $clicks >= 20 ? 0.82 : 1.0;
        }

        return min(2.2, 1 + (($conversions / $clicks) * 6));
    }

    private function creativeRecentEventMetrics(AdCreative $creative): array
    {
        if (array_key_exists('delivery_recent_metrics', $creative->getAttributes())) {
            return (array) $creative->getAttribute('delivery_recent_metrics');
        }

        static $cache = [];

        if (array_key_exists($creative->id, $cache)) {
            return $cache[$creative->id];
        }

        return $cache[$creative->id] = AdEvent::query()
            ->select('event_type', DB::raw('COUNT(*) as total'))
            ->where('ad_creative_id', $creative->id)
            ->where('occurred_at', '>=', now()->subDays(14))
            ->whereIn('event_type', ['click', 'lead', 'sale'])
            ->groupBy('event_type')
            ->pluck('total', 'event_type')
            ->map(fn ($value) => (int) $value)
            ->all();
    }

    private function loadCampaignDeliverySignals($campaigns, Request $request): void
    {
        $campaignIds = $campaigns->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();

        if ($campaignIds->isEmpty()) {
            return;
        }

        $recentMetrics = AdEvent::query()
            ->select(['ad_campaign_id', 'event_type', DB::raw('COUNT(*) as total')])
            ->whereIn('ad_campaign_id', $campaignIds)
            ->where('occurred_at', '>=', now()->subDays(14))
            ->whereIn('event_type', ['click', 'lead', 'sale'])
            ->groupBy('ad_campaign_id', 'event_type')
            ->get()
            ->groupBy('ad_campaign_id')
            ->map(fn ($rows) => $rows->pluck('total', 'event_type')->map(fn ($value) => (int) $value)->all());

        $sessionHash = $this->adViewerSessionHash($request);
        $ipHash = $this->adHash($request->ip());
        $userAgentHash = $this->adHash((string) $request->userAgent());
        $viewerImpressions = AdEvent::query()
            ->select(['ad_campaign_id', DB::raw('COUNT(*) as total')])
            ->whereIn('ad_campaign_id', $campaignIds)
            ->where('event_type', 'impression')
            ->where('occurred_at', '>=', today())
            ->where(function ($query) use ($request, $sessionHash, $ipHash, $userAgentHash): void {
                if ($request->user()) {
                    $query->where('user_id', $request->user()->id);

                    return;
                }

                $query->where('session_hash', $sessionHash)
                    ->orWhere(function ($fallback) use ($ipHash, $userAgentHash): void {
                        $fallback->where('ip_hash', $ipHash)
                            ->where('user_agent_hash', $userAgentHash);
                    });
            })
            ->groupBy('ad_campaign_id')
            ->pluck('total', 'ad_campaign_id');

        $campaigns->each(function (AdCampaign $campaign) use ($recentMetrics, $viewerImpressions): void {
            $campaign->setAttribute('delivery_recent_metrics', $recentMetrics->get($campaign->id, []));
            $campaign->setAttribute('viewer_impressions_today', (int) $viewerImpressions->get($campaign->id, 0));
        });
    }

    private function loadCreativeDeliverySignals(AdCampaign $campaign): void
    {
        $creatives = $campaign->relationLoaded('creatives')
            ? $campaign->creatives
            : $campaign->creatives()->get();
        $creativeIds = $creatives->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();

        if ($creativeIds->isEmpty()) {
            return;
        }

        $metrics = AdEvent::query()
            ->select(['ad_creative_id', 'event_type', DB::raw('COUNT(*) as total')])
            ->whereIn('ad_creative_id', $creativeIds)
            ->where('occurred_at', '>=', now()->subDays(14))
            ->whereIn('event_type', ['click', 'lead', 'sale'])
            ->groupBy('ad_creative_id', 'event_type')
            ->get()
            ->groupBy('ad_creative_id')
            ->map(fn ($rows) => $rows->pluck('total', 'event_type')->map(fn ($value) => (int) $value)->all());

        $creatives->each(fn (AdCreative $creative) => $creative->setAttribute(
            'delivery_recent_metrics',
            $metrics->get($creative->id, []),
        ));
    }

    private function chooseCreativeForDelivery(AdCampaign $campaign): ?AdCreative
    {
        $creatives = $campaign->relationLoaded('creatives')
            ? $campaign->creatives
            : $campaign->creatives()->get();

        $weighted = $creatives
            ->filter(fn (AdCreative $creative) => $creative->is_active)
            ->map(function (AdCreative $creative) {
                $impressions = max(1, (int) $creative->impressions);
                $clicks = (int) $creative->clicks;
                $ctr = $clicks / $impressions;
                $ctrBoost = $impressions >= 30 ? 1 + min(3, $ctr * 100) : 1.1;
                $freshnessBoost = $impressions < 50 ? 1.4 : 1;
                $learningPenalty = ($impressions >= 100 && $ctr < 0.002) ? 0.45 : 1;
                $conversionBoost = $this->creativeConversionWeight($creative);

                return [
                    'creative' => $creative,
                    'weight' => max(1, (int) round((int) $creative->weight * $ctrBoost * $freshnessBoost * $learningPenalty * $conversionBoost)),
                ];
            })
            ->values();

        $total = (int) $weighted->sum('weight');

        if ($total <= 0) {
            return null;
        }

        $pick = random_int(1, $total);

        foreach ($weighted as $item) {
            $pick -= $item['weight'];

            if ($pick <= 0) {
                return $item['creative'];
            }
        }

        return $weighted->first()['creative'] ?? null;
    }

    private function creativeFromRequest(Request $request, AdCampaign $campaign, mixed $fallbackId = null): ?AdCreative
    {
        $creativeId = $request->query('c') ?: $request->input('creative_id') ?: $fallbackId;

        if (! $creativeId) {
            return null;
        }

        return AdCreative::query()
            ->where('ad_campaign_id', $campaign->id)
            ->whereKey($creativeId)
            ->first();
    }

    private function creativeImageUrl(?AdCreative $creative): ?string
    {
        if (! $creative) {
            return null;
        }

        return UploadStorage::url($creative->creative_image_path) ?: $creative->creative_image_url;
    }

    private function syncAdCreatives(AdCampaign $campaign, array $creativeRows, ?AdGroup $group = null, ?string $adName = null, bool $createFallback = true): int
    {
        $rows = collect($creativeRows)
            ->map(fn (array $row, int $index) => [
                'ad_group_id' => $group?->id,
                'ad_name' => $adName,
                'name' => filled($row['name'] ?? null) ? trim((string) $row['name']) : 'Variante '.chr(65 + $index),
                'headline' => filled($row['headline'] ?? null) ? trim((string) $row['headline']) : null,
                'description' => filled($row['description'] ?? null) ? trim((string) $row['description']) : null,
                'primary_text' => filled($row['primary_text'] ?? null) ? trim((string) $row['primary_text']) : null,
                'target_url' => filled($row['target_url'] ?? null) ? trim((string) $row['target_url']) : null,
                'cta_label' => filled($row['cta_label'] ?? null) ? trim((string) $row['cta_label']) : null,
                'creative_format' => $campaign->creative_format,
                'creative_image_url' => filled($row['creative_image_url'] ?? null) ? trim((string) $row['creative_image_url']) : null,
                'weight' => max(1, (int) ($row['weight'] ?? 100)),
                'is_active' => (bool) ($row['is_active'] ?? true),
            ])
            ->filter(fn (array $row) => filled($row['headline']) || filled($row['primary_text']) || filled($row['creative_image_url']))
            ->values();

        if ($rows->isEmpty() && $createFallback) {
            $rows = collect([[
                'ad_group_id' => $group?->id,
                'ad_name' => $adName,
                'name' => 'Variante A',
                'headline' => $campaign->headline,
                'description' => $campaign->description,
                'primary_text' => $campaign->primary_text,
                'target_url' => $campaign->target_url,
                'cta_label' => $campaign->cta_label,
                'creative_format' => $campaign->creative_format,
                'creative_image_path' => $campaign->creative_image_path,
                'creative_image_url' => $campaign->creative_image_url,
                'weight' => 100,
                'is_active' => true,
            ]]);
        }

        $rows->each(fn (array $row) => $campaign->creatives()->create($row));

        return $rows->count();
    }

    private function isDuplicateAdEvent(Request $request, AdCampaign $campaign, string $eventType, ?AdCreative $creative = null, array $metadata = []): bool
    {
        $windowMinutes = match ($eventType) {
            'impression' => 10,
            'click' => 30,
            default => 60,
        };

        return AdEvent::query()
            ->where('ad_campaign_id', $campaign->id)
            ->when($creative, fn ($query) => $query->where('ad_creative_id', $creative->id))
            ->where('event_type', $eventType)
            ->when($metadata['conversion_type'] ?? null, fn ($query, $conversionType) => $query->where('metadata->conversion_type', $conversionType))
            ->when($metadata['order_id'] ?? null, fn ($query, $orderId) => $query->where('metadata->order_id', $orderId))
            ->where('session_hash', $this->adViewerSessionHash($request))
            ->where('occurred_at', '>=', now()->subMinutes($windowMinutes))
            ->exists();
    }

    private function adPrice(string $key, int $default): int
    {
        return max(0, (int) $this->adSetting($key, $default));
    }

    private function adSetting(string $key, mixed $default = null): mixed
    {
        static $cache = [];

        return $cache[$key] ??= Setting::valueFor($key, $default);
    }

    private function safeAdTargetUrl(?string $targetUrl): string
    {
        if (! is_string($targetUrl) || filter_var($targetUrl, FILTER_VALIDATE_URL) === false) {
            return route('guest.pricing');
        }

        $scheme = strtolower((string) parse_url($targetUrl, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true)
            ? $targetUrl
            : route('guest.pricing');
    }

    private function adViewerSessionHash(Request $request): ?string
    {
        // Native bearer requests do not have a browser session.
        return $this->adHash($request->hasSession()
            ? $request->session()->getId()
            : ($request->user() ? 'user:'.$request->user()->id : null));
    }

    private function adHash(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function splitCampaignList(?string $value): array
    {
        return collect(preg_split('/[,;\n]+/', (string) $value))
            ->map(fn ($item) => trim($item))
            ->filter()
            ->values()
            ->all();
    }

    public function stripeWebhook(Request $request)
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');

        if (! $this->payments->isValidStripeSignature($payload, $signature)) {
            return response('Invalid signature', 400);
        }

        $event = json_decode($payload, true);
        $object = $event['data']['object'] ?? [];

        app(ProviderWebhookEventService::class)->handle('stripe', 'commerce', $event['id'] ?? null, $event['type'] ?? null, function () use ($event, $object) {
            if (($event['type'] ?? null) === 'checkout.session.completed') {
                $order = CommerceOrder::query()
                    ->where('provider', 'stripe')
                    ->where('provider_checkout_id', $object['id'] ?? null)
                    ->first();

                if ($order) {
                    $order->update(['payload' => $event]);
                    $this->activate($order);
                }
            }

            return null;
        });

        return response('ok');
    }

    public function paypalWebhook(Request $request)
    {
        if (! $this->payments->isValidPayPalWebhook($request)) {
            return response('Invalid signature', 400);
        }

        $event = $request->all();
        $resource = $event['resource'] ?? [];
        $orderId = $resource['supplementary_data']['related_ids']['order_id'] ?? $resource['id'] ?? null;

        app(ProviderWebhookEventService::class)->handle('paypal', 'commerce', $event['id'] ?? null, $event['event_type'] ?? null, function () use ($event, $orderId) {
            if (filled($orderId) && in_array($event['event_type'] ?? null, ['CHECKOUT.ORDER.APPROVED', 'PAYMENT.CAPTURE.COMPLETED'], true)) {
                DB::transaction(function () use ($event, $orderId) {
                    $order = CommerceOrder::query()
                        ->where('provider', 'paypal')
                        ->where('provider_checkout_id', $orderId)
                        ->lockForUpdate()
                        ->first();

                    if ($order) {
                        $order->update(['payload' => [...($order->payload ?: []), ...$event]]);
                        $this->activate($order);
                    }
                });
            }

            return null;
        });

        return response('ok');
    }

    public function activate(CommerceOrder $order): void
    {
        if ($order->status === 'completed') {
            return;
        }

        if ($order->type === 'addon' && $order->orderable instanceof SubscriptionAddon) {
            SubscriptionAddonPurchase::query()->updateOrCreate(
                [
                    'subscription_addon_id' => $order->orderable_id,
                    'club_id' => $order->club_id,
                    'user_id' => $order->user_id,
                ],
                [
                    'status' => 'active',
                    'current_period_ends_at' => $order->billing_interval === 'yearly' ? now()->addYear() : now()->addMonth(),
                ],
            );
        }

        if (in_array($order->type, ['marketplace_product', 'marketplace_cart'], true)) {
            DB::transaction(function () use ($order) {
                $order->loadMissing('items');
                if ($order->items->isEmpty() && $order->orderable instanceof MarketplaceProduct) {
                    $this->createOrderItem($order, $order->orderable, $order->payload['pricing'] ?? [], 1);
                    $order->load('items');
                }

                foreach ($order->items as $item) {
                    if ($item->orderable_type !== MarketplaceProduct::class || ! $item->orderable_id) {
                        continue;
                    }

                    $product = MarketplaceProduct::query()->lockForUpdate()->find($item->orderable_id);

                    if (! $product) {
                        continue;
                    }

                    abort_unless($item->stock_reserved || $this->cartService->hasSellableStock($product), 422, $product->title.' ist nicht mehr verfügbar.');

                    if ($item->stock_reserved && ! $item->marketplace_product_inventory_id) {
                        $item->forceFill(['stock_reserved' => false])->save();
                    }
                    if (! (bool) $product->manages_stock) {
                        continue;
                    }

                    $stockAfter = null;
                    if ($item->commerce_warehouse_id) {
                        $inventory = MarketplaceProductInventory::query()
                            ->where('marketplace_product_id', $product->id)
                            ->where('commerce_warehouse_id', $item->commerce_warehouse_id)
                            ->where('variant_key', $item->variant_key ?? '')
                            ->lockForUpdate()
                            ->first();

                        abort_unless($inventory && ($item->stock_reserved ? $inventory->stock_quantity : $inventory->availableQuantity()) >= (int) $item->quantity, 422, $product->title.' ist nicht ausreichend im Zielland auf Lager.');
                        if ($item->stock_reserved) {
                            $inventory->decrement('reserved_quantity', (int) $item->quantity);
                            $item->forceFill(['stock_reserved' => false])->save();
                        }
                        $inventory->decrement('stock_quantity', (int) $item->quantity);
                        $inventory->refresh();
                        $stockAfter = $inventory->availableQuantity();
                        $product->forceFill(['stock_quantity' => $product->inventories()->where('is_active', true)->sum('stock_quantity')])->save();
                    } elseif ($item->variant_key) {
                        $product->adjustLegacyVariantStock($item->variant_key, -1 * (int) $item->quantity);
                        $stockAfter = $product->stock_quantity;
                    } else {
                        abort_if((int) $product->stock_quantity < (int) $item->quantity, 422, $product->title.' ist nicht ausreichend auf Lager.');
                        $product->decrement('stock_quantity', (int) $item->quantity);
                        $product->refresh();
                        $stockAfter = $product->stock_quantity;
                    }

                    CommerceStockMovement::create([
                        'marketplace_product_id' => $product->id,
                        'commerce_warehouse_id' => $item->commerce_warehouse_id,
                        'commerce_order_id' => $order->id,
                        'type' => 'sale',
                        'quantity_delta' => -1 * (int) $item->quantity,
                        'stock_after' => $stockAfter,
                        'note' => 'Bestellung #'.$order->id.' bezahlt',
                    ]);
                }
            });

            $this->learningOrders->grantAccessForOrder($order);
        }

        if ($order->type === 'ads_campaign' && $order->orderable instanceof AdCampaign) {
            $order->orderable->forceFill([
                'status' => 'pending_review',
                'review_note' => null,
            ])->save();
        }

        $invoiceNumber = $order->invoice_number ?: app(ClubShopOrderNumberService::class)->assign(
            $order,
            'shop_invoice',
            fn () => $this->nextDocumentNumber('commerce_invoice_number_next', 'AIR-RE'),
        );
        $order->update([
            'status' => 'completed',
            'completed_at' => now(),
            'invoice_number' => $invoiceNumber,
            'payout_status' => in_array($order->type, ['marketplace_product', 'marketplace_cart'], true) ? 'pending' : 'not_applicable',
        ]);

        if (in_array($order->type, ['marketplace_product', 'marketplace_cart'], true)) {
            $this->trackAttributedOrderSale($order->refresh());
        }

        $this->notifyOrderCompleted($order->refresh());
        $this->sendConfirmationEmail($order);
    }

    private function trackAttributedOrderSale(CommerceOrder $order): void
    {
        $anonymousAttribution = \Illuminate\Support\Facades\Cache::pull(
            $this->anonymousAdCacheKey('order', (string) $order->id),
        );
        if (is_array($anonymousAttribution) && ! empty($anonymousAttribution['campaign_id'])) {
            $campaign = AdCampaign::query()->find($anonymousAttribution['campaign_id']);
            if ($campaign && $campaign->status === 'active') {
                $creative = ! empty($anonymousAttribution['creative_id'])
                    ? $campaign->creatives()->find($anonymousAttribution['creative_id'])
                    : null;
                $valueCents = $this->anonymousAdValue((int) $order->amount_cents);
                $costCents = $this->costForAdEvent($campaign, 'sale', $valueCents);
                if ($costCents <= 0 || $this->campaignHasBudgetFor($campaign, 'sale', $costCents)) {
                    AdEvent::create([
                        'ad_campaign_id' => $campaign->id,
                        'ad_creative_id' => $creative?->id,
                        'user_id' => null,
                        'event_type' => 'sale',
                        'objective' => $campaign->objective,
                        'placement' => $campaign->placement,
                        'cost_cents' => $costCents,
                        'value_cents' => $valueCents,
                        'currency' => $order->currency ?: 'EUR',
                        'session_hash' => null,
                        'ip_hash' => null,
                        'user_agent_hash' => null,
                        'metadata' => [
                            'aggregate_only' => true,
                            'conversion_type' => 'sale',
                            'attribution' => 'ephemeral_last_click',
                        ],
                        'occurred_at' => now(),
                    ]);
                    if ($costCents > 0) {
                        $campaign->increment('spent_cents', $costCents);
                        $creative?->increment('spent_cents', $costCents);
                        $this->trackAdStat($campaign, null, $costCents);
                    }
                }
            }

            return;
        }

        $lastAttributedLead = AdEvent::query()
            ->when($order->user_id, fn ($query) => $query->where('user_id', $order->user_id))
            ->where('event_type', 'lead')
            ->where('occurred_at', '>=', now()->subDays(14))
            ->where('metadata->conversion_type', 'checkout_started')
            ->where('metadata->order_id', $order->id)
            ->latest('occurred_at')
            ->first();

        if (! $lastAttributedLead) {
            return;
        }

        $campaign = AdCampaign::query()->find($lastAttributedLead->ad_campaign_id);

        if (! $campaign || $campaign->status !== 'active') {
            return;
        }

        $creative = $lastAttributedLead->ad_creative_id
            ? AdCreative::query()->where('ad_campaign_id', $campaign->id)->find($lastAttributedLead->ad_creative_id)
            : null;
        $costCents = $this->costForAdEvent($campaign, 'sale', (int) $order->amount_cents);

        if ($costCents > 0 && ! $this->campaignHasBudgetFor($campaign, 'sale', $costCents)) {
            return;
        }

        if (AdEvent::query()
            ->where('ad_campaign_id', $campaign->id)
            ->where('event_type', 'sale')
            ->where('metadata->order_id', $order->id)
            ->exists()) {
            return;
        }

        AdEvent::create([
            'ad_campaign_id' => $campaign->id,
            'ad_creative_id' => $creative?->id,
            'user_id' => $order->user_id,
            'event_type' => 'sale',
            'objective' => $campaign->objective,
            'placement' => $campaign->placement,
            'cost_cents' => $costCents,
            'value_cents' => (int) $order->amount_cents,
            'currency' => $order->currency ?: 'EUR',
            'session_hash' => $lastAttributedLead->session_hash,
            'ip_hash' => $lastAttributedLead->ip_hash,
            'user_agent_hash' => $lastAttributedLead->user_agent_hash,
            'metadata' => [
                'conversion_type' => 'sale',
                'attribution' => 'last_click',
                'order_id' => $order->id,
                'lead_event_id' => $lastAttributedLead->id,
            ],
            'occurred_at' => now(),
        ]);

        if ($costCents > 0) {
            $campaign->increment('spent_cents', $costCents);
            $creative?->increment('spent_cents', $costCents);
            $this->trackAdStat($campaign, null, $costCents);
        }
    }

    private function sellerOrderResource(CommerceOrder $order, User $seller, ?Club $club = null): array
    {
        $owns = fn ($product) => $product instanceof MarketplaceProduct && ($club
            ? $product->is_club_shop_product && (int) $product->club_id === (int) $club->id
            : (int) $product->user_id === (int) $seller->id);
        $ownsDirectProduct = $owns($order->orderable);
        $items = $order->items
            ->filter(fn (CommerceOrderItem $item) => $club
                ? (int) $item->shop_club_id === (int) $club->id
                : $owns($item->orderable))
            ->values();
        $itemIds = $items->pluck('id');
        $shippingAddress = collect((array) data_get($order->payload, 'shipping_address'))
            ->only(['name', 'company', 'street', 'house_number', 'postal_code', 'city', 'state', 'country'])
            ->all();
        $hasShippableItem = $ownsDirectProduct
            ? (bool) $order->orderable->is_shippable
            : $items->contains(fn (CommerceOrderItem $item) => (bool) $item->is_shippable);

        return [
            'id' => $order->id,
            'reference' => $order->invoice_number ?: 'AIR-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT),
            'type' => $order->type,
            'status' => $order->status,
            'shipping_status' => $order->shipping_status,
            'shipping_carrier' => $order->shipping_carrier,
            'tracking_number' => $order->tracking_number,
            'tracking_url' => $order->tracking_url,
            'currency' => $order->currency ?: 'EUR',
            'seller_gross_cents' => $ownsDirectProduct
                ? (int) $order->amount_cents
                : (int) $items->sum('total_cents'),
            'seller_commission_cents' => $ownsDirectProduct
                ? (int) $order->commission_cents
                : (int) round($items->sum(function (CommerceOrderItem $item) {
                    $product = $item->orderable;

                    return (int) $item->total_cents * ((int) ($product?->commission_percent ?? 0) / 100);
                })),
            'payout_status' => $order->payout_status,
            'buyer' => [
                'name' => $order->user?->name ?: $order->guest_name,
                'email' => $order->user?->email ?: $order->guest_email,
            ],
            'shipping_address' => $hasShippableItem ? $shippingAddress : null,
            'items' => $items->map(fn (CommerceOrderItem $item) => [
                'id' => $item->id,
                'product_id' => $item->orderable_id,
                'club_fulfillment_status' => $item->club_fulfillment_status ?: 'open',
                'title' => $item->title,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'variant_key' => $item->variant_key,
                'warehouse_id' => $item->commerce_warehouse_id,
                'shipping_status' => $item->shipping_status,
                'shipping_carrier' => $item->shipping_carrier,
                'tracking_number' => $item->tracking_number,
                'tracking_url' => $item->tracking_url,
                'total_cents' => $item->total_cents,
                'currency' => $item->currency,
                'is_shippable' => (bool) $item->is_shippable,
            ])->all(),
            'product' => $ownsDirectProduct ? [
                'id' => $order->orderable->id,
                'title' => $order->orderable->title,
                'sku' => $order->orderable->sku,
                'is_shippable' => (bool) $order->orderable->is_shippable,
            ] : null,
            'issue' => $club && ! $ownsDirectProduct ? null : [
                'status' => $order->issue_status ?: 'none',
                'note' => $order->issue_note,
                'response' => $order->issue_response,
            ],
            'return_requests' => $order->returnRequests
                ->filter(fn (CommerceReturnRequest $returnRequest) => $ownsDirectProduct
                    || (! $club && $returnRequest->commerce_order_item_id === null)
                    || $itemIds->contains($returnRequest->commerce_order_item_id))
                ->map(fn (CommerceReturnRequest $returnRequest) => [
                    'id' => $returnRequest->id,
                    'commerce_order_item_id' => $returnRequest->commerce_order_item_id,
                    'reason' => $returnRequest->reason,
                    'quantity' => $returnRequest->quantity,
                    'status' => $returnRequest->status,
                    'created_at' => $returnRequest->created_at?->toJSON(),
                ])
                ->values()
                ->all(),
            'created_at' => $order->created_at?->toJSON(),
            'completed_at' => $order->completed_at?->toJSON(),
        ];
    }

    private function purchaseHistoryFor(User $user): array
    {
        $commerceOrders = CommerceOrder::query()
            ->with(['orderable', 'items.orderable'])
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (CommerceOrder $order) => $this->commerceOrderPurchaseItem($order));

        $subscriptionInvoices = SubscriptionInvoice::query()
            ->with('plan:id,name')
            ->where('user_id', $user->id)
            ->latest('issued_at')
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (SubscriptionInvoice $invoice) => [
                'key' => 'subscription-invoice-'.$invoice->id,
                'category' => 'Konto-Abo',
                'title' => $invoice->title ?: ($invoice->plan?->name ?: 'Konto-Abo Rechnung'),
                'description' => $invoice->number ? 'Rechnung '.$invoice->number : 'Abo-Rechnung',
                'status' => $invoice->status,
                'status_label' => $this->purchaseStatusLabel($invoice->status),
                'amount_cents' => $invoice->amount_cents,
                'currency' => $invoice->currency ?: 'EUR',
                'ordered_at' => optional($invoice->issued_at ?: $invoice->created_at)->toIso8601String(),
                'invoice_url' => route('auth.subscription-invoices.download', $invoice),
                'detail_url' => route('auth.settings'),
            ]);

        $openCheckouts = PaymentCheckout::query()
            ->with(['plan:id,name', 'invoice'])
            ->where('user_id', $user->id)
            ->whereDoesntHave('invoice')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (PaymentCheckout $checkout) => [
                'key' => 'payment-checkout-'.$checkout->id,
                'category' => 'Konto-Abo',
                'title' => $checkout->plan?->name ?: 'Konto-Abo Zahlung',
                'description' => $checkout->payment_reference ? 'Referenz '.$checkout->payment_reference : 'Offene Zahlung',
                'status' => $checkout->status,
                'status_label' => $this->purchaseStatusLabel($checkout->status),
                'amount_cents' => $checkout->amount_cents,
                'currency' => $checkout->currency ?: 'EUR',
                'ordered_at' => optional($checkout->created_at)->toIso8601String(),
                'invoice_url' => null,
                'detail_url' => route('guest.pricing'),
            ]);

        $outfitSubscriptions = OutfitSubscription::query()
            ->with('plan:id,name')
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (OutfitSubscription $subscription) => [
                'key' => 'outfit-subscription-'.$subscription->id,
                'category' => 'Outfit-Abo',
                'title' => $subscription->plan?->name ?: 'Outfit-Abo',
                'description' => $subscription->payment_reference ? 'Referenz '.$subscription->payment_reference : 'Monatliches Outfit-Abo',
                'status' => $subscription->payment_status ?: $subscription->status,
                'status_label' => $this->purchaseStatusLabel($subscription->payment_status ?: $subscription->status),
                'amount_cents' => $subscription->monthly_price_cents,
                'currency' => $subscription->currency ?: 'EUR',
                'ordered_at' => optional($subscription->created_at)->toIso8601String(),
                'invoice_url' => null,
                'detail_url' => route('auth.outfit-subscriptions.index'),
            ]);

        return $commerceOrders
            ->concat($subscriptionInvoices)
            ->concat($openCheckouts)
            ->concat($outfitSubscriptions)
            ->sortByDesc(fn (array $item) => $item['ordered_at'] ?? '')
            ->values()
            ->take(100)
            ->all();
    }

    private function commerceOrderPurchaseItem(CommerceOrder $order): array
    {
        $category = match ($order->type) {
            'ads_campaign' => 'Ads',
            'addon' => 'Konto-Abo',
            'marketplace_cart', 'marketplace_product' => $this->marketplaceOrderCategory($order),
            default => 'Bestellung',
        };

        return [
            'key' => 'commerce-order-'.$order->id,
            'shipments' => $order->items->where('is_shippable', true)->map(fn ($item) => $item->only(['id', 'title', 'shipping_status', 'shipping_carrier', 'tracking_number', 'tracking_url']))->values(),
            'category' => $category,
            'title' => $order->orderable?->name
                ?: $order->orderable?->title
                ?: $order->items->pluck('title')->filter()->take(2)->join(', ')
                ?: $order->type,
            'description' => $order->invoice_number ? 'Rechnung '.$order->invoice_number : 'Bestellung #'.$order->id,
            'status' => $order->status,
            'status_label' => $this->purchaseStatusLabel($order->status),
            'amount_cents' => $order->amount_cents,
            'currency' => $order->currency ?: 'EUR',
            'ordered_at' => optional($order->created_at)->toIso8601String(),
            'invoice_url' => $order->invoice_number ? route('auth.commerce.orders.invoice', $order) : null,
            'detail_url' => route('auth.commerce.index', ['tab' => 'invoices', 'order' => $order->id]),
            'order_id' => $order->id,
            'learning_course' => $this->learningCourseLinkForOrder($order),
        ];
    }

    private function marketplaceOrderCategory(CommerceOrder $order): string
    {
        $products = collect([$order->orderable])
            ->concat($order->items->pluck('orderable'))
            ->filter(fn ($item) => $item instanceof MarketplaceProduct);

        if ($products->contains(fn (MarketplaceProduct $product) => $this->isLearningProduct($product))) {
            return 'Kurse / E-Learning';
        }

        return 'Marketplace';
    }

    private function isLearningProduct(MarketplaceProduct $product): bool
    {
        return $product->category === 'course'
            || in_array($product->offer_type, ['online_course', 'training_plan'], true);
    }

    public function productLogistics(Request $request, MarketplaceProduct $product)
    {
        $this->authorizeProductLogistics($request, $product);
        $product->load('inventories.warehouse');
        $data = [
            'product' => $product,
            'shipments' => CommerceOrderItem::query()->where('orderable_type', MarketplaceProduct::class)->where('orderable_id', $product->id)->where('is_shippable', true)->whereHas('order', fn ($q) => $q->where('status', 'completed'))->with('order')->latest()->limit(100)->get()->map(fn ($item) => [
                ...$item->only(['id', 'commerce_order_id', 'title', 'quantity', 'variant_key', 'commerce_warehouse_id', 'shipping_status', 'shipping_carrier', 'tracking_number', 'tracking_url']),
                'shipping_address' => data_get($item->order->payload, 'shipping_address'),
                'recipient' => $item->order->user?->name ?: $item->order->guest_name,
            ]),
            'warehouses' => CommerceWarehouse::query()->where('user_id', $product->user_id)->where('club_id', $product->club_id)->orderBy('name')->get(),
        ];
        return $request->expectsJson() ? response()->json(['data' => $data]) : Inertia::render('Auth/Dashboard/Commerce/Logistics', $data);
    }

    public function shipProductItem(Request $request, MarketplaceProduct $product, CommerceOrderItem $item)
    {
        $this->authorizeProductLogistics($request, $product);
        abort_unless($item->orderable_type === MarketplaceProduct::class && (int) $item->orderable_id === (int) $product->id, 403);
        $data = $request->validate([
            'shipping_status' => ['required', Rule::in(['prepared', 'shipped', 'delivered'])],
            'shipping_carrier' => ['required', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url:http,https', 'max:2048'],
            'shipping_label_url' => ['nullable', 'url:http,https', 'max:2048'],
        ]);
        DB::transaction(function () use ($item, $data) {
            $order = CommerceOrder::query()->lockForUpdate()->findOrFail($item->commerce_order_id);
            abort_unless($order->status === 'completed' && $item->is_shippable, 422, 'Nur bezahlte physische Artikel können versendet werden.');
            $item->refresh();
            $rank = ['open' => 0, 'prepared' => 1, 'shipped' => 2, 'delivered' => 3];
            abort_if(($rank[$data['shipping_status']] ?? 0) < ($rank[$item->shipping_status] ?? 0), 422, 'Versandstatus darf nicht zurückgesetzt werden.');
            $item->update(app(\App\Services\Shipping\ShippingProvider::class)->shipment($order, $data));
            $states = $order->items()->where('is_shippable', true)->pluck('shipping_status');
            $status = $states->every(fn ($state) => $state === 'delivered') ? 'delivered'
                : ($states->every(fn ($state) => in_array($state, ['shipped', 'delivered'], true)) ? 'shipped' : 'prepared');
            $order->update(['shipping_status' => $status]);
        });
        return $request->expectsJson() ? response()->json(['data' => $item->fresh()]) : back()->with('success', 'Manueller Versand gespeichert.');
    }

    public function updateProductLogistics(Request $request, MarketplaceProduct $product)
    {
        $this->authorizeProductLogistics($request, $product);
        abort_if($product->isDigitalDelivery(), 422);
        $data = $request->validate(\App\Services\MarketplaceLogisticsService::rules());
        app(\App\Services\MarketplaceLogisticsService::class)->save($product, $data);
        return $request->expectsJson() ? response()->json(['data' => $product->fresh(['inventories.warehouse'])]) : back()->with('success', 'Bestand und Versand gespeichert.');
    }

    private function authorizeProductLogistics(Request $request, MarketplaceProduct $product): void
    {
        $user = $request->user();
        if ($user->can('marketplace.manage') || $user->can('subscriptions.manage') || $user->can('system.manage') || $user->hasAnyRole(\App\Support\Roles::FULL_ACCESS)) return;
        $this->authorizeOwnProduct($request, $product);
    }

    private function authorizeOwnProduct(Request $request, MarketplaceProduct $product): void
    {
        if ($product->is_club_shop_product || $request->boolean('club_shop')) {
            $club = $this->authorizedShopClub($request);
            abort_unless($product->is_club_shop_product && (int) $product->club_id === (int) $club->id, 403);
            return;
        }
        abort_unless((int) $product->user_id === (int) $request->user()->id, 403);
    }

    private function authorizedShopClub(Request $request): Club
    {
        $club = $this->authorizedCommerceClub($request, $request->input('club_id'), ClubPermissions::COMMERCE_PRODUCTS_EDIT);
        abort_unless($club && app(\App\Services\PlanFeatureService::class)->allows($club, 'club_commerce'), 403);
        return $club;
    }

    private function purchaseStatusLabel(?string $status): string
    {
        return [
            'pending' => 'Offen',
            'awaiting_transfer' => 'Wartet auf Überweisung',
            'pending_payment' => 'Zahlung offen',
            'paid' => 'Bezahlt',
            'completed' => 'Bezahlt',
            'active' => 'Aktiv',
            'paused' => 'Pausiert',
            'cancelled' => 'Storniert',
            'canceled' => 'Storniert',
            'refunded' => 'Erstattet',
            'failed' => 'Fehlgeschlagen',
            'open' => 'Offen',
            'draft' => 'Entwurf',
        ][$status ?: ''] ?? ($status ?: 'Unbekannt');
    }

    public function startPublicCheckout(CommerceOrder $order)
    {
        return $this->startCheckout($order);
    }

    private function startCheckout(CommerceOrder $order)
    {
        abort_if($order->amount_cents <= 0, 422, __('commerce.validation.free_checkout'));

        if ($order->provider === 'bank_transfer') {
            $this->payments->prepareBankTransfer($order);
            $redirectUrl = $this->payments->orderRoute($order, 'bank-transfer');
            $this->notifyBankTransferBuyer($order->fresh(['items.orderable', 'orderable', 'user']), $redirectUrl);

            if (request()->expectsJson()) {
                return $this->orderJsonResponse(
                    $order->fresh(['club', 'items.orderable', 'returnRequests']),
                    201,
                    $redirectUrl,
                );
            }

            return redirect()->to($redirectUrl);
        }

        $url = $this->payments->createProviderCheckout($order);

        if (request()->expectsJson()) {
            return $this->orderJsonResponse(
                $order->fresh(['club', 'items.orderable', 'returnRequests']),
                201,
                $url,
            );
        }

        if (request()->header('X-Inertia')) {
            return Inertia::location($url);
        }

        return redirect()->away($url);
    }

    private function orderJsonResponse(CommerceOrder $order, int $status = 200, ?string $redirectUrl = null)
    {
        $resource = new CommerceOrderResource($order);

        if ($redirectUrl) {
            $resource->additional(['redirect_url' => $redirectUrl]);
        }

        return $resource->response()->setStatusCode($status);
    }

    private function sendConfirmationEmail(CommerceOrder $order): void
    {
        if ($order->confirmation_email_sent_at || ! $this->payments->buyerEmail($order)) {
            return;
        }

        if ($order->user?->email) {
            $order->user->notify(new CommerceOrderCompleted($order));
        } else {
            Notification::route('mail', $order->guest_email)
                ->notify(new CommerceOrderCompleted($order));
        }

        $order->forceFill(['confirmation_email_sent_at' => now()])->save();
    }

    private function notifyBankTransferBuyer(CommerceOrder $order, string $actionUrl): void
    {
        if (data_get($order->payload, 'bank_transfer_buyer_notified_at')) {
            return;
        }

        $amount = ($order->currency ?: 'EUR').' '.number_format($order->amount_cents / 100, 2, '.', ',');
        $dueDate = $order->due_at?->format('d.m.Y') ?: '-';

        if ($order->user_id) {
            AppNotification::sendLocalized(
                $order->user ?? $order->user_id,
                'commerce.order.awaiting_transfer',
                'commerce.notifications.awaiting_transfer_title',
                'commerce.notifications.awaiting_transfer_body',
                [
                    'id' => $order->id,
                    'amount' => $amount,
                    'reference' => $order->payment_reference ?: '-',
                    'due_date' => $dueDate,
                ],
                [
                    'url' => route('auth.commerce.index', ['tab' => 'invoices', 'order' => $order->id]),
                    'mobile_url' => 'airmius://marketplace/orders/'.$order->id,
                    'deep_link' => 'airmius://marketplace/orders/'.$order->id,
                    'order_id' => $order->id,
                    'status' => 'awaiting_transfer',
                    'payment_reference' => $order->payment_reference,
                    'due_at' => $order->due_at?->toIso8601String(),
                ],
                [
                    'bypass_preferences' => true,
                    'priority' => 'high',
                    'dedupe_key' => 'commerce-order-awaiting-transfer:'.$order->id,
                ],
            );
        }

        if ($this->payments->buyerEmail($order)) {
            try {
                $notification = new CommerceOrderAwaitingTransfer($order, $actionUrl);

                if ($order->user?->email) {
                    $order->user->notify($notification);
                } else {
                    Notification::route('mail', $order->guest_email)->notify($notification);
                }
            } catch (\Throwable $exception) {
                Log::warning('Bank transfer order email could not be sent.', [
                    'order_id' => $order->id,
                    'exception' => $exception::class,
                ]);

                return;
            }
        }

        $order->forceFill([
            'payload' => [
                ...($order->payload ?: []),
                'bank_transfer_buyer_notified_at' => now()->toIso8601String(),
            ],
        ])->save();
    }

    private function notifyOrderCompleted(CommerceOrder $order): void
    {
        if (! $order->user_id) {
            return;
        }

        $order->loadMissing(['orderable', 'user:id,language']);
        $title = $order->orderable?->name ?? $order->orderable?->title;

        AppNotification::sendLocalized(
            $order->user ?? $order->user_id,
            'commerce.order.paid',
            'commerce.notifications.paid_title',
            'commerce.notifications.paid_body',
            [
                'order' => $title ?: AppNotification::translatedReplacement(
                    'commerce.notifications.fallback_order',
                    'deine Bestellung',
                ),
            ],
            [
                'url' => route('auth.commerce.index'),
                'order_id' => $order->id,
            ],
        );
    }

    private function authorizeGuestOrder(CommerceOrder $order, string $token): void
    {
        abort_unless($order->access_token && hash_equals($order->access_token, $token), 403);
    }

    private function cancelPendingProviderOrder(CommerceOrder $order, ?int $userId = null, mixed $attempt = null): void
    {
        DB::transaction(function () use ($order, $userId, $attempt) {
            $lockedOrder = CommerceOrder::query()
                ->with('orderable')
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($userId !== null && $attempt !== data_get($lockedOrder->payload, 'payment_attempt')) {
                abort(422, __('commerce.validation.payment_method_unavailable'));
            }

            if ($lockedOrder->status === 'cancelled') {
                return;
            }

            abort_unless($lockedOrder->status === 'pending', 422, __('commerce.validation.provider_cancel_invalid_status'));

            $lockedOrder->update([
                'status' => 'cancelled',
                'checkout_url' => null,
                'payload' => [
                    ...($lockedOrder->payload ?: []),
                    'checkout_cancelled_at' => now()->toISOString(),
                    'checkout_cancelled_by' => $userId,
                ],
            ]);

            if ($lockedOrder->type === 'ads_campaign' && $lockedOrder->orderable instanceof AdCampaign) {
                $lockedOrder->orderable->forceFill([
                    'status' => 'draft',
                    'review_note' => __('commerce.validation.payment_checkout_cancelled_note'),
                ])->save();
            }
        });

        $order->refresh();
    }

    private function orderResource(CommerceOrder $order): array
    {
        $pricing = $order->payload['pricing'] ?? null;
        $support = $this->orderSupport->summary($order);

        return [
            'id' => $order->id,
            'type' => $order->type,
            'status' => $order->status,
            'title' => $order->orderable?->name ?? $order->orderable?->title ?? 'Airmius Bestellung',
            'amount_cents' => $order->amount_cents,
            'currency' => $order->currency,
            'amount' => number_format($order->amount_cents / 100, 2, ',', '.').' '.$order->currency,
            'pricing' => $pricing,
            'items' => $order->items->map(fn (CommerceOrderItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'variant_key' => $item->variant_key,
                'warehouse_id' => $item->commerce_warehouse_id,
                'shipping_status' => $item->shipping_status,
                'shipping_carrier' => $item->shipping_carrier,
                'tracking_number' => $item->tracking_number,
                'tracking_url' => $item->tracking_url,
                'is_shippable' => $item->is_shippable,
                'total_cents' => $item->total_cents,
                'returnable' => $item->is_shippable && $this->orderSupport->itemStillReturnable($item),
                'return_deadline' => $this->orderSupport->itemReturnDeadline($item)?->toDateString(),
            ])->values(),
            'return_requests' => $order->returnRequests->map(fn (CommerceReturnRequest $return) => [
                'id' => $return->id,
                'commerce_order_item_id' => $return->commerce_order_item_id,
                'quantity' => $return->quantity,
                'resolution_note' => $return->resolution_note,
                'status' => $return->status,
                'reason' => $return->reason,
            ])->values(),
            'return_url' => $support['can_request_return'] && $order->access_token
                ? route('commerce-checkout.guest.returns.store', [$order, $order->access_token])
                : null,
            'support_summary' => $support,
            'payment_reference' => $order->payment_reference,
            'due_at' => $order->due_at?->toDateString(),
            'invoice_number' => $order->invoice_number,
            'credit_note_number' => $order->credit_note_number,
            'issue_status' => $order->issue_status,
            'issue_note' => $order->issue_note,
            'issue_response' => $order->issue_response,
            'issue_responded_at' => $order->issue_responded_at,
            'shipping_status' => $order->shipping_status,
            'shipping_carrier' => $order->shipping_carrier,
            'tracking_number' => $order->tracking_number,
            'tracking_url' => $order->tracking_url,
            'learning_course' => $this->learningCourseLinkForOrder($order),
        ];
    }

    private function learningCourseLinkForOrder(CommerceOrder $order): ?array
    {
        if ($order->status !== 'completed') {
            return null;
        }

        $products = collect([$order->orderable])
            ->concat($order->items->pluck('orderable'))
            ->filter(fn ($item) => $item instanceof MarketplaceProduct && $item->learning_course_id);
        $courseId = $products->pluck('learning_course_id')->filter()->first();

        if (! $courseId) {
            return null;
        }

        $course = LearningCourse::query()
            ->whereKey($courseId)
            ->where('status', 'published')
            ->where('is_public', true)
            ->first(['id', 'title', 'slug']);

        if (! $course) {
            return null;
        }

        return [
            'id' => $course->id,
            'title' => $course->title,
            'url' => route('guest.learning.courses.show', $course),
        ];
    }

    private function restoreMarketplaceStock(CommerceOrder $order, string $note): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if ($item->orderable_type !== MarketplaceProduct::class || ! $item->orderable_id) {
                continue;
            }

            $product = MarketplaceProduct::query()->lockForUpdate()->find($item->orderable_id);

            if (! $product || ! (bool) $product->manages_stock) {
                continue;
            }

            $stockAfter = null;

            if ($item->commerce_warehouse_id) {
                $inventory = MarketplaceProductInventory::query()
                    ->where('marketplace_product_id', $product->id)
                    ->where('commerce_warehouse_id', $item->commerce_warehouse_id)
                            ->where('variant_key', $item->variant_key ?? '')
                    ->lockForUpdate()
                    ->first();

                if (! $inventory) {
                    continue;
                }

                $inventory->increment('stock_quantity', (int) $item->quantity);
                $inventory->refresh();
                $stockAfter = $inventory->availableQuantity();
            } elseif ($item->variant_key) {
                $product->adjustLegacyVariantStock($item->variant_key, (int) $item->quantity);
                $stockAfter = $product->stock_quantity;
            } else {
                $product->increment('stock_quantity', (int) $item->quantity);
                $product->refresh();
                $stockAfter = $product->stock_quantity;
            }

            CommerceStockMovement::create([
                'marketplace_product_id' => $product->id,
                'commerce_warehouse_id' => $item->commerce_warehouse_id,
                'commerce_order_id' => $order->id,
                'type' => 'cancellation',
                'quantity_delta' => (int) $item->quantity,
                'stock_after' => $stockAfter,
                'note' => $note,
            ]);
        }
    }

    private function createOrderItem(CommerceOrder $order, MarketplaceProduct $product, array $quote, int $quantity = 1): void
    {
        $unitGrossCents = (int) round(((int) ($quote['item_gross_cents'] ?? $product->price_cents)) / max(1, $quantity));

        $order->items()->create([
            'shop_club_id' => $product->is_club_shop_product ? $product->club_id : null,
            'club_commission_cents' => $product->is_club_shop_product ? $this->pricing->commissionCents($product, (int) $quote['item_gross_cents']) : null,
            'orderable_type' => $product::class,
            'orderable_id' => $product->id,
            'commerce_warehouse_id' => data_get($quote, 'fulfillment_inventory.commerce_warehouse_id'),
            'marketplace_product_inventory_id' => data_get($quote, 'fulfillment_inventory.id'),
            'variant_key' => $quote['variant_key'] ?? '',
            'title' => $product->title,
            'sku' => $product->sku,
            'quantity' => $quantity,
            'unit_gross_cents' => $unitGrossCents,
            'shipping_cents' => (int) ($quote['shipping_gross_cents'] ?? 0),
            'net_cents' => (int) ($quote['net_cents'] ?? 0),
            'tax_cents' => (int) ($quote['tax_cents'] ?? 0),
            'total_cents' => (int) ($quote['gross_cents'] ?? $order->amount_cents),
            'currency' => $quote['currency'] ?? $order->currency,
            'tax_rate_percent' => $quote['tax_rate'] ?? null,
            'tax_class' => $product->tax_class ?: 'standard',
            'is_shippable' => (bool) $product->is_shippable,
        ]);
    }

    private function providerProfileForRequest(Request $request): MarketplaceProviderProfile
    {
        $club = $this->authorizedCommerceClub($request, $request->input('club_id'), ClubPermissions::COMMERCE_PRODUCTS_EDIT);
        if ($club) {
            abort_unless(app(\App\Services\PlanFeatureService::class)->allows($club, 'club_commerce'), 403);

            return MarketplaceProviderProfile::firstOrCreate(['club_id' => $club->id], [
                'display_name' => $club->name,
                'provider_type' => 'club',
                'status' => 'draft',
            ]);
        }

        $user = $request->user();
        $profile = MarketplaceProviderProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'display_name' => $user->name,
                'support_email' => $user->email,
                'legal_country' => strtoupper((string) ($user->country ?: 'DE')),
                'legal_state' => $user->state,
                'legal_postal_code' => $user->postal_code,
                'legal_city' => $user->city,
                'legal_street' => $user->street,
                'legal_house_number' => $user->house_number,
                'provider_type' => 'private',
                'status' => 'draft',
            ],
        );
        // A legacy mixed assignment occupies the unique user_id. Never mutate it as a personal profile.
        abort_if($profile->club_id !== null, 403, __('commerce.validation.provider_account_conflict'));

        return $profile;
    }

    private function marketplaceProviderProfileResource(?MarketplaceProviderProfile $profile, ?User $user = null): array
    {
        return [
            'id' => $profile?->id,
            'display_name' => $profile?->display_name ?: $user?->name,
            'legal_name' => $profile?->legal_name,
            'provider_type' => $profile?->provider_type ?: 'private',
            'support_email' => $profile?->support_email ?: $user?->email,
            'phone' => $profile?->phone,
            'website' => $profile?->website,
            'logo_url' => $profile?->logo_url,
            'public_description' => $profile?->public_description,
            'legal_country' => $profile?->legal_country ?: ($user?->country ?: 'DE'),
            'legal_state' => $profile?->legal_state ?: $user?->state,
            'legal_postal_code' => $profile?->legal_postal_code ?: $user?->postal_code,
            'legal_city' => $profile?->legal_city ?: $user?->city,
            'legal_street' => $profile?->legal_street ?: $user?->street,
            'legal_house_number' => $profile?->legal_house_number ?: $user?->house_number,
            'show_public_address' => (bool) $profile?->show_public_address,
            'show_support_email' => $profile ? (bool) $profile->show_support_email : true,
            'show_phone' => (bool) $profile?->show_phone,
            'status' => $profile?->status ?: 'draft',
        ];
    }

    private function providerLocationsForUser(User $user): array
    {
        $profile = MarketplaceProviderProfile::query()
            ->where('user_id', $user->id)
            ->whereNull('club_id')
            ->first();

        if (! $profile) {
            return [];
        }

        return $profile->locations()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (MarketplaceProviderLocation $location) => $this->marketplaceProviderLocationResource($location))
            ->all();
    }

    private function marketplaceProviderLocationResource(MarketplaceProviderLocation $location): array
    {
        return [
            'id' => $location->id,
            'name' => $location->name,
            'type' => $location->type,
            'country' => $location->country ?: 'DE',
            'state' => $location->state,
            'postal_code' => $location->postal_code,
            'city' => $location->city,
            'street' => $location->street,
            'house_number' => $location->house_number,
            'opening_hours' => $location->opening_hours,
            'note' => $location->note,
            'phone' => $location->phone,
            'email' => $location->email,
            'image_url' => $location->image_url,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'pickup_enabled' => (bool) $location->pickup_enabled,
            'returns_enabled' => (bool) $location->returns_enabled,
            'is_public' => (bool) $location->is_public,
            'address' => $location->addressSummary(),
        ];
    }

    private function providerProfileRules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'provider_type' => ['required', Rule::in(['private', 'business', 'club'])],
            'support_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url', 'max:500'],
            'logo_url' => ['nullable', 'url', 'max:1000'],
            'public_description' => ['nullable', 'string', 'max:2000'],
            'legal_country' => ['required', 'string', 'size:2'],
            'legal_state' => ['nullable', 'string', 'max:120'],
            'legal_postal_code' => ['nullable', 'string', 'max:30'],
            'legal_city' => ['nullable', 'string', 'max:120'],
            'legal_street' => ['nullable', 'string', 'max:180'],
            'legal_house_number' => ['nullable', 'string', 'max:40'],
            'show_public_address' => ['boolean'],
            'show_support_email' => ['boolean'],
            'show_phone' => ['boolean'],
        ];
    }

    private function providerLocationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['boutique', 'branch', 'pickup', 'warehouse', 'partner'])],
            'country' => ['required', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:120'],
            'street' => ['nullable', 'string', 'max:180'],
            'house_number' => ['nullable', 'string', 'max:40'],
            'opening_hours' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'pickup_enabled' => ['boolean'],
            'returns_enabled' => ['boolean'],
            'is_public' => ['boolean'],
        ];
    }

    private function authorizeProviderLocation(Request $request, MarketplaceProviderLocation $location): void
    {
        $location->loadMissing('providerProfile:id,user_id,club_id');
        if ($request->filled('club_id') || $location->providerProfile?->club_id) {
            $club = $this->authorizedCommerceClub($request, $request->input('club_id'), ClubPermissions::COMMERCE_PRODUCTS_EDIT);
            abort_unless($club && (int) $location->providerProfile?->club_id === (int) $club->id
                && app(\App\Services\PlanFeatureService::class)->allows($club, 'club_commerce'), 403);
            return;
        }
        abort_unless((int) $location->providerProfile?->user_id === (int) $request->user()->id, 403);
    }

    private function saveShippingAddressIfRequested(Request $request, array $data, array $address): void
    {
        $user = $request->user();

        if (! $user || ! (bool) ($data['save_shipping_address'] ?? false)) {
            return;
        }

        $hasAddressDetails = filled($address['street'] ?? null)
            || filled($address['postal_code'] ?? null)
            || filled($address['city'] ?? null);

        if (! $hasAddressDetails) {
            return;
        }

        CommerceShippingAddress::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'country' => $address['country'],
                'postal_code' => $address['postal_code'],
                'city' => $address['city'],
                'street' => $address['street'],
                'house_number' => $address['house_number'],
            ],
            [
                'label' => trim((string) ($data['shipping_address_label'] ?? '')) ?: 'Lieferadresse',
                'state' => $address['state'],
            ],
        );
    }

    private function marketplaceVisuals(): array
    {
        $defaults = [
            'side_banner' => '/images/marketplace/airmius-marketplace-side-banner.png',
            'hero_banner' => '',
            'sale_banner' => '',
        ];

        $visuals = collect($defaults)
            ->mapWithKeys(fn (string $default, string $key) => [
                $key => UploadStorage::url(Setting::valueFor('marketplace_visual_'.$key, $default)),
            ])
            ->all();

        $visuals['dimensions'] = [
            'side_banner' => [
                'width' => (int) Setting::valueFor('marketplace_visual_side_banner_width', 192),
                'height' => (int) Setting::valueFor('marketplace_visual_side_banner_height', 1080),
            ],
        ];

        return $visuals;
    }

    private function nextDocumentNumber(string $settingKey, string $prefix): string
    {
        return DB::transaction(function () use ($settingKey, $prefix) {
            $next = (int) Setting::valueFor($settingKey, 1);
            Setting::setValue($settingKey, (string) ($next + 1));

            return $prefix.'-'.now()->format('Y').'-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        });
    }
}
