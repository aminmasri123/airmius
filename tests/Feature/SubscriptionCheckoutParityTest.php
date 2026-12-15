<?php

namespace Tests\Feature;

use App\Models\PaymentCheckout;
use App\Models\Setting;
use App\Models\SubscriptionCoupon;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SubscriptionCheckoutParityTest extends TestCase
{
    use RefreshDatabase;

    private function plan(): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'slug' => 'qa-parity', 'target_actor' => 'sportler', 'name' => 'QA',
            'monthly_price_cents' => 950, 'yearly_price_cents' => 9500, 'currency' => 'EUR',
            'is_active' => true, 'is_public' => true, 'features' => [],
        ]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));

        return $user;
    }

    public function test_app_coupon_is_checked_before_creating_a_charge_and_admin_confirmation_cannot_reapply_it(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        Setting::setValue('billing_iban', 'DE00000000000000000000');
        $plan = $this->plan();
        $buyer = User::factory()->create(['country' => 'DE']);
        $admin = $this->admin();
        $coupon = SubscriptionCoupon::create([
            'code' => 'PLAN150', 'scope' => 'subscription', 'name' => 'Rabatt', 'type' => 'fixed',
            'value_cents' => 150, 'max_redemptions' => 1, 'is_active' => true,
        ]);
        $path = '/api/v1/subscription-plans/'.$plan->id.'/checkout';
        $body = ['billing_interval' => 'yearly', 'provider' => 'bank_transfer', 'accepted_terms' => true];

        Sanctum::actingAs($buyer);
        $this->postJson($path, $body + ['coupon_code' => 'unknown'])->assertUnprocessable();
        $this->assertDatabaseCount('payment_checkouts', 0);
        $this->postJson($path, $body + ['coupon_code' => ' plan150 '])->assertCreated()
            ->assertJsonPath('data.discount_cents', 150)
            ->assertJsonPath('data.original_amount_cents', 9500)
            ->assertJsonPath('data.amount_cents', 9350);
        $checkout = PaymentCheckout::query()->sole();
        $invoice = $checkout->invoice;
        $this->assertSame(9350, $invoice->amount_cents);
        $this->assertSame('PLAN150', $invoice->meta['coupon_code']);
        $this->assertSame(0, (int) $coupon->fresh()->redeemed_count);

        Sanctum::actingAs($admin);
        $payment = '/api/v1/admin/backoffice/subscription-invoices/'.$invoice->id.'/mark-paid';
        $this->postJson($payment)->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('completed', $checkout->fresh()->status);
        $this->assertSame(1, (int) $coupon->fresh()->redeemed_count);
        $before = $invoice->fresh()->getAttributes();
        $this->travel(1)->day();
        $this->postJson($payment)->assertUnprocessable();
        $this->postJson('/api/v1/admin/subscription-checkouts/'.$checkout->id.'/mark-paid')->assertUnprocessable();
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $this->assertSame(1, (int) $coupon->fresh()->redeemed_count);
        Sanctum::actingAs($buyer);
        $this->postJson($path, $body + ['coupon_code' => 'PLAN150'])->assertUnprocessable();
        $this->assertDatabaseCount('payment_checkouts', 1);
    }

    public function test_open_checkouts_share_one_coupon_limit_across_web_and_app(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        Setting::setValue('billing_iban', 'DE00000000000000000000');
        $plan = $this->plan();
        $first = User::factory()->create(['country' => 'DE']);
        $second = User::factory()->create(['country' => 'DE']);
        $coupon = SubscriptionCoupon::create([
            'code' => 'ONCE', 'scope' => 'subscription', 'name' => 'Einmal', 'type' => 'fixed',
            'value_cents' => 150, 'max_redemptions' => 1, 'is_active' => true,
        ]);
        $app = '/api/v1/subscription-plans/'.$plan->id.'/checkout';
        $web = route('subscription-checkout.store', $plan);
        $body = ['billing_interval' => 'monthly', 'provider' => 'bank_transfer', 'accepted_terms' => true, 'coupon_code' => 'once'];

        $headers = ['Referer' => route('guest.pricing')];
        $this->actingAs($first, 'web')->postJson($web, $body, $headers)->assertOk();
        $open = PaymentCheckout::query()->sole();
        $this->assertSame('awaiting_transfer', $open->status);
        $this->assertSame($first->id, $open->user_id);
        $this->assertSame(800, $open->invoice->amount_cents);
        Sanctum::actingAs($second);
        $this->postJson($app, $body)->assertUnprocessable()->assertJsonValidationErrors('checkout');
        $this->assertDatabaseCount('payment_checkouts', 1);
        $this->assertDatabaseCount('subscription_invoices', 1);
        $this->assertSame('awaiting_transfer', $open->invoice->fresh()->status);
        $this->assertSame(0, (int) $coupon->fresh()->redeemed_count);

        Sanctum::actingAs($first);
        $this->postJson('/api/v1/subscription-checkouts/'.$open->id.'/cancel')->assertOk();
        $this->assertSame('cancelled', $open->invoice->fresh()->status);
        Sanctum::actingAs($second);
        $this->postJson($app, $body)->assertCreated()->assertJsonPath('data.amount_cents', 800);
        $this->assertSame($second->id, PaymentCheckout::where('status', 'awaiting_transfer')->sole()->user_id);
        $this->assertSame(0, (int) $coupon->fresh()->redeemed_count);
        $this->assertDatabaseCount('subscription_invoices', 2);
    }

    public function test_web_coupon_limit_counts_pending_and_redeemed_orders_but_not_failed_orders(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        Setting::setValue('billing_iban', 'DE00000000000000000000');
        $plan = $this->plan();
        $coupon = SubscriptionCoupon::create([
            'code' => 'TWICE', 'scope' => 'subscription', 'name' => 'Zweimal', 'type' => 'fixed',
            'value_cents' => 150, 'max_redemptions' => 2, 'redeemed_count' => 1, 'is_active' => true,
        ]);
        $otherOrder = PaymentCheckout::create([
            'user_id' => User::factory()->create()->id, 'subscription_plan_id' => $plan->id,
            'subscription_coupon_id' => $coupon->id, 'provider' => 'stripe', 'status' => 'pending',
            'billing_interval' => 'monthly', 'amount_cents' => 800, 'currency' => 'EUR',
        ]);
        $this->actingAs(User::factory()->create(['country' => 'DE']), 'web');
        $web = route('subscription-checkout.store', $plan);
        $headers = ['Referer' => route('guest.pricing')];
        $body = ['billing_interval' => 'monthly', 'provider' => 'bank_transfer', 'accepted_terms' => true, 'coupon_code' => 'twice'];
        $this->postJson($web, $body, $headers)->assertUnprocessable()->assertJsonValidationErrors('checkout');
        $this->assertDatabaseCount('subscription_invoices', 0);
        $otherOrder->update(['status' => 'failed']);
        $this->postJson($web, $body, $headers)->assertOk();
        $this->assertSame(800, SubscriptionInvoice::query()->sole()->amount_cents);
        $this->assertSame(1, (int) $coupon->fresh()->redeemed_count);
    }

    public function test_paying_an_outstanding_period_restores_only_the_matching_subscription(): void
    {
        Notification::fake();
        $buyer = User::factory()->create();
        $plan = $this->plan();
        $subscription = UserSubscription::create([
            'user_id' => $buyer->id, 'subscription_plan_id' => $plan->id, 'status' => 'past_due',
            'current_period_ends_at' => now()->subDay(), 'grace_period_ends_at' => now()->addDay(),
            'payment_provider' => 'bank_transfer', 'billing_interval' => 'monthly',
        ]);
        $invoice = SubscriptionInvoice::create([
            'subscription_plan_id' => $plan->id, 'subscription_type' => 'user', 'subscription_id' => $subscription->id,
            'user_id' => User::factory()->create()->id, 'amount_cents' => 950, 'currency' => 'EUR',
            'status' => 'overdue', 'title' => 'Verlängerung', 'number' => 'QA-1',
            'billing_period_end' => today()->addMonth(), 'issued_at' => now()->subWeek(),
        ]);
        $this->actingAs($this->admin());
        $url = route('admin.subscription-invoices.mark-paid', $invoice);
        $this->postJson($url)->assertUnprocessable();
        $this->assertSame('past_due', $subscription->fresh()->status);
        $invoice->update(['user_id' => $buyer->id]);
        $this->post($url)->assertRedirect();
        $subscription->refresh();
        $this->assertSame('active', $subscription->status);
        $this->assertNull($subscription->grace_period_ends_at);
        $this->assertTrue($subscription->current_period_ends_at->equalTo($invoice->billing_period_end));
        $this->assertTrue($subscription->next_invoice_at->equalTo($invoice->billing_period_end));
        $this->postJson($url)->assertUnprocessable();
    }

    public function test_cancelled_checkout_is_not_reactivated_by_an_admin_or_a_delayed_signed_event(): void
    {
        Notification::fake();
        Http::preventStrayRequests();
        $secret = 'whsec_local_plan_test';
        config(['services.stripe.webhook_secret' => $secret, 'services.stripe.webhook_tolerance' => 300]);
        $plan = $this->plan();
        $buyer = User::factory()->create();
        $checkout = PaymentCheckout::create([
            'user_id' => $buyer->id, 'subscription_plan_id' => $plan->id, 'provider' => 'stripe',
            'billing_interval' => 'monthly', 'amount_cents' => 950, 'currency' => 'EUR',
            'status' => 'cancelled', 'provider_checkout_id' => 'cs_qa_cancelled',
        ]);
        $payload = json_encode([
            'id' => 'evt_qa_late', 'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => $checkout->provider_checkout_id, 'subscription' => 'sub_qa_cancelled']],
        ]);
        $now = time();
        foreach ([$now - 3600, $now] as $at) {
            $signature = hash_hmac('sha256', $at.'.'.$payload, $secret);
            $result = $this->call('POST', route('webhooks.stripe'), [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t=$at,v1=$signature",
            ], $payload);
            $result->assertStatus($at === $now ? 200 : 400);
        }
        $this->assertSame('cancelled', $checkout->fresh()->status);
        $this->assertNull($checkout->fresh()->provider_subscription_id);
        $checkout->update(['provider' => 'bank_transfer']);
        $this->actingAs($this->admin())->postJson(route('admin.subscription-checkouts.mark-paid', $checkout))->assertUnprocessable();
        $this->assertFalse($buyer->subscriptions()->where('subscription_plan_id', $plan->id)->exists());
    }
}
