<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\SubscriptionCoupon;
use App\Models\User;
use App\Services\MarketplaceLogisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommerceCartQuoteReviewTest extends TestCase
{
    use RefreshDatabase;

    private function product(): MarketplaceProduct
    {
        Notification::fake();
        Http::preventStrayRequests();
        Setting::setValue('billing_iban', 'DE89370400440532013000');

        return MarketplaceProduct::create([
            'user_id' => User::factory()->create()->id, 'title' => 'Trainingsshirt',
            'category' => 'equipment', 'offer_type' => 'physical_product',
            'product_type' => 'single', 'is_shippable' => true,
            'manages_stock' => false, 'price_cents' => 3000, 'currency' => 'EUR',
            'status' => 'published', 'moderation_status' => 'approved',
        ]);
    }

    private function payload(): array
    {
        return [
            'provider' => 'bank_transfer', 'accepted_terms' => true,
            'shipping_country' => 'DE', 'shipping_city' => 'Berlin', 'shipping_postal_code' => '10115',
            'shipping_street' => 'Teststraße', 'shipping_house_number' => '1',
        ];
    }

    public function test_mobile_price_change_rolls_back_coupon_and_retry_replays_only_one_order(): void
    {
        $product = $this->product();
        Sanctum::actingAs(User::factory()->create(['country' => 'DE']));
        $coupon = SubscriptionCoupon::create([
            'code' => 'REVIEW', 'name' => 'Test', 'scope' => 'marketplace',
            'type' => 'fixed', 'value_cents' => 400, 'max_redemptions' => 1, 'is_active' => true,
        ]);
        $this->postJson("/api/v1/commerce/cart/items/{$product->id}", ['quantity' => 2])->assertCreated();
        $cart = $this->getJson('/api/v1/commerce/cart?coupon_code=REVIEW')->assertOk()->json('data.cart');
        $payload = $this->payload() + ['quote_token' => $cart['quote_token'], 'coupon_code' => 'REVIEW'];
        $product->update(['price_cents' => 3500]);
        $url = '/api/v1/commerce/cart/checkout';
        $changed = $this->postJson($url, $payload, ['Idempotency-Key' => 'review-before'])
            ->assertUnprocessable()->assertJsonValidationErrors('quote_token')
            ->assertJsonPath('cart.summary.amount_cents', $cart['summary']['amount_cents'] + 1000)
            ->json('cart');
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('commerce_cart_items', 1);
        $this->assertSame(0, (int) $coupon->fresh()->redeemed_count);
        Notification::assertNothingSent();
        $payload['quote_token'] = $changed['quote_token'];
        $headers = ['Idempotency-Key' => 'review-after'];
        $this->postJson($url, $payload, $headers)->assertCreated();
        $product->update(['price_cents' => 2100]);
        $this->postJson($url, $payload, $headers)->assertCreated()->assertHeader('X-Idempotent-Replay', 'true');
        $this->assertSame(1, (int) $coupon->fresh()->redeemed_count);
        $this->assertSame($changed['summary']['amount_cents'], CommerceOrder::sole()->amount_cents);
    }

    public function test_web_rejects_offsetting_price_changes_even_when_total_matches(): void
    {
        $first = $this->product();
        $second = $this->product();
        $this->actingAs(User::factory()->create(['country' => 'DE']));
        foreach ([$first, $second] as $product) {
            $this->postJson(route('auth.commerce.cart.items.store', $product), ['quantity' => 1])->assertCreated();
        }
        $cart = $this->getJson(route('auth.commerce.cart.index'))->assertOk()->json('data.cart');
        $first->update(['price_cents' => 3500]);
        $second->update(['price_cents' => 2500]);
        $this->postJson(route('auth.commerce.cart.checkout'), $this->payload() + ['quote_token' => $cart['quote_token']])
            ->assertUnprocessable()->assertJsonValidationErrors('quote_token')
            ->assertJsonPath('cart.summary.amount_cents', $cart['summary']['amount_cents']);
        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_shipping_change_alone_requires_review_and_does_not_reserve_stock(): void
    {
        $product = $this->product();
        $rule = ['name' => 'Versand', 'countries' => ['DE']];
        app(MarketplaceLogisticsService::class)->save($product, [
            'inventories' => [[
                'warehouse_name' => 'Lager', 'warehouse_type' => 'warehouse', 'country_code' => 'DE',
                'delivery_countries' => ['DE'], 'variant_key' => '', 'stock_quantity' => 3,
            ]],
            'shipping_rules' => [$rule + ['amount_cents' => 500]],
        ]);
        Sanctum::actingAs(User::factory()->create(['country' => 'DE']));
        $cart = $this->postJson("/api/v1/commerce/cart/items/{$product->id}", ['quantity' => 2])
            ->assertCreated()->assertJsonPath('data.summary.shipping_cents', 500)->json('data');
        $product->update(['shipping_rules' => [$rule + ['amount_cents' => 750]]]);
        $this->postJson('/api/v1/commerce/cart/checkout', $this->payload() + ['quote_token' => $cart['quote_token']])
            ->assertUnprocessable()->assertJsonValidationErrors('quote_token')
            ->assertJsonPath('cart.summary.shipping_cents', 750)
            ->assertJsonPath('cart.summary.amount_cents', $cart['summary']['amount_cents'] + 250);
        $this->assertSame(0, (int) $product->inventories()->sole()->reserved_quantity);
        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_guest_must_review_a_lower_price_and_can_then_confirm(): void
    {
        $product = $this->product();
        $url = '/api/v1/public/commerce/cart';
        $items = [['product_id' => $product->id, 'quantity' => 1, 'cart_item_id' => 12]];
        $cart = $this->postJson($url, ['items' => $items])->assertOk()->json('data.cart');
        $payload = $this->payload() + [
            'items' => $items, 'guest_name' => 'Gast', 'guest_email' => 'gast@example.test',
            'quote_token' => $cart['quote_token'],
        ];
        $product->update(['price_cents' => 2400]);
        $new = $this->postJson($url.'/checkout', $payload)->assertUnprocessable()
            ->assertJsonPath('cart.summary.amount_cents', $cart['summary']['amount_cents'] - 600)->json('cart');
        $this->assertDatabaseCount('commerce_orders', 0);
        $payload['quote_token'] = $new['quote_token'];
        $this->postJson($url.'/checkout', $payload)->assertCreated();
        $this->assertSame($new['summary']['amount_cents'], CommerceOrder::sole()->amount_cents);
    }
}
