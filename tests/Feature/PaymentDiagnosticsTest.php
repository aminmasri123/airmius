<?php

namespace Tests\Feature;

use App\Models\ClubSubscription;
use App\Models\CommerceOrder;
use App\Models\CommerceRefund;
use App\Models\OutfitSubscription;
use App\Models\OutfitSubscriptionPlan;
use App\Models\PaymentCheckout;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\CommercePaymentGatewayService;
use App\Services\CommerceRefundService;
use App\Services\Subscriptions\SubscriptionProviderSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.stripe.secret' => 'qa-private-stripe',
            'services.paypal.client_id' => 'qa-private-id',
            'services.paypal.client_secret' => 'qa-private-client',
            'services.paypal.mode' => 'sandbox',
        ]);
        Http::preventStrayRequests();
    }

    public function test_both_providers_report_http_status_without_raw_response_or_external_identifiers(): void
    {
        Http::fake(fn () => Http::response(['access_token' => 'qa-private-token', 'message' => 'qa-private-response'], 503));
        Log::spy();
        $sync = app(SubscriptionProviderSyncService::class);
        foreach (['stripe' => new ClubSubscription(), 'paypal' => new UserSubscription()] as $provider => $subscription) {
            $subscription->forceFill(['id' => 17, 'provider_subscription_id' => 'qa-private-sub', 'payment_provider' => $provider]);
            $sync->cancel($subscription, 'period_end');
            $this->assertFalse($sync->reinstate($subscription));
        }
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $fields) =>
            $fields['status'] === 503 && $fields['subscription_id'] === 17
            && ! str_contains(json_encode([$message, $fields]), 'qa-private'))->times(4);
        Http::assertSentCount(4);
    }

    public function test_connection_diagnostics_use_the_exception_type_without_its_text(): void
    {
        Http::fake(fn () => throw new ConnectionException('qa-private-transport'));
        Log::spy();
        $subscription = (new UserSubscription())->forceFill([
            'id' => 45, 'payment_provider' => 'stripe', 'provider_subscription_id' => 'qa-private-sub',
        ]);
        $this->assertFalse(app(SubscriptionProviderSyncService::class)->reinstate($subscription));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $fields) =>
            ($fields['exception'] ?? null) === ConnectionException::class
            && ! str_contains(json_encode([$message, $fields]), 'qa-private'))->once();
    }

    public function test_failed_refund_preserves_retry_information_without_recording_a_transport_message(): void
    {
        Http::fake(fn () => throw new ConnectionException('qa-private-transport'));
        $order = CommerceOrder::create([
            'type' => 'marketplace_product', 'provider' => 'stripe', 'payload' => ['payment_intent' => 'pi_local'],
            'status' => 'completed', 'amount_cents' => 1250,
        ]);
        try {
            app(CommerceRefundService::class)->refund($order, 350, idempotencyKey: 'qa-operation');
            $this->fail('A failed refund must be reported.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provider', $exception->errors());
        }
        $refund = CommerceRefund::sole();
        $this->assertSame('failed', $refund->status);
        $this->assertNotEmpty($refund->idempotency_key);
        $this->assertStringNotContainsString('qa-private', $refund->failure_message);
        $this->assertSame(0, $order->fresh()->refunded_cents);
        $refund->failure_message = 'qa-private-legacy';
        $this->assertArrayNotHasKey('failure_message', $refund->toArray());
        $this->assertArrayNotHasKey('idempotency_key', $refund->toArray());
    }

    public function test_subscription_return_after_provider_failure_preserves_pending_state_and_safe_diagnostics(): void
    {
        $checkout = $this->checkout('paypal');
        Http::fake([
            '*/oauth2/token' => Http::response(['access_token' => 'qa-private-token']),
            '*/subscriptions/*' => Http::response(['message' => 'qa-private-body'], 503),
        ]);
        Log::spy();
        $this->actingAs($checkout->user)->get(route('subscription-checkout.success', $checkout))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame('pending', $checkout->fresh()->status);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $fields) =>
            ($fields['status'] ?? null) === 503 && ! str_contains(json_encode([$message, $fields]), 'qa-private'))->once();
    }

    public function test_return_for_a_different_checkout_never_replaces_a_saved_provider_reference(): void
    {
        Http::fake(fn () => Http::response(['id' => 'another', 'status' => 'APPROVAL_PENDING']));
        foreach (['stripe' => 'session_id', 'paypal' => 'subscription_id'] as $provider => $key) {
            $checkout = $this->checkout($provider);
            $this->actingAs($checkout->user)->get(route('subscription-checkout.success', [$checkout, $key => 'another']))
                ->assertRedirect()->assertSessionHas('error');
            $this->assertSame('qa-private-checkout', $checkout->fresh()->provider_checkout_id);
        }
        $plan = OutfitSubscriptionPlan::create([
            'name' => 'Sport', 'slug' => 'qa-local-box', 'monthly_price_cents' => 990,
            'currency' => 'EUR', 'items_per_box' => 1, 'branding_type' => 'none',
        ]);
        $outfit = OutfitSubscription::create([
            'user_id' => $checkout->user_id, 'outfit_subscription_plan_id' => $plan->id,
            'status' => 'pending_payment', 'payment_provider' => 'paypal', 'payment_status' => 'pending',
            'provider_subscription_id' => 'qa-outfit', 'monthly_price_cents' => 990, 'currency' => 'EUR',
        ]);
        $this->get(route('outfit-subscription-checkout.success', [$outfit, 'subscription_id' => 'another']))
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame('qa-outfit', $outfit->fresh()->provider_subscription_id);
        $order = new CommerceOrder(['provider_checkout_id' => 'saved-session']);
        app(CommercePaymentGatewayService::class)->syncStripeOrder($order, 'another', fn () => $this->fail('Wrong session'));
        Http::assertNothingSent();
    }

    public function test_a_matching_return_can_be_confirmed_and_a_repeated_redirect_does_not_activate_twice(): void
    {
        $checkout = $this->checkout('stripe');
        Http::fake(fn () => Http::response([
            'id' => $checkout->provider_checkout_id, 'payment_status' => 'paid',
            'subscription' => 'sub-confirmed', 'customer' => 'customer',
        ]));
        foreach ([['session_id' => $checkout->provider_checkout_id], []] as $query) {
            $this->actingAs($checkout->user)->get(route('subscription-checkout.success', [$checkout, ...$query]))
                ->assertRedirect()->assertSessionHas('success');
        }
        $this->assertSame(1, UserSubscription::where('user_id', $checkout->user_id)->count());
        Http::assertSentCount(1);
    }

    public function test_delayed_paypal_confirmation_keeps_the_checkout_open_until_it_is_active(): void
    {
        $checkout = $this->checkout('paypal');
        Http::fake([
            '*/oauth2/token' => Http::response(['access_token' => 'qa-private-token']),
            '*/subscriptions/*' => Http::sequence()
                ->push(['id' => $checkout->provider_checkout_id, 'status' => 'APPROVAL_PENDING'])
                ->push(['id' => $checkout->provider_checkout_id, 'status' => 'ACTIVE']),
        ]);
        $this->actingAs($checkout->user);
        $url = route('subscription-checkout.success', [$checkout, 'subscription_id' => $checkout->provider_checkout_id]);
        $this->get($url)->assertRedirect()->assertSessionHas('success');
        $this->assertSame('pending', $checkout->fresh()->status);
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->get($url)->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseCount('user_subscriptions', 1);
        Http::assertSentCount(4);
    }

    public function test_unrelated_confirmation_does_not_activate_a_subscription_even_when_its_state_is_paid(): void
    {
        Http::fake([
            '*/oauth2/token' => Http::response(['access_token' => 'qa-private-token']),
            '*' => Http::response(['id' => 'wrong-id', 'payment_status' => 'paid', 'status' => 'ACTIVE']),
        ]);
        foreach (['stripe', 'paypal'] as $provider) {
            $checkout = $this->checkout($provider);
            $this->actingAs($checkout->user)->get(route('subscription-checkout.success', $checkout))
                ->assertRedirect()->assertSessionHas('error');
            $this->assertSame('pending', $checkout->fresh()->status);
            $this->assertSame('qa-private-checkout', $checkout->fresh()->provider_checkout_id);
        }
        $this->assertDatabaseCount('user_subscriptions', 0);
        Http::assertSentCount(3);
    }

    public function test_unavailable_checkout_displays_the_confirmation_notice_in_all_languages(): void
    {
        Http::fake(fn () => throw new ConnectionException('qa-private-transport'));
        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            $message = __('subscription.responses.confirmation_failed', ['provider' => 'Stripe'], $locale);
            $this->assertStringContainsString('Stripe', $message);
            $this->assertStringNotContainsString('qa-private', $message);
        }
        foreach (['stripe', 'paypal'] as $provider) {
            $checkout = $this->checkout($provider);
            $this->actingAs($checkout->user)->get(route('subscription-checkout.success', $checkout))
                ->assertRedirect()->assertSessionHas('error', fn ($message) => str_contains($message, $provider === 'stripe' ? 'Stripe' : 'PayPal'));
            $this->assertSame('pending', $checkout->fresh()->status);
        }
    }

    private function checkout(string $provider): PaymentCheckout
    {
        $plan = SubscriptionPlan::create([
            'name' => 'QA', 'slug' => 'qa-local-'.$provider, 'target_actor' => 'sportler',
            'monthly_price_cents' => 990, 'yearly_price_cents' => 9900, 'currency' => 'EUR',
            'is_active' => true, 'is_public' => true, 'features' => ['chat'],
        ]);

        return PaymentCheckout::create([
            'user_id' => User::factory()->create()->id, 'subscription_plan_id' => $plan->id,
            'status' => 'pending', 'provider' => $provider, 'billing_interval' => 'monthly',
            'amount_cents' => 990, 'currency' => 'EUR', 'provider_checkout_id' => 'qa-private-checkout',
        ]);
    }
}
