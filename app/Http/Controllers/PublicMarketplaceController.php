<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\CommerceCart;
use App\Models\CommerceOrder;
use App\Models\CommerceShippingAddress;
use App\Models\LearningCoupon;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use App\Models\MarketplaceProductWishlist;
use App\Models\MarketplaceProviderLocation;
use App\Models\MarketplaceProviderProfile;
use App\Models\Setting;
use App\Models\User;
use App\Services\CommerceCatalogService;
use App\Services\MarketplacePricingService;
use App\Support\CommerceOrderNotifier;
use App\Support\EuVatId;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Support\MarketplaceTaxonomy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PublicMarketplaceController extends Controller
{
    public function __construct(
        private MarketplacePricingService $pricing,
        private CommerceCatalogService $commerceCatalog,
    ) {}

    /**
     * Return the same published marketplace catalogue for native guest clients.
     * Only public card fields are exposed; checkout and account actions remain
     * on the protected/web flows.
     */
    public function indexJson(Request $request): JsonResponse
    {
        $filters = $request->validate([
            ...MarketplaceTaxonomy::filterRules($request),
            'search' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'in:product,course,camp,service'],
            'segment' => ['nullable', 'in:shoes,apparel,equipment,recovery,analysis,nutrition,plans,camps,team'],
            'country' => ['nullable', 'string', 'size:2'],
            'sort' => ['nullable', 'in:recommended,newest,price_asc,price_desc'],
            'availability' => ['nullable', 'in:available,digital,shippable'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $country = strtoupper((string) ($filters['country'] ?? 'DE'));
        $products = $this->applyMarketplaceSort(
            $this->marketplaceProductQuery($filters, $country),
            $filters['sort'] ?? 'recommended',
        )
            ->paginate($filters['per_page'] ?? 24, ['*'], 'page', $filters['page'] ?? 1);

        $data = collect($products->items())
            ->map(fn (MarketplaceProduct $product) => $this->productCard($product, $request, $country))
            ->map(fn (array $card) => [
                'id' => $card['id'],
                'title' => $card['title'],
                'description' => $card['description'],
                'category' => $card['category'],
                'offer_type' => $card['offer_type'],
                'image_url' => $card['image_url'],
                'price_cents' => $card['price_cents'],
                'currency' => $card['currency'],
                'provider_name' => $card['provider_name'],
                'delivery_label' => $card['delivery_label'],
                'segment' => $card['segment'],
                'badge' => $card['badge'],
            ])
            ->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'taxonomy' => MarketplaceTaxonomy::facets($this->marketplaceProductQuery([], $country)),
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            ...MarketplaceTaxonomy::filterRules($request),
            'search' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'in:product,course,camp,service,outfit_subscription'],
            'segment' => ['nullable', 'in:shoes,apparel,equipment,recovery,analysis,nutrition,plans,camps,team'],
            'country' => ['nullable', 'string', 'size:2'],
            'sort' => ['nullable', 'in:recommended,newest,price_asc,price_desc'],
            'availability' => ['nullable', 'in:available,digital,shippable'],
        ]);
        $country = strtoupper((string) ($filters['country'] ?? $request->user()?->country ?: 'DE'));
        $productCardCache = [];
        $productCard = function (MarketplaceProduct $product) use (&$productCardCache, $request, $country): array {
            return $productCardCache[$product->id] ??= $this->productCard($product, $request, $country);
        };

        $products = fn () => $this
            ->applyMarketplaceSort($this->marketplaceProductQuery($filters, $country), $filters['sort'] ?? 'recommended')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (MarketplaceProduct $product) => $productCard($product));
        // flashDeals already contains the same recommended window and is the
        // hero fallback in Vue. Avoid a duplicate catalogue query here.
        $featuredProducts = fn () => [];
        $flashDeals = fn () => $this->marketplaceProductQuery([], $country)
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (MarketplaceProduct $product) => $productCard($product));
        $essentialDeals = fn () => $this->marketplaceProductQuery(['category' => 'product'], $country)
            ->latest('id')
            ->skip(8)
            ->limit(8)
            ->get()
            ->map(fn (MarketplaceProduct $product) => $productCard($product));
        $serviceDeals = fn () => $this->marketplaceProductQuery(['category' => 'service'], $country)
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (MarketplaceProduct $product) => $productCard($product));
        $commerceCatalog = function () use ($filters, $country): array {
            $catalogFilters = [
                'country' => $country,
                'q' => $filters['search'] ?? null,
                'limit' => 6,
            ];
            $category = $filters['category'] ?? null;

            if ($category === 'outfit_subscription') {
                $catalogFilters['kind'] = 'outfit_subscription';
            } elseif ($category === 'course') {
                $catalogFilters['kind'] = 'course';
            } elseif (in_array($category, ['product', 'camp', 'service'], true)) {
                $catalogFilters['kind'] = 'product';
                $catalogFilters['marketplace_category'] = $category;
            } elseif (($filters['segment'] ?? null) === 'apparel') {
                $catalogFilters['kind'] = ['product', 'outfit_subscription'];
            } elseif (($filters['segment'] ?? null) === 'plans') {
                $catalogFilters['kind'] = ['product', 'course'];
            }

            return $this->commerceCatalog->discover($catalogFilters);
        };

        return Inertia::render('Guest/Marketplace', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'authUser' => fn () => $this->authUser($request),
            'cart' => fn () => $this->cartBadge($request),
            'filters' => $filters,
            'taxonomy' => fn () => MarketplaceTaxonomy::facets($this->marketplaceProductQuery([], $country)),
            'products' => $products,
            'wishlistProductIds' => fn () => $this->wishlistProductIds($request),
            'featuredProducts' => $featuredProducts,
            'flashDeals' => $flashDeals,
            'essentialDeals' => $essentialDeals,
            'serviceDeals' => $serviceDeals,
            'commerceCatalog' => $commerceCatalog,
            'sportCategories' => fn () => $this->sportCategories(),
            'officialStores' => fn () => $this->officialStores(),
            'providerLocations' => fn () => $this->publicMarketplaceLocations(),
            'categories' => [
                ['value' => '', 'label' => __('commerce.marketplace.categories.all')],
                ['value' => 'product', 'label' => __('commerce.marketplace.categories.products')],
                ['value' => 'outfit_subscription', 'label' => __('commerce.marketplace.categories.outfit_subscriptions')],
                ['value' => 'course', 'label' => __('commerce.marketplace.categories.courses')],
                ['value' => 'camp', 'label' => __('commerce.marketplace.categories.camps')],
                ['value' => 'service', 'label' => __('commerce.marketplace.categories.services')],
            ],
            'segments' => fn () => $this->segments(),
            'sortOptions' => fn () => $this->sortOptions(),
            'availabilityOptions' => fn () => $this->availabilityOptions(),
            'trustBenefits' => fn () => $this->trustBenefits(),
            'pricingCountries' => fn () => $this->pricingCountries(),
            'marketplaceVisuals' => fn () => $this->marketplaceVisuals(),
        ]);
    }

    public function wishlist(Request $request)
    {
        $country = strtoupper($request->user()->country ?: 'DE');

        return Inertia::render('Guest/MarketplaceWishlist', [
            'authUser' => fn () => $this->authUser($request),
            'cart' => fn () => $this->cartBadge($request),
            'marketplaceVisuals' => fn () => $this->marketplaceVisuals(),
            'products' => fn () => MarketplaceProduct::query()
                ->with(['user:id,name,city,country', 'club:id,name,logo,city,country,verification_status', 'inventories'])
                ->where('status', 'published')
                ->where('moderation_status', 'approved')
                ->whereHas('wishlists', fn ($query) => $query->where('user_id', $request->user()->id))
                ->latest()
                ->get()
                ->map(fn (MarketplaceProduct $product) => [
                    ...$this->productCard($product, $request, $country),
                    'show_url' => $this->hasSellableStock($product, $country)
                        ? route('guest.marketplace.products.show', $product)
                        : null,
                ]),
        ]);
    }

    public function storeWishlist(Request $request, MarketplaceProduct $product)
    {
        abort_unless($product->status === 'published' && $product->moderation_status === 'approved', 404);

        $product->wishlists()->firstOrCreate(['user_id' => $request->user()->id]);

        return back();
    }

    public function destroyWishlist(Request $request, MarketplaceProduct $product)
    {
        $product->wishlists()->where('user_id', $request->user()->id)->delete();

        return back();
    }

    private function wishlistProductIds(Request $request): array
    {
        if (! $request->user()) {
            return [];
        }

        return MarketplaceProductWishlist::query()
            ->where('user_id', $request->user()->id)
            ->pluck('marketplace_product_id')
            ->all();
    }

    public function learning(Request $request)
    {
        $country = strtoupper((string) $request->input('country', $request->user()?->country ?: 'DE'));
        $learningProducts = $this->marketplaceProductQuery([], $country)
            ->whereIn('offer_type', ['online_course', 'training_plan'])
            ->latest('id')
            ->limit(24)
            ->get()
            ->map(fn (MarketplaceProduct $product) => $this->productCard($product, $request, $country))
            ->values();

        return Inertia::render('Guest/E-Learning', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'authUser' => $this->authUser($request),
            'cart' => $this->cartBadge($request),
            'learningProducts' => $learningProducts,
        ]);
    }

    public function provider(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, ['club', 'user'], true), 404);

        $provider = $type === 'club'
            ? Club::query()->select('id', 'name', 'logo', 'cover_image', 'city', 'country', 'verification_status', 'sport_type')->findOrFail($id)
            : User::query()->select('id', 'name', 'city', 'country', 'bio')->findOrFail($id);

        $country = strtoupper((string) $request->input('country', $request->user()?->country ?: 'DE'));
        $query = $this->marketplaceProductQuery([], $country);

        $type === 'club'
            ? $query->where('club_id', $provider->id)
            : $query->where('user_id', $provider->id)->whereNull('club_id');

        $products = $query
            ->latest('id')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (MarketplaceProduct $product) => $this->productCard($product, $request, $country));

        $providerProfile = $this->providerProfileFromModel($provider, $type);

        return Inertia::render('Guest/MarketplaceProviderShow', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'authUser' => $this->authUser($request),
            'cart' => $this->cartBadge($request),
            'provider' => [
                ...$providerProfile,
                'description' => $providerProfile['description'] ?: ($type === 'club'
                    ? trim((string) ($provider->sport_type ? 'Sport: '.$provider->sport_type : 'Marketplace-Anbieter auf Airmius.'))
                    : trim((string) ($provider->bio ?: 'Marketplace-Anbieter auf Airmius.'))),
                'cover_url' => $type === 'club' && $provider->cover_image ? UploadStorage::url($provider->cover_image) : null,
            ],
            'products' => $products,
            'marketplaceVisuals' => $this->marketplaceVisuals(),
        ]);
    }

    private function marketplaceProductQuery(array $filters = [], ?string $country = null)
    {
        $country = strtoupper((string) ($country ?: ($filters['country'] ?? 'DE')));

        return MarketplaceTaxonomy::applyFilters(MarketplaceProduct::query(), $filters)
            ->with([
                'user:id,name,city,country',
                'club:id,name,logo,city,country,verification_status',
                'inventories' => fn ($query) => $query->where('is_active', true),
            ])
            ->where('status', 'published')
            ->where('moderation_status', 'approved')
            ->where(fn ($query) => $query
                ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                ->orWhere('product_type', 'digital')
                ->orWhere(fn ($query) => $query
                    ->where('manages_stock', true)
                    ->where(fn ($stockQuery) => $stockQuery
                        ->whereHas('inventories', fn ($inventoryQuery) => $inventoryQuery->availableForCountry($country))
                        ->orWhere(fn ($legacyQuery) => $legacyQuery
                            ->whereDoesntHave('inventories')
                            ->whereNotNull('stock_quantity')
                            ->where('stock_quantity', '>', 0))))
                ->orWhere(fn ($query) => $query
                    ->where('manages_stock', false)
                    ->whereIn('category', ['camp', 'service'])))
            ->where(fn ($query) => $query
                ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                ->orWhere('product_type', 'digital')
                ->orWhereNull('available_countries')
                ->orWhereJsonLength('available_countries', 0)
                ->orWhereJsonContains('available_countries', $country))
            ->when(($filters['category'] ?? null) && $filters['category'] !== 'outfit_subscription', fn ($query, $category) => $query->where('category', $category))
            ->when(($filters['category'] ?? null) === 'outfit_subscription', fn ($query) => $query->whereRaw('1 = 0'))
            ->when($filters['segment'] ?? null, fn ($query, $segment) => $this->applySegmentFilter($query, $segment))
            ->when($filters['availability'] ?? null, fn ($query, $availability) => $this->applyAvailabilityFilter($query, $availability))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query
                        ->where('title', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%');
                });
            });
    }

    public function show(Request $request, MarketplaceProduct $product)
    {
        abort_unless($product->status === 'published' && $product->moderation_status === 'approved', 404);

        $product->load([
            'user:id,name,city,country',
            'club:id,name,logo,city,country,verification_status',
            'inventories' => fn ($query) => $query->where('is_active', true),
        ]);
        $initialAddress = $this->shippingAddressFromData([
            'shipping_country' => $request->input('shipping_country', $request->user()?->country ?: 'DE'),
            'shipping_state' => $request->user()?->state,
            'shipping_postal_code' => $request->user()?->postal_code,
            'shipping_city' => $request->user()?->city,
            'shipping_street' => $request->user()?->street,
            'shipping_house_number' => $request->user()?->house_number,
        ]);
        abort_unless($this->hasSellableStock($product, $initialAddress['country']), 404);

        $initialInventory = $this->fulfillmentInventoryFor($product, $initialAddress['country'], 1);
        $quote = $this->pricing->quoteForRequest($product, $request, $initialAddress['country'], [
            ...$initialAddress,
            'origin_country' => $initialInventory?->warehouse?->country_code,
        ]);
        $relatedProducts = $this->relatedProducts($product, $request, $initialAddress['country']);
        app(CommerceCheckoutController::class)->rememberMarketplaceInterest($request, $product, 'view');

        return Inertia::render('Guest/MarketplaceProductShow', [
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'authUser' => $this->authUser($request),
            'cart' => $this->cartBadge($request),
            'wishlistProductIds' => fn () => $this->wishlistProductIds($request),
            'product' => [
                'id' => $product->id,
                'title' => $product->title,
                'description' => $product->description,
                'features' => $product->features ?: [],
                'product_attributes' => $product->product_attributes ?: [],
                'attribute_options' => $product->attribute_options ?: [],
                'variants' => $product->variantsForCountry($initialAddress['country']),
                'product_type' => $product->product_type,
                'offer_type' => $product->offer_type ?: 'physical_product',
                'learning_course_id' => $product->learning_course_id,
                'course_outline' => $product->course_outline ?: [],
                'learning_goals' => $product->learning_goals ?: [],
                'coaching_enabled' => (bool) $product->coaching_enabled,
                'coach_feedback_instructions' => $product->coach_feedback_instructions,
                'image_url' => $product->image_url,
                'gallery_images' => $product->gallery_images ?: array_values(array_filter([$product->image_url])),
                'category' => $product->category,
                'sku' => $product->sku,
                'is_shippable' => (bool) $product->is_shippable,
                'manages_stock' => (bool) $product->manages_stock,
                'stock_quantity' => $this->clientStockQuantity($product, $initialAddress['country']),
                'return_policy_type' => $product->return_policy_type,
                'return_window_days' => $product->return_window_days,
                'price_cents' => $product->price_cents,
                'currency' => $product->currency,
                'price' => $quote,
                'provider_name' => $product->club?->name ?: $product->user?->name,
                'provider_type' => $this->providerType($product),
                'provider_profile' => $this->providerProfile($product),
                'delivery_label' => $this->deliveryLabel($product),
                'return_label' => $this->returnLabel($product),
                'trust_badges' => $this->trustBadges($product),
            ],
            'pricingCountries' => $this->pricingCountries(),
            'checkoutAddress' => $initialAddress,
            'profileAddress' => $this->profileAddressFor($request->user()),
            'shippingAddresses' => $this->shippingAddressesFor($request->user()),
            'paymentProviders' => $this->paymentProviders(),
            'marketplaceVisuals' => $this->marketplaceVisuals(),
            'relatedProducts' => $relatedProducts,
        ]);
    }

    public function checkout(Request $request, MarketplaceProduct $product)
    {
        abort_unless($product->status === 'published' && $product->moderation_status === 'approved', 404);

        if ($product->learning_course_id && ! $request->user()) {
            throw ValidationException::withMessages([
                'login_checkout' => 'Bitte melde dich an, damit der Kurs nach der Zahlung deinem Konto zugeordnet werden kann.',
            ]);
        }

        $enabledProviders = array_column($this->paymentProviders(), 'value');

        if ($enabledProviders === []) {
            throw ValidationException::withMessages([
                'provider' => 'Aktuell ist noch keine Zahlungsart für den Marketplace konfiguriert.',
            ]);
        }

        $data = $request->validate([
            'guest_name' => ['required_without:login_checkout', 'nullable', 'string', 'max:255'],
            'guest_email' => ['required_without:login_checkout', 'nullable', 'email', 'max:255'],
            'provider' => ['required', Rule::in($enabledProviders)],
            'accepted_terms' => ['accepted'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'shipping_country' => ['required', 'string', 'size:2'],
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
        $product = $product->forVariant($request->input('variant_key'));
        $quantity = (int) ($data['quantity'] ?? 1);
        $shippingAddress = $this->shippingAddressFromData($data);

        if (! $this->hasSellableStock($product, $shippingAddress['country'], $quantity)) {
            throw ValidationException::withMessages([
                'quantity' => 'So viele Artikel sind aktuell nicht auf Lager.',
            ]);
        }
        $fulfillmentInventory = $this->fulfillmentInventoryFor($product, $shippingAddress['country'], $quantity);

        $this->saveShippingAddressIfRequested($request, $data, $shippingAddress);
        $customer = $this->customerFromData($data);
        $quote = $this->pricing->quoteForRequest($product, $request, $shippingAddress['country'], [
            ...$shippingAddress,
            'origin_country' => $fulfillmentInventory?->warehouse?->country_code,
        ]);
        $quote = $this->quoteWithQuantity($quote, $quantity);
        $quote = $this->applyLearningCoupon($product, $quote, $data['coupon_code'] ?? null);
        $quote['variant_key'] = $product->getAttribute('selected_variant_key') ?? '';
        $quote['fulfillment_inventory'] = $fulfillmentInventory ? [
            'id' => $fulfillmentInventory->id,
            'commerce_warehouse_id' => $fulfillmentInventory->commerce_warehouse_id,
            'country_code' => $fulfillmentInventory->country_code,
        ] : null;
        $orderAmounts = $this->orderAmountsFromQuote($quote, $customer);

        $buyer = $request->user()
            ? ['user_id' => $request->user()->id]
            : [
                'guest_name' => $data['guest_name'],
                'guest_email' => strtolower($data['guest_email']),
                'access_token' => Str::random(64),
            ];
        $order = DB::transaction(function () use ($buyer, $product, $data, $orderAmounts, $quote, $customer, $shippingAddress, $quantity) {
            $order = CommerceOrder::create([
                ...$buyer,
                'club_id' => $product->club_id,
                'orderable_type' => $product::class,
                'orderable_id' => $product->id,
                'type' => 'marketplace_product',
                'provider' => $data['provider'],
                ...$orderAmounts,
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
        app(CommerceCheckoutController::class)->rememberMarketplaceInterest($request, $product, 'checkout_started');
        app(CommerceCheckoutController::class)->trackAttributedAdConversion($request, 'checkout_started', (int) ($quote['gross_cents'] ?? $order->amount_cents), [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_category' => $product->category,
            'quantity' => $quantity,
        ]);

        return app(CommerceCheckoutController::class)->startPublicCheckout($order);
    }

    private function productCard(MarketplaceProduct $product, Request $request, ?string $country = null): array
    {
        $quote = $this->pricing->quote($product, $country);

        return [
            'id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'features' => $product->features ?: [],
            'product_attributes' => $product->product_attributes ?: [],
                'attribute_options' => $product->attribute_options ?: [],
                'variants' => $product->variants,
                'product_type' => $product->product_type,
            'offer_type' => $product->offer_type ?: 'physical_product',
            'learning_course_id' => $product->learning_course_id,
            'course_outline' => $product->course_outline ?: [],
            'learning_goals' => $product->learning_goals ?: [],
            'coaching_enabled' => (bool) $product->coaching_enabled,
            'coach_feedback_instructions' => $product->coach_feedback_instructions,
            'image_url' => $product->image_url,
            'gallery_images' => $product->gallery_images ?: array_values(array_filter([$product->image_url])),
            'category' => $product->category,
            'sku' => $product->sku,
            'manages_stock' => (bool) $product->manages_stock,
            'stock_quantity' => $this->clientStockQuantity($product, $country),
            'price_cents' => $quote['gross_cents'],
            'old_price_cents' => null,
            'currency' => $quote['currency'],
            'price' => $quote,
            'provider_name' => $product->club?->name ?: $product->user?->name,
            'provider_type' => $this->providerType($product),
            'provider_profile' => $this->providerProfile($product),
            'delivery_label' => $this->deliveryLabel($product),
            'return_label' => $this->returnLabel($product),
            'trust_badges' => $this->trustBadges($product),
            'show_url' => route('guest.marketplace.products.show', $product),
            'segment' => $this->productSegment($product),
            'badge' => match ($product->offer_type === 'physical_product' ? $product->category : ($product->offer_type ?: $product->category)) {
                'training_plan' => 'Coach-Plan',
                'online_course' => 'Online-Kurs',
                'course' => 'Top Kurs',
                'camp' => 'Camp',
                'service' => 'Service',
                default => $product->id % 2 === 0 ? 'Deal' : 'Neu',
            },
            'visual_icon' => match ($product->offer_type === 'physical_product' ? $product->category : ($product->offer_type ?: $product->category)) {
                'training_plan' => 'las la-clipboard-list',
                'online_course' => 'las la-video',
                'course' => 'las la-chalkboard-teacher',
                'camp' => 'las la-campground',
                'service' => 'las la-hands-helping',
                default => 'las la-dumbbell',
            },
        ];
    }

    private function relatedProducts(MarketplaceProduct $product, Request $request, string $country): array
    {
        $sameCategory = $this->marketplaceProductQuery(['category' => $product->category], $country)
            ->whereKeyNot($product->id)
            ->latest('id')
            ->limit(5)
            ->get();

        $products = $sameCategory;

        if ($products->count() < 5) {
            $fallback = $this->marketplaceProductQuery([], $country)
                ->whereKeyNot($product->id)
                ->whereNotIn('id', $products->pluck('id'))
                ->latest('id')
                ->limit(5 - $products->count())
                ->get();

            $products = $products->concat($fallback);
        }

        return $products
            ->take(5)
            ->map(fn (MarketplaceProduct $relatedProduct) => $this->productCard($relatedProduct, $request, $country))
            ->values()
            ->all();
    }

    private function applyMarketplaceSort($query, string $sort)
    {
        return match ($sort) {
            'price_asc' => $query->orderBy('price_cents')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('price_cents')->orderByDesc('id'),
            'newest' => $query->latest('id'),
            default => $query
                ->orderByRaw("CASE WHEN image_url IS NULL OR image_url = '' THEN 1 ELSE 0 END")
                ->orderByRaw("CASE WHEN description IS NULL OR description = '' THEN 1 ELSE 0 END")
                ->latest('id'),
        };
    }

    private function applyAvailabilityFilter($query, string $availability)
    {
        return match ($availability) {
            'digital' => $query->where(function ($query) {
                $query
                    ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                    ->orWhere('product_type', 'digital')
                    ->orWhereIn('category', ['course', 'service']);
            }),
            'shippable' => $query->where('is_shippable', true),
            default => $query->where(function ($query) {
                $query
                    ->whereIn('offer_type', ['online_course', 'training_plan', 'service'])
                    ->orWhere('product_type', 'digital')
                    ->orWhere('manages_stock', false)
                    ->orWhere('stock_quantity', '>', 0);
            }),
        };
    }

    private function authUser(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }

    private function cartBadge(Request $request): array
    {
        if (! $request->user()) {
            return [
                'items_count' => 0,
            ];
        }

        $cart = CommerceCart::query()
            ->with('items:id,commerce_cart_id,quantity')
            ->where('user_id', $request->user()->id)
            ->first();

        return [
            'items_count' => (int) ($cart?->items->count() ?? 0),
        ];
    }

    private function segments(): array
    {
        return [
            ['value' => '', 'label' => __('commerce.marketplace.segments.all'), 'icon' => 'las la-border-all'],
            ['value' => 'shoes', 'label' => __('commerce.marketplace.segments.shoes'), 'icon' => 'las la-shoe-prints'],
            ['value' => 'apparel', 'label' => __('commerce.marketplace.segments.apparel'), 'icon' => 'las la-tshirt'],
            ['value' => 'equipment', 'label' => __('commerce.marketplace.segments.equipment'), 'icon' => 'las la-dumbbell'],
            ['value' => 'recovery', 'label' => __('commerce.marketplace.segments.recovery'), 'icon' => 'las la-heartbeat'],
            ['value' => 'analysis', 'label' => __('commerce.marketplace.segments.analysis'), 'icon' => 'las la-chart-line'],
            ['value' => 'nutrition', 'label' => __('commerce.marketplace.segments.nutrition'), 'icon' => 'las la-apple-alt'],
            ['value' => 'plans', 'label' => __('commerce.marketplace.segments.plans'), 'icon' => 'las la-chalkboard-teacher'],
            ['value' => 'camps', 'label' => __('commerce.marketplace.segments.camps'), 'icon' => 'las la-campground'],
            ['value' => 'team', 'label' => __('commerce.marketplace.segments.team'), 'icon' => 'las la-users'],
        ];
    }

    private function applySegmentFilter($query, string $segment)
    {
        $keywords = $this->segmentKeywords($segment);
        $categories = $this->segmentCategories($segment);

        if ($keywords === [] && $categories === []) {
            return $query;
        }

        return $query->where(function ($query) use ($keywords, $categories) {
            if ($categories !== []) {
                $query->whereIn('category', $categories);
            }

            foreach ($keywords as $keyword) {
                $query
                    ->orWhere('title', 'like', '%'.$keyword.'%')
                    ->orWhere('description', 'like', '%'.$keyword.'%');
            }
        });
    }

    private function productSegment(MarketplaceProduct $product): string
    {
        $categorySegment = match ($product->category) {
            'course' => 'plans',
            'camp' => 'camps',
            'service' => 'analysis',
            default => null,
        };

        if ($categorySegment) {
            return $categorySegment;
        }

        $text = Str::lower($product->title.' '.$product->description);

        foreach (array_keys($this->segmentKeywordMap()) as $segment) {
            foreach ($this->segmentKeywords($segment) as $keyword) {
                if (Str::contains($text, Str::lower($keyword))) {
                    return $segment;
                }
            }
        }

        return 'equipment';
    }

    private function hasSellableStock(MarketplaceProduct $product, ?string $country = null, int $quantity = 1): bool
    {
        if (! $product->shopAcceptsOrders()) {
            return false;
        }

        if (in_array($product->offer_type, ['online_course', 'training_plan', 'service'], true) || $product->product_type === 'digital') {
            return true;
        }

        if (! $product->isAvailableForCountry($country)) {
            return false;
        }

        if (! (bool) $product->manages_stock) {
            return true;
        }

        return $product->sellableStockForCountry($country) >= max(1, $quantity);
    }

    private function fulfillmentInventoryFor(MarketplaceProduct $product, ?string $country, int $quantity): ?MarketplaceProductInventory
    {
        if (! (bool) $product->manages_stock || $product->isDigitalDelivery()) {
            return null;
        }

        return $product->inventories()
            ->with('warehouse:id,name,country_code,city,postal_code')
            ->availableForCountry(strtoupper((string) ($country ?: 'DE')))
            ->when($product->getAttribute('selected_variant_key') !== null, fn ($q) => $q->where('variant_key', $product->getAttribute('selected_variant_key')))
            ->orderBy('lead_time_days')
            ->orderBy('id')
            ->get()
            ->first(fn (MarketplaceProductInventory $inventory) => $inventory->availableQuantity() >= max(1, $quantity));
    }

    private function clientStockQuantity(MarketplaceProduct $product, ?string $country = null): ?int
    {
        if (! (bool) $product->manages_stock) {
            return null;
        }

        return $product->sellableStockForCountry($country);
    }

    private function segmentKeywords(string $segment): array
    {
        return $this->segmentKeywordMap()[$segment] ?? [];
    }

    private function segmentCategories(string $segment): array
    {
        return [
            'plans' => ['course'],
            'camps' => ['camp'],
            'analysis' => ['service'],
            'equipment' => ['product'],
        ][$segment] ?? [];
    }

    private function segmentKeywordMap(): array
    {
        return [
            'shoes' => ['schuh', 'schuhe'],
            'apparel' => ['shirt', 'trikot', 'bekleidung', 'outfit', 'kleidung'],
            'recovery' => ['recovery', 'regeneration', 'mobility', 'faszien', 'erholung'],
            'analysis' => ['analyse', 'check-up', 'sensorik', 'technik', 'feedback'],
            'nutrition' => ['ernährung', 'wettkampfplanung'],
            'plans' => ['trainingsplan', 'kurs', 'playbook', 'fortbildung'],
            'camps' => ['camp', 'clinic', 'workshop'],
            'team' => ['team', 'verein', 'club'],
            'equipment' => ['set', 'kit', 'paket', 'bundle', 'ausstattung', 'material'],
        ];
    }

    private function sportCategories(): array
    {
        return [
            ['label' => __('commerce.marketplace.sports.running'), 'icon' => 'las la-running', 'query' => 'lauf'],
            ['label' => __('commerce.marketplace.sports.football'), 'icon' => 'las la-futbol', 'query' => 'fussball'],
            ['label' => __('commerce.marketplace.sports.fitness'), 'icon' => 'las la-dumbbell', 'query' => 'fitness'],
            ['label' => __('commerce.marketplace.sports.team_sport'), 'icon' => 'las la-users', 'query' => 'team'],
            ['label' => __('commerce.marketplace.sports.recovery'), 'icon' => 'las la-heartbeat', 'segment' => 'recovery'],
            ['label' => __('commerce.marketplace.sports.camps'), 'icon' => 'las la-campground', 'category' => 'camp', 'segment' => 'camps'],
            ['label' => __('commerce.marketplace.sports.courses'), 'icon' => 'las la-video', 'category' => 'course', 'segment' => 'plans'],
            ['label' => __('commerce.marketplace.sports.services'), 'icon' => 'las la-hands-helping', 'category' => 'service', 'segment' => 'analysis'],
        ];
    }

    private function officialStores(): array
    {
        return [
            ['name' => 'Airmius Teamsport', 'discount' => 'Teamwear', 'icon' => 'las la-tshirt'],
            ['name' => 'RunLab', 'discount' => 'Running', 'icon' => 'las la-running'],
            ['name' => 'Club Gear', 'discount' => 'Vereine', 'icon' => 'las la-shield-alt'],
            ['name' => 'Recovery Pro', 'discount' => 'Recovery', 'icon' => 'las la-heartbeat'],
            ['name' => 'Coach Campus', 'discount' => 'Kurse', 'icon' => 'las la-chalkboard-teacher'],
            ['name' => 'FitMarket', 'discount' => 'Fitness', 'icon' => 'las la-dumbbell'],
            ['name' => 'MatchDay', 'discount' => 'Camps', 'icon' => 'las la-futbol'],
            ['name' => 'SwimTech', 'discount' => 'Analyse', 'icon' => 'las la-swimmer'],
        ];
    }

    private function sortOptions(): array
    {
        return [
            ['value' => 'recommended', 'label' => __('commerce.marketplace.sort.recommended')],
            ['value' => 'newest', 'label' => __('commerce.marketplace.sort.newest')],
            ['value' => 'price_asc', 'label' => __('commerce.marketplace.sort.price_asc')],
            ['value' => 'price_desc', 'label' => __('commerce.marketplace.sort.price_desc')],
        ];
    }

    private function availabilityOptions(): array
    {
        return [
            ['value' => '', 'label' => __('commerce.marketplace.availability.all')],
            ['value' => 'available', 'label' => __('commerce.marketplace.availability.available')],
            ['value' => 'shippable', 'label' => __('commerce.marketplace.availability.shippable')],
            ['value' => 'digital', 'label' => __('commerce.marketplace.availability.digital')],
        ];
    }

    public function paymentProviders(): array
    {
        return array_values(array_filter([
            filled(Setting::valueFor('billing_iban')) ? [
                'value' => 'bank_transfer',
                'label' => __('commerce.marketplace.payments.bank_transfer.label'),
                'description' => __('commerce.marketplace.payments.bank_transfer.description'),
                'icon' => 'las la-university',
            ] : null,
            filled(config('services.stripe.secret')) ? [
                'value' => 'stripe',
                'label' => __('commerce.marketplace.payments.stripe.label'),
                'description' => __('commerce.marketplace.payments.stripe.description'),
                'icon' => 'las la-credit-card',
            ] : null,
            filled(config('services.paypal.client_id')) && filled(config('services.paypal.client_secret')) ? [
                'value' => 'paypal',
                'label' => __('commerce.marketplace.payments.paypal.label'),
                'description' => __('commerce.marketplace.payments.paypal.description'),
                'icon' => 'lab la-paypal',
            ] : null,
        ]));
    }

    private function trustBenefits(): array
    {
        return [
            ['label' => __('commerce.marketplace.trust.guest_checkout.label'), 'description' => __('commerce.marketplace.trust.guest_checkout.description'), 'icon' => 'las la-user-check'],
            ['label' => __('commerce.marketplace.trust.transparent_price.label'), 'description' => __('commerce.marketplace.trust.transparent_price.description'), 'icon' => 'las la-receipt'],
            ['label' => __('commerce.marketplace.trust.visible_provider.label'), 'description' => __('commerce.marketplace.trust.visible_provider.description'), 'icon' => 'las la-store'],
            ['label' => __('commerce.marketplace.trust.order_status.label'), 'description' => __('commerce.marketplace.trust.order_status.description'), 'icon' => 'las la-envelope-open-text'],
        ];
    }

    private function providerType(MarketplaceProduct $product): string
    {
        if ($product->club_id) {
            return $product->club?->verification_status === 'verified' ? 'Verifizierter Verein' : 'Verein / Anbieter';
        }

        return 'Airmius Anbieter';
    }

    private function providerProfile(MarketplaceProduct $product): array
    {
        $club = $product->club;
        $user = $product->user;
        $profile = $this->providerProfileModel($club, $user);
        $name = $profile?->publicName() ?: ($club?->name ?: ($user?->name ?: 'Airmius Anbieter'));
        $location = $profile?->publicAddressSummary() ?: trim(implode(', ', array_filter([
            $club?->city ?: $user?->city,
            strtoupper((string) ($club?->country ?: $user?->country ?: '')),
        ])));
        $locations = $profile ? $this->publicProviderLocations($profile) : [];

        return [
            'name' => $name,
            'type' => $profile ? $this->providerTypeLabel($profile, $club) : $this->providerType($product),
            'logo_url' => $profile?->logo_url ?: ($club?->logo ? UploadStorage::url($club->logo) : null),
            'initials' => Str::upper(Str::substr($name, 0, 2)),
            'location' => $location ?: 'Online',
            'verified' => $club?->verification_status === 'verified',
            'description' => $profile?->public_description,
            'support_email' => $profile?->show_support_email ? $profile->support_email : null,
            'phone' => $profile?->show_phone ? $profile->phone : null,
            'website' => $profile?->website,
            'locations' => $locations,
            'has_pickup' => collect($locations)->contains(fn (array $location) => (bool) $location['pickup_enabled']),
            'url' => $club
                ? route('guest.marketplace.providers.show', ['type' => 'club', 'id' => $club->id])
                : ($user ? route('guest.marketplace.providers.show', ['type' => 'user', 'id' => $user->id]) : null),
        ];
    }

    private function providerProfileFromModel(Club|User $provider, string $type): array
    {
        $profile = $type === 'club'
            ? MarketplaceProviderProfile::query()->where('club_id', $provider->id)->with('locations')->first()
            : MarketplaceProviderProfile::query()->where('user_id', $provider->id)->with('locations')->first();
        $name = $profile?->publicName() ?: ($provider->name ?: 'Airmius Anbieter');
        $location = $profile?->publicAddressSummary() ?: trim(implode(', ', array_filter([
            $provider->city,
            strtoupper((string) ($provider->country ?: '')),
        ])));
        $verified = $type === 'club' && $provider->verification_status === 'verified';
        $locations = $profile ? $this->publicProviderLocations($profile) : [];

        return [
            'name' => $name,
            'type' => $profile ? $this->providerTypeLabel($profile, $type === 'club' ? $provider : null) : ($verified ? 'Verifizierter Verein' : ($type === 'club' ? 'Verein / Anbieter' : 'Airmius Anbieter')),
            'logo_url' => $profile?->logo_url ?: ($type === 'club' && $provider->logo ? UploadStorage::url($provider->logo) : null),
            'initials' => Str::upper(Str::substr($name, 0, 2)),
            'location' => $location ?: 'Online',
            'verified' => $verified,
            'description' => $profile?->public_description,
            'support_email' => $profile?->show_support_email ? $profile->support_email : null,
            'phone' => $profile?->show_phone ? $profile->phone : null,
            'website' => $profile?->website,
            'locations' => $locations,
            'has_pickup' => collect($locations)->contains(fn (array $location) => (bool) $location['pickup_enabled']),
            'url' => route('guest.marketplace.providers.show', ['type' => $type, 'id' => $provider->id]),
        ];
    }

    private function providerProfileModel(?Club $club, ?User $user): ?MarketplaceProviderProfile
    {
        return MarketplaceProviderProfile::query()
            ->with('locations')
            ->when($club, fn ($query) => $query->where('club_id', $club->id))
            ->when(! $club && $user, fn ($query) => $query->where('user_id', $user->id))
            ->first();
    }

    private function publicProviderLocations(MarketplaceProviderProfile $profile): array
    {
        return $profile->locations()
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(6)
            ->get()
            ->map(fn (MarketplaceProviderLocation $location) => [
                'id' => $location->id,
                'name' => $location->name,
                'type' => $location->type,
                'address' => $location->addressSummary(),
                'city' => $location->city,
                'country' => $location->country,
                'opening_hours' => $location->opening_hours,
                'note' => $location->note,
                'phone' => $location->phone,
                'email' => $location->email,
                'image_url' => $location->image_url,
                'pickup_enabled' => (bool) $location->pickup_enabled,
                'returns_enabled' => (bool) $location->returns_enabled,
            ])
            ->all();
    }

    private function publicMarketplaceLocations(): array
    {
        return MarketplaceProviderLocation::query()
            ->with([
                'providerProfile:id,user_id,club_id,display_name,provider_type,logo_url,status,show_support_email,support_email,show_phone,phone',
                'providerProfile.user:id,name',
                'providerProfile.club:id,name,logo,verification_status',
            ])
            ->where('is_public', true)
            ->orderByDesc('pickup_enabled')
            ->orderBy('country')
            ->orderBy('city')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(function (MarketplaceProviderLocation $location) {
                $profile = $location->providerProfile;
                $club = $profile?->club;
                $user = $profile?->user;
                $providerName = $profile?->publicName() ?: ($club?->name ?: ($user?->name ?: 'Airmius Anbieter'));

                return [
                    'id' => $location->id,
                    'name' => $location->name,
                    'type' => $location->type,
                    'address' => $location->addressSummary(),
                    'city' => $location->city,
                    'country' => $location->country,
                    'opening_hours' => $location->opening_hours,
                    'note' => $location->note,
                    'phone' => $location->phone ?: ($profile?->show_phone ? $profile->phone : null),
                    'email' => $location->email ?: ($profile?->show_support_email ? $profile->support_email : null),
                    'image_url' => $location->image_url,
                    'pickup_enabled' => (bool) $location->pickup_enabled,
                    'returns_enabled' => (bool) $location->returns_enabled,
                    'provider' => [
                        'name' => $providerName,
                        'type' => $profile ? $this->providerTypeLabel($profile, $club) : 'Airmius Anbieter',
                        'logo_url' => $profile?->logo_url ?: ($club?->logo ? UploadStorage::url($club->logo) : null),
                        'initials' => Str::upper(Str::substr($providerName, 0, 2)),
                        'verified' => $club?->verification_status === 'verified',
                        'url' => $club
                            ? route('guest.marketplace.providers.show', ['type' => 'club', 'id' => $club->id])
                            : ($user ? route('guest.marketplace.providers.show', ['type' => 'user', 'id' => $user->id]) : null),
                    ],
                ];
            })
            ->all();
    }

    private function providerTypeLabel(MarketplaceProviderProfile $profile, ?Club $club = null): string
    {
        if ($club?->verification_status === 'verified') {
            return 'Verifizierter Verein';
        }

        return match ($profile->provider_type) {
            'business' => 'Shop / Anbieter',
            'club' => 'Verein / Anbieter',
            default => 'Airmius Anbieter',
        };
    }

    private function deliveryLabel(MarketplaceProduct $product): string
    {
        if (in_array($product->offer_type, ['online_course', 'training_plan'], true) || $product->product_type === 'digital') {
            return 'Digital nach Kauf';
        }

        if ($product->category === 'camp') {
            return 'Termin / Teilnahme';
        }

        if ($product->category === 'service' || $product->offer_type === 'service') {
            return 'Termin nach Absprache';
        }

        return $product->is_shippable ? 'Versand nach Bestellung' : 'Ohne Versand';
    }

    private function returnLabel(MarketplaceProduct $product): string
    {
        $days = (int) ($product->return_window_days ?? 14);

        if ($days <= 0 || in_array($product->return_policy_type, ['digital', 'service'], true)) {
            return 'Regeln je Angebot';
        }

        return $days.' Tage Rückgabe';
    }

    private function trustBadges(MarketplaceProduct $product): array
    {
        return array_values(array_filter([
            $this->deliveryLabel($product),
            $this->returnLabel($product),
            $product->manages_stock ? 'Lagerbestand geprüft' : 'Anfrage / Termin',
        ]));
    }

    private function pricingCountries(): array
    {
        return collect($this->pricing->taxProfiles())
            ->map(fn (array $profile, string $country) => [
                'country' => $country,
                'currency' => $profile['currency'],
                'tax_rate' => $profile['tax_rate'],
                'label' => $country.' - '.$profile['currency'].' - '.$profile['tax_label'].' '.$profile['tax_rate'].'%',
            ])
            ->values()
            ->all();
    }

    private function profileAddressFor(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        return $this->addressResource([
            'id' => 'profile',
            'label' => 'Meine Adresse',
            'country' => $user->country ?: 'DE',
            'state' => $user->state,
            'postal_code' => $user->postal_code,
            'city' => $user->city,
            'street' => $user->street,
            'house_number' => $user->house_number,
            'is_default' => false,
        ]);
    }

    private function shippingAddressesFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return CommerceShippingAddress::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->latest('id')
            ->get()
            ->map(fn (CommerceShippingAddress $address) => $this->addressResource($address->toArray()))
            ->all();
    }

    private function addressResource(array $address): array
    {
        $lineOne = trim(implode(' ', array_filter([
            $address['street'] ?? '',
            $address['house_number'] ?? '',
        ])));
        $lineTwo = trim(implode(' ', array_filter([
            $address['postal_code'] ?? '',
            $address['city'] ?? '',
        ])));

        return [
            'id' => $address['id'] ?? null,
            'label' => $address['label'] ?: ($lineOne ?: 'Lieferadresse'),
            'country' => strtoupper((string) ($address['country'] ?? 'DE')),
            'state' => trim((string) ($address['state'] ?? '')),
            'postal_code' => trim((string) ($address['postal_code'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')),
            'street' => trim((string) ($address['street'] ?? '')),
            'house_number' => trim((string) ($address['house_number'] ?? '')),
            'is_default' => (bool) ($address['is_default'] ?? false),
            'summary' => trim(implode(', ', array_filter([$lineOne, $lineTwo, strtoupper((string) ($address['country'] ?? 'DE'))]))),
        ];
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

    private function shippingAddressFromData(array $data): array
    {
        return [
            'country' => strtoupper((string) ($data['shipping_country'] ?? 'DE')),
            'state' => trim((string) ($data['shipping_state'] ?? '')),
            'postal_code' => trim((string) ($data['shipping_postal_code'] ?? '')),
            'city' => trim((string) ($data['shipping_city'] ?? '')),
            'street' => trim((string) ($data['shipping_street'] ?? '')),
            'house_number' => trim((string) ($data['shipping_house_number'] ?? '')),
        ];
    }

    private function customerFromData(array $data): array
    {
        return [
            'type' => ($data['customer_type'] ?? 'consumer') === 'business' ? 'business' : 'consumer',
            'company' => trim((string) ($data['customer_company'] ?? '')),
            'vat_id' => EuVatId::normalize((string) ($data['customer_vat_id'] ?? '')),
            'vat_id_is_valid' => EuVatId::looksValid((string) ($data['customer_vat_id'] ?? '')),
        ];
    }

    private function orderAmountsFromQuote(array $quote, array $customer): array
    {
        return [
            'item_gross_cents' => (int) ($quote['item_gross_cents'] ?? $quote['gross_cents']),
            'shipping_cents' => (int) ($quote['shipping_gross_cents'] ?? 0),
            'net_cents' => (int) ($quote['net_cents'] ?? 0),
            'tax_cents' => (int) ($quote['tax_cents'] ?? 0),
            'amount_cents' => (int) ($quote['gross_cents'] ?? 0),
        ];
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

    private function applyLearningCoupon(MarketplaceProduct $product, array $quote, ?string $code): array
    {
        if (! $product->learning_course_id || blank($code)) {
            return $quote;
        }

        $coupon = LearningCoupon::query()
            ->where('learning_course_id', $product->learning_course_id)
            ->where('code', strtoupper(trim($code)))
            ->first();

        if (! $coupon || ! $coupon->isRedeemable()) {
            throw ValidationException::withMessages(['coupon_code' => 'Dieser Gutschein ist ungültig oder abgelaufen.']);
        }

        $oldItemGross = max(0, (int) ($quote['item_gross_cents'] ?? $quote['gross_cents'] ?? 0));
        $discount = $coupon->discountFor($oldItemGross);
        $newItemGross = max(0, $oldItemGross - $discount);
        $ratio = $oldItemGross > 0 ? $newItemGross / $oldItemGross : 1;

        $quote['item_gross_cents'] = $newItemGross;
        $quote['item_net_cents'] = (int) round((int) ($quote['item_net_cents'] ?? $quote['net_cents'] ?? 0) * $ratio);
        $quote['item_tax_cents'] = max(0, $newItemGross - $quote['item_net_cents']);
        $quote['gross_cents'] = $newItemGross + (int) ($quote['shipping_gross_cents'] ?? 0);
        $quote['net_cents'] = $quote['item_net_cents'] + (int) ($quote['shipping_net_cents'] ?? 0);
        $quote['tax_cents'] = $quote['item_tax_cents'] + (int) ($quote['shipping_tax_cents'] ?? 0);
        $quote['learning_coupon'] = [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'discount_cents' => $discount,
        ];

        return $quote;
    }

    private function quoteWithQuantity(array $quote, int $quantity): array
    {
        $quantity = max(1, $quantity);

        $quote['item_gross_cents'] = (int) ($quote['item_gross_cents'] ?? $quote['gross_cents'] ?? 0) * $quantity;
        $quote['item_net_cents'] = (int) ($quote['item_net_cents'] ?? $quote['net_cents'] ?? 0) * $quantity;
        $quote['item_tax_cents'] = (int) ($quote['item_tax_cents'] ?? $quote['tax_cents'] ?? 0) * $quantity;
        $quote['gross_cents'] = $quote['item_gross_cents'] + (int) ($quote['shipping_gross_cents'] ?? 0);
        $quote['net_cents'] = $quote['item_net_cents'] + (int) ($quote['shipping_net_cents'] ?? 0);
        $quote['tax_cents'] = $quote['item_tax_cents'] + (int) ($quote['shipping_tax_cents'] ?? 0);

        return $quote;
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
            'hero_banner' => [
                'width' => (int) Setting::valueFor('marketplace_visual_hero_banner_width', 1600),
                'height' => (int) Setting::valueFor('marketplace_visual_hero_banner_height', 900),
            ],
            'sale_banner' => [
                'width' => (int) Setting::valueFor('marketplace_visual_sale_banner_width', 800),
                'height' => (int) Setting::valueFor('marketplace_visual_sale_banner_height', 1000),
            ],
        ];

        return $visuals;
    }
}
