<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MarketplacePaymentReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_retry_after_the_signed_provider_return_without_reusing_the_cancelled_order(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        config(['services.stripe.secret' => 'stripe-only-for-local-tests']);
        $checkout = 'https://api.stripe.com/v1/checkout/sessions';
        Http::fake([
            $checkout => Http::sequence()
                ->push(['id' => 'cs_qa_first', 'url' => 'https://checkout.example.test/first'])
                ->push(['id' => 'cs_qa_retry', 'url' => 'https://checkout.example.test/retry']),
        ]);
        $buyer = User::factory()->create(['country' => 'DE']);
        $other = User::factory()->create(['country' => 'DE']);
        $product = MarketplaceProduct::create([
            'user_id' => User::factory()->create()->id, 'title' => 'QA Vereinsshirt',
            'category' => 'equipment', 'offer_type' => 'physical_product', 'product_type' => 'single',
            'is_shippable' => true, 'manages_stock' => true, 'stock_quantity' => 1,
            'price_cents' => 3900, 'currency' => 'EUR', 'tax_class' => 'standard',
            'status' => 'published', 'moderation_status' => 'approved',
        ]);
        $buy = fn () => $this->postJson('/commerce/products/'.$product->id, [
            'provider' => 'stripe', 'accepted_terms' => true, 'quantity' => 1,
            'shipping_country' => 'DE', 'shipping_city' => 'Berlin', 'shipping_postal_code' => '10115',
            'shipping_street' => 'Testweg', 'shipping_house_number' => '4',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->actingAs($buyer);
        $first = $buy()->assertJsonPath('redirect_url', 'https://checkout.example.test/first')->json('data.id');
        $this->assertSame(0, $product->fresh()->sellableStockForCountry('DE'));
        $request = Http::recorded()->sole()[0];
        $this->assertSame((string) $first, $request['client_reference_id']);
        $cancel = $request['cancel_url'];
        $this->actingAs($other)->get($cancel)->assertForbidden();
        $this->actingAs($buyer)->get($cancel)->assertRedirect(route('auth.commerce.index'));
        $this->assertSame(1, $product->fresh()->sellableStockForCountry('DE'));
        $this->getJson('/api/v1/commerce/orders/'.$first)->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment_action.url', null)
            ->assertJsonPath('data.payment_action.can_change_method', false)
            ->assertJsonPath('data.documents.invoice.available', false);

        $retry = $buy()->assertJsonPath('redirect_url', 'https://checkout.example.test/retry')->json('data.id');
        $this->assertNotSame($first, $retry);
        $this->get($cancel)->assertRedirect(route('auth.commerce.index'));
        $this->get(str_replace('{CHECKOUT_SESSION_ID}', 'cs_qa_first', $request['success_url']))
            ->assertRedirect(route('auth.commerce.index'));
        $this->assertSame('cancelled', CommerceOrder::findOrFail($first)->status);
        $this->getJson('/api/v1/commerce/orders/'.$retry)->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_action.url', 'https://checkout.example.test/retry');
        $this->assertDatabaseCount('commerce_orders', 2);
        $this->assertSame(0, CommerceOrder::whereNotNull('completed_at')->count());
        $this->assertSame(0, $product->fresh()->sellableStockForCountry('DE'));
        Http::assertSentCount(2);
    }
}
