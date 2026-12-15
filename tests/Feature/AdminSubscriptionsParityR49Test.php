<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\PaymentCheckout;
use App\Models\Permission;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminSubscriptionsParityR49Test extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private SubscriptionPlan $plan;
    private const API = '/api/v1/admin/backoffice';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->actor = User::factory()->create();
        $this->actor->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        $this->plan = SubscriptionPlan::create([
            'slug' => 'qa-person', 'target_actor' => 'sportler', 'name' => 'Laufgruppe',
            'monthly_price_cents' => 950, 'yearly_price_cents' => 9500, 'currency' => 'EUR',
            'is_active' => true, 'is_public' => true, 'features' => [],
        ]);
    }

    public function test_late_directory_targets_keep_existing_and_missing_subscriptions_separate(): void
    {
        for ($i = 0; $i < 26; $i++) {
            $name = sprintf('QA Gruppe %02d', $i);
            $user = User::factory()->create(['name' => $name]);
            $club = Club::withoutEvents(fn () => Club::factory()->create(['name' => $name, 'owner_id' => $user->id]));
            if ($i < 25) {
                $club->currentSubscription()->create(['subscription_plan_id' => $this->plan->id, 'status' => 'active']);
            }
        }
        $old = $user->subscriptions()->create(['subscription_plan_id' => $this->plan->id, 'status' => 'past_due']);
        $otherPlan = $this->plan->replicate();
        $otherPlan->fill(['slug' => 'qa-second', 'name' => 'QA Zweitplan'])->save();
        $new = $user->subscriptions()->create(['subscription_plan_id' => $otherPlan->id, 'status' => 'cancelled']);
        $web = $this->actingAs($this->actor)->get('/admin/subscriptions?club_query=QA%20Gruppe&user_query=QA%20Gruppe&clubs_page=2&users_page=2')->assertOk()->viewData('page')['props'];
        $this->assertSame($club->id, $web['clubs'][0]['id']);
        $this->assertNull($web['clubs'][0]['subscription']);
        $this->assertSame($user->id, $web['users'][0]['id']);
        $this->assertCount(2, $web['users'][0]['subscriptions']);
        Sanctum::actingAs($this->actor, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson(self::API.'?lookup=subscription_clubs&q=QA%20Gruppe&page=2')
            ->assertOk()->assertJsonPath('data.0.id', $club->id)->assertJsonCount(0, 'data.0.subscriptions')
            ->assertJsonPath('meta.total', 26);
        $this->getJson(self::API.'?lookup=subscription_users&q=QA%20Gruppe&page=2')
            ->assertOk()->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.subscriptions.1.id', $old->id);
        $this->getJson(self::API.'?lookup=subscription_clubs&q=Laufgruppe')
            ->assertOk()->assertJsonPath('meta.total', 25)
            ->assertJsonPath('data.0.subscriptions.0.plan.name', 'Laufgruppe');
        $this->putJson(self::API.'/users/'.$user->id.'/subscription', [
            'user_subscription_id' => $old->id, 'subscription_plan_id' => $this->plan->id,
            'status' => 'active', 'current_period_ends_at' => '2029-01-12', 'payment_provider' => 'manual',
        ])->assertOk()->assertJsonPath('data.id', $old->id)->assertJsonPath('data.status', 'active');
        $this->assertSame('cancelled', $new->fresh()->status);
        $this->assertSame(2, $user->subscriptions()->count());
        $this->putJson(self::API.'/users/'.$user->id.'/subscription', [
            'subscription_plan_id' => $this->plan->id, 'status' => 'active',
        ])->assertJsonValidationErrors('subscription_plan_id');
        $billing = User::factory()->create();
        $billing->givePermissionTo(Permission::findOrCreate('billing.manage', 'web'));
        Sanctum::actingAs($billing);
        $this->getJson(self::API.'?lookup=users&q=QA%20Gruppe')->assertOk()->assertJsonMissingPath('data.0.subscriptions');
        foreach (['subscription_users', 'subscription_clubs'] as $lookup) {
            $this->getJson(self::API.'?lookup='.$lookup)->assertForbidden();
        }
    }

    public function test_second_admin_cannot_repeat_a_web_transfer_from_a_stale_last_page(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $other->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        foreach (range(0, 50) as $index) {
            $checkout = PaymentCheckout::create([
                'user_id' => $customer->id, 'subscription_plan_id' => $this->plan->id,
                'provider' => 'bank_transfer', 'status' => 'awaiting_transfer',
                'payment_reference' => 'TRANSFER-QA-'.$index, 'billing_interval' => 'monthly',
                'amount_cents' => 950, 'currency' => 'EUR',
            ]);
            $last ??= $checkout;
        }
        $web = '/admin/subscriptions?pending_transfers_search=TRANSFER-QA&pending_transfers_page=3';
        $api = self::API.'?pending_transfers_q=TRANSFER-QA&pending_transfers_page=3';
        Sanctum::actingAs($other, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($api)->assertOk()->assertJsonPath('data.pending_transfers.0.id', $last->id);
        $this->actingAs($this->actor, 'web')->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->assertSame($last->id, $this->get($web)->assertOk()->viewData('page')['props']['pendingBankTransfers'][0]['id']);
        $this->from($web)->post('/admin/subscription-checkouts/'.$last->id.'/mark-paid')->assertRedirect($web);
        $this->assertSame('completed', $last->fresh()->status);
        $this->assertSame(2, $this->get($web)->assertOk()->viewData('page')['props']['pagination']['pending_transfers']['current_page']);
        Sanctum::actingAs($other, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->postJson(self::API.'/transfers/'.$last->id.'/mark-paid')->assertUnprocessable();
        $this->getJson($api)->assertOk()->assertJsonPath('data.pagination.pending_transfers.current_page', 2)
            ->assertJsonPath('data.pagination.pending_transfers.total', 50)->assertJsonCount(25, 'data.pending_transfers');
        $this->assertSame(1, $customer->subscriptions()->count());
    }

    public function test_last_filtered_invoice_clamps_after_payment_and_document_is_denied_after_revocation(): void
    {
        $buyer = User::factory()->create();
        for ($i = 0; $i < 51; $i++) {
            $invoice = SubscriptionInvoice::create([
                'user_id' => $buyer->id, 'subscription_plan_id' => $this->plan->id,
                'number' => 'R49-'.$i, 'title' => 'QA', 'amount_cents' => 950, 'status' => 'open',
                'currency' => 'EUR', 'issued_at' => now(), 'due_at' => now()->addMonth(),
            ]);
            $last ??= $invoice;
        }
        $page = '/admin/subscription-invoices?search=R49&status=open&page=2';
        $pdf = '/admin/subscription-invoices/'.$last->id.'/download';
        $document = self::API.'?document_type=subscription&document_id='.$last->id;
        $query = self::API.'?subscription_invoices_status=open&subscription_invoices_q=R49&subscription_invoices_page=2';
        $this->actingAs($this->actor);
        $this->assertSame($last->id, $this->get($page)->assertOk()->viewData('page')['props']['invoices']['data'][0]['id']);
        $response = $this->get($pdf)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        Sanctum::actingAs($this->actor, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($query)->assertOk()->assertJsonPath('data.subscription_invoices.0.id', $last->id);
        $this->getJson($document)->assertOk()->assertJsonPath('data.filename', 'R49-0.pdf');
        $payment = self::API.'/subscription-invoices/'.$last->id.'/mark-paid';
        $this->postJson($payment)->assertOk();
        $this->postJson($payment)->assertUnprocessable();
        $this->getJson($query)->assertOk()->assertJsonPath('data.pagination.subscription_invoices.current_page', 1)
            ->assertJsonCount(50, 'data.subscription_invoices');
        $this->actingAs($this->actor, 'web');
        $this->assertSame(1, $this->get($page)->assertOk()->viewData('page')['props']['invoices']['current_page']);
        $this->actor->revokePermissionTo('subscriptions.manage');
        $this->get($pdf)->assertForbidden();
        Sanctum::actingAs($this->actor->fresh(), ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($document)->assertForbidden();
        $this->postJson($payment)->assertForbidden();
    }
}
