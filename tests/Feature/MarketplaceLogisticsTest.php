<?php

namespace Tests\Feature;

use App\Http\Controllers\CommerceCheckoutController;
use App\Models\CommerceOrder;
use App\Models\CommerceWarehouse;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use App\Services\MarketplaceLogisticsService;
use App\Services\MarketplacePricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MarketplaceLogisticsTest extends TestCase
{
    use RefreshDatabase;

    private function product(): MarketplaceProduct
    {
        return MarketplaceProduct::create([
            'user_id' => User::factory()->create()->id, 'title' => 'Shirt',
            'category' => 'equipment', 'offer_type' => 'physical_product', 'product_type' => 'variable',
            'is_shippable' => true, 'manages_stock' => true, 'stock_quantity' => 0,
            'price_cents' => 2000, 'currency' => 'EUR', 'status' => 'published', 'moderation_status' => 'approved',
            'variants' => [
                ['sku' => 'S', 'price_cents' => 2000, 'attributes' => [['name' => 'Größe', 'value' => 'S']]],
                ['sku' => 'M', 'price_cents' => 2500, 'attributes' => [['name' => 'Größe', 'value' => 'M']]],
            ],
        ]);
    }

    private function configure(MarketplaceProduct $product): void
    {
        app(MarketplaceLogisticsService::class)->save($product, [
            'inventories' => array_map(fn ($v) => [
                'warehouse_name' => 'Grenzlager', 'warehouse_type' => 'warehouse', 'country_code' => 'DE',
                'delivery_countries' => ['DE', 'FR'], 'variant_key' => $v['key'], 'stock_quantity' => 5,
            ], $product->variants),
            'shipping_rules' => [
                ['name' => 'Europa', 'countries' => ['DE', 'FR', 'AT'], 'amount_cents' => 1200],
                ['name' => 'Frankreich', 'countries' => ['FR'], 'amount_cents' => 690],
            ],
        ]);
    }

    public function test_two_countries_share_one_pool_per_variant_and_exact_country_price_wins(): void
    {
        $product = $this->product();
        $this->configure($product);
        $product->refresh();
        $this->assertSame(1, CommerceWarehouse::count());
        $this->assertSame(2, $product->inventories()->count());
        $small = $product->forVariant($product->variants[0]['key']);
        $this->assertSame(5, $small->sellableStockForCountry('DE'));
        $this->assertSame(5, $small->sellableStockForCountry('FR'));
        $this->assertSame(0, $small->sellableStockForCountry('AT'));
        $pricing = app(MarketplacePricingService::class)->quote($small, 'FR', 'test', ['country' => 'FR']);
        $this->assertSame(690, $pricing['shipping_gross_cents']);
    }

    public function test_reservation_blocks_other_country_and_cancellation_releases_only_that_variant(): void
    {
        $product = $this->product();
        $this->configure($product);
        $key = $product->variants[0]['key'];
        $inventory = $product->inventories()->where('variant_key', $key)->firstOrFail();
        $order = CommerceOrder::create(['user_id' => User::factory()->create()->id, 'type' => 'marketplace_cart', 'provider' => 'bank_transfer', 'status' => 'pending', 'amount_cents' => 10000, 'currency' => 'EUR']);
        \DB::transaction(fn () => $order->items()->create([
            'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id,
            'commerce_warehouse_id' => $inventory->commerce_warehouse_id, 'marketplace_product_inventory_id' => $inventory->id,
            'variant_key' => $key, 'title' => 'Shirt S', 'quantity' => 5, 'unit_gross_cents' => 2000, 'total_cents' => 10000, 'currency' => 'EUR',
        ]));
        $this->assertSame(0, $product->forVariant($key)->sellableStockForCountry('FR'));
        $this->assertSame(5, $product->forVariant($product->variants[1]['key'])->sellableStockForCountry('FR'));
        $order->update(['status' => 'cancelled']);
        $this->assertSame(5, $product->forVariant($key)->sellableStockForCountry('DE'));
        $order->update(['issue_note' => 'repeat']);
        $this->assertSame(0, $inventory->fresh()->reserved_quantity);
    }

    public function test_logistics_api_enforces_ownership_and_persists_branch_delivery_countries(): void
    {
        $product = $this->product();
        $this->configure($product);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/commerce/seller/products/'.$product->id.'/logistics')->assertForbidden();
        Sanctum::actingAs($product->user);
        $this->getJson('/api/v1/commerce/seller/products/'.$product->id.'/logistics')->assertOk()
            ->assertJsonPath('data.warehouses.0.delivery_countries.1', 'FR');
        $other = CommerceWarehouse::create(['user_id' => User::factory()->create()->id, 'name' => 'Fremd', 'country_code' => 'DE']);
        $this->putJson('/api/v1/commerce/seller/products/'.$product->id.'/logistics', [
            'inventories' => [[
                'commerce_warehouse_id' => $other->id, 'warehouse_name' => 'Fremd', 'warehouse_type' => 'branch',
                'country_code' => 'DE', 'delivery_countries' => ['FR'], 'variant_key' => $product->variants[0]['key'], 'stock_quantity' => 9,
            ]], 'shipping_rules' => [],
        ])->assertForbidden();
    }

    public function test_cart_keeps_variants_separate_and_uses_selected_variant_price(): void
    {
        $product = $this->product();
        $this->configure($product);
        Sanctum::actingAs(User::factory()->create(['country' => 'FR']));
        foreach ($product->variants as $variant) {
            $this->postJson('/api/v1/commerce/cart/items/'.$product->id, ['variant_key' => $variant['key'], 'quantity' => 1])->assertCreated();
        }
        $cart = $this->getJson('/api/v1/commerce/cart')->assertOk()->assertJsonPath('data.cart.items_count', 2);
        $medium = collect($cart->json('data.cart.items'))->firstWhere('product.sku', 'M');
        $this->assertSame(2500, $medium['line_total_cents']);
        $this->postJson('/api/v1/commerce/cart/items/'.$product->id)->assertUnprocessable();
    }

    public function test_cart_updates_cannot_borrow_stock_from_another_size(): void
    {
        $product = $this->product();
        $this->configure($product);
        $key = $product->variants[0]['key'];
        $product->inventories()->where('variant_key', $key)->update(['stock_quantity' => 1]);
        Sanctum::actingAs(User::factory()->create(['country' => 'FR']));
        $id = $this->postJson('/api/v1/commerce/cart/items/'.$product->id, ['variant_key' => $key])
            ->assertCreated()->assertJsonPath('data.items.0.product.stock_quantity', 1)->json('data.items.0.id');
        $this->patchJson("/api/v1/commerce/cart/items/{$id}", ['quantity' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->getJson('/api/v1/commerce/cart')->assertOk()->assertJsonPath('data.cart.items.0.quantity', 1);
    }

    public function test_removed_variant_does_not_break_remaining_cart(): void
    {
        $product = $this->product();
        $this->configure($product);
        Sanctum::actingAs(User::factory()->create(['country' => 'FR']));
        foreach ($product->variants as $variant) {
            $this->postJson('/api/v1/commerce/cart/items/'.$product->id, ['variant_key' => $variant['key']])->assertCreated();
        }
        $product->update(['variants' => [$product->variants[1]]]);
        $cart = $this->getJson('/api/v1/commerce/cart')->assertOk()
            ->assertJsonPath('data.cart.items.0.product.sku', 'M')
            ->assertJsonPath('data.cart.items.1.available', false)
            ->assertJsonPath('data.cart.summary.item_gross_cents', 2500);
        $id = $cart->json('data.cart.items.1.id');
        $this->deleteJson("/api/v1/commerce/cart/items/{$id}")->assertOk()
            ->assertJsonPath('data.items_count', 1);
    }

    public function test_simple_product_accepts_null_variant_from_older_mobile_clients(): void
    {
        $product = MarketplaceProduct::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Einfaches Produkt',
            'category' => 'equipment',
            'offer_type' => 'physical_product',
            'product_type' => 'simple',
            'is_shippable' => true,
            'manages_stock' => true,
            'stock_quantity' => 5,
            'price_cents' => 2000,
            'currency' => 'EUR',
            'status' => 'published',
            'moderation_status' => 'approved',
        ]);

        Sanctum::actingAs(User::factory()->create(['country' => 'DE']));

        $this->postJson('/api/v1/commerce/cart/items/'.$product->id, [
            'variant_key' => null,
            'quantity' => 1,
        ])->assertCreated();

        $this->postJson('/api/v1/commerce/cart/items/'.$product->id, [
            'quantity' => 1,
        ])->assertCreated();

        $this->assertDatabaseHas('commerce_cart_items', [
            'marketplace_product_id' => $product->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseCount('commerce_cart_items', 1);
    }

    public function test_manual_shipping_is_scoped_to_seller_and_needs_no_external_provider(): void
    {
        $product = $this->product();
        $order = CommerceOrder::create(['user_id' => User::factory()->create()->id, 'type' => 'marketplace_cart', 'provider' => 'bank_transfer', 'status' => 'completed', 'amount_cents' => 2000, 'currency' => 'EUR']);
        $item = $order->items()->create(['orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id, 'title' => 'Shirt', 'quantity' => 1, 'unit_gross_cents' => 2000, 'total_cents' => 2000, 'currency' => 'EUR', 'is_shippable' => true]);
        $url = '/api/v1/commerce/seller/products/'.$product->id.'/shipments/'.$item->id;
        $data = ['shipping_status' => 'shipped', 'shipping_carrier' => 'DHL', 'tracking_number' => '123456'];
        Sanctum::actingAs(User::factory()->create());
        $this->patchJson($url, $data)->assertForbidden();
        Sanctum::actingAs($product->user);
        $this->patchJson($url, $data)->assertOk()->assertJsonPath('data.tracking_number', '123456');
        $this->assertSame('shipped', $order->fresh()->shipping_status);
        $this->assertStringStartsWith('https://www.dhl.de/', $item->fresh()->tracking_url);
        $this->patchJson($url, [...$data, 'shipping_status' => 'prepared'])->assertUnprocessable();
    }

    public function test_checkout_reserves_shared_inventory_and_shipments_stay_with_each_paid_variant(): void
    {
        Notification::fake();
        Mail::fake();
        Setting::setValue('billing_bank_account_holder', 'QA Test');
        Setting::setValue('billing_bank_name', 'QA Testbank');
        Setting::setValue('billing_iban', 'DE00000000000000000000');
        Setting::setValue('billing_bic', 'TESTDE00');
        $product = $this->product();
        $this->configure($product);
        $buyer = User::factory()->create(['country' => 'DE']);
        Sanctum::actingAs($buyer);
        foreach ($product->variants as $variant) {
            $this->postJson('/api/v1/commerce/cart/items/'.$product->id, [
                'variant_key' => $variant['key'], 'quantity' => $variant['sku'] === 'S' ? 2 : 1,
            ])->assertCreated();
        }
        $this->getJson('/api/v1/commerce/cart?shipping_country=DE')->assertOk()->assertJsonPath('data.cart.summary.shipping_cents', 2400);
        $fr = $this->getJson('/api/v1/commerce/cart?shipping_country=FR')->assertOk()->assertJsonPath('data.cart.summary.shipping_cents', 1380);
        $id = $this->postJson('/api/v1/commerce/cart/checkout', [
            'provider' => 'bank_transfer', 'accepted_terms' => true, 'quote_token' => $fr->json('data.cart.quote_token'),
            'shipping_country' => 'FR', 'shipping_postal_code' => '57000', 'shipping_city' => 'Metz',
            'shipping_street' => 'Rue QA', 'shipping_house_number' => '3',
        ])->assertCreated()->assertJsonPath('data.status', 'awaiting_transfer')->json('data.id');
        $small = $product->forVariant($product->variants[0]['key']);
        foreach (['DE', 'FR'] as $country) {
            $this->assertSame(3, $small->sellableStockForCountry($country));
        }
        $order = CommerceOrder::findOrFail($id);
        $items = $order->items->keyBy('sku');
        $this->assertSame([690, 690], $items->pluck('shipping_cents')->all());
        $details = '/api/v1/commerce/orders/'.$id;
        $sellerUrl = '/api/v1/commerce/seller/products/'.$product->id.'/shipments/';
        $first = ['shipping_status' => 'delivered', 'shipping_carrier' => 'Lokaler Kurier', 'tracking_number' => 'QA111'];
        $this->patchJson($sellerUrl.$items['S']->id, $first)->assertForbidden();
        Sanctum::actingAs($product->user);
        $this->getJson($details)->assertNotFound();
        $this->patchJson($sellerUrl.$items['S']->id, $first)->assertUnprocessable();
        \DB::transaction(fn () => app(CommerceCheckoutController::class)->activate($order));
        Sanctum::actingAs($buyer);
        $this->getJson($details)->assertOk()->assertJsonPath('data.support.can_cancel', true);
        Sanctum::actingAs($product->user);
        $this->patchJson($sellerUrl.$items['S']->id, $first)->assertOk();
        Sanctum::actingAs($buyer);
        $this->getJson($details)->assertOk()->assertJsonPath('data.shipping_status', 'prepared')
            ->assertJsonPath('data.support.can_cancel', false);
        $this->postJson($details.'/cancel')->assertUnprocessable();
        Sanctum::actingAs($product->user);
        $this->patchJson($sellerUrl.$items['M']->id, [
            'shipping_status' => 'shipped', 'shipping_carrier' => 'DHL', 'tracking_number' => 'QA222',
        ])->assertOk();
        Sanctum::actingAs($buyer);
        $lines = collect($this->getJson($details)->assertOk()->assertJsonPath('data.shipping_status', 'shipped')
            ->json('data.items'))->keyBy('sku');
        $this->assertSame('QA111', $lines['S']['tracking_number']);
        $this->assertSame('delivered', $lines['S']['shipping_status']);
        $this->assertNull($lines['S']['tracking_url']);
        $this->assertSame('QA222', $lines['M']['tracking_number']);
        $this->assertSame('shipped', $lines['M']['shipping_status']);
        $this->assertStringContainsString('QA222', $lines['M']['tracking_url']);
    }

    public function test_two_small_warehouses_cannot_fulfil_one_stale_cart_line(): void
    {
        $product = $this->product();
        $this->configure($product);
        Sanctum::actingAs(User::factory()->create(['country' => 'DE']));
        $key = $product->variants[0]['key'];
        $this->postJson('/api/v1/commerce/cart/items/'.$product->id, ['quantity' => 3, 'variant_key' => $key])->assertCreated();
        app(MarketplaceLogisticsService::class)->save($product, [
            'inventories' => array_map(fn ($name) => [
                'warehouse_name' => $name, 'warehouse_type' => 'warehouse', 'country_code' => 'DE',
                'delivery_countries' => ['DE', 'FR'], 'variant_key' => $key, 'stock_quantity' => 2,
            ], ['Grenzlager', 'West']),
            'shipping_rules' => [],
        ]);
        $this->assertSame(2, $product->inventories()->where('is_active', true)->where('variant_key', $key)->count());
        $this->getJson('/api/v1/commerce/cart')->assertOk()->assertJsonPath('data.cart.items.0.available', false);
        $this->postJson('/api/v1/commerce/cart/checkout', [
            'provider' => 'bank_transfer', 'accepted_terms' => true, 'shipping_country' => 'DE',
            'shipping_postal_code' => '10115', 'shipping_city' => 'Berlin', 'shipping_street' => 'QA', 'shipping_house_number' => '4',
        ])->assertUnprocessable()->assertJsonPath('message', __('commerce.validation.product_unavailable', [
            'product' => $product->forVariant($key)->title,
        ]));
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertSame(0, $product->inventories()->sum('reserved_quantity'));
    }

    public function test_payment_consumes_reserved_variant_once_and_keeps_other_variant_untouched(): void
    {
        Notification::fake();
        Mail::fake();
        $product = $this->product();
        $this->configure($product);
        $key = $product->variants[0]['key'];
        $inventory = $product->inventories()->where('variant_key', $key)->firstOrFail();
        $order = CommerceOrder::create(['user_id' => User::factory()->create()->id, 'type' => 'marketplace_cart', 'provider' => 'bank_transfer', 'status' => 'pending', 'amount_cents' => 10000, 'currency' => 'EUR']);
        \DB::transaction(fn () => $order->items()->create([
            'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id,
            'commerce_warehouse_id' => $inventory->commerce_warehouse_id, 'marketplace_product_inventory_id' => $inventory->id,
            'variant_key' => $key, 'title' => 'Shirt S', 'quantity' => 5, 'unit_gross_cents' => 2000, 'total_cents' => 10000, 'currency' => 'EUR', 'is_shippable' => true,
        ]));
        \DB::transaction(fn () => app(CommerceCheckoutController::class)->activate($order));
        $this->assertSame(0, $inventory->fresh()->stock_quantity);
        $this->assertSame(0, $inventory->fresh()->reserved_quantity);
        $this->assertSame(5, $product->forVariant($product->variants[1]['key'])->sellableStockForCountry('FR'));
        app(CommerceCheckoutController::class)->activate($order->fresh());
        $this->assertSame(0, $inventory->fresh()->stock_quantity);
    }
}
