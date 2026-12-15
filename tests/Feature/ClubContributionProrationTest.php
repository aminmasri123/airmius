<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\ClubMembershipRequest;
use App\Models\ClubMembershipType;
use App\Models\Invoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ClubContributionCalculator;
use App\Services\ClubContributionInvoiceRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ClubContributionProrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_under_year_entry_generates_prorated_snapshot_once(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create(['name' => 'Teiljahr Mitglied']);
        $club = Club::factory()->create(['owner_id' => $owner->id, 'name' => 'Proration Club']);
        $this->activatePlan($club);

        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
            'joined_on' => '2026-07-15',
            'contribution_amount' => 120,
            'contribution_interval' => 'yearly',
            'contribution_next_invoice_on' => '2026-01-01',
        ]);

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-07-15'])
            ->assertSuccessful();

        $invoice = Invoice::query()->where('membership_user_id', $member->id)->firstOrFail();
        $this->assertSame('55.89', $invoice->amount);
        $this->assertSame('2026-01-01', $invoice->billing_period_start->toDateString());
        $this->assertSame('2026-12-31', $invoice->billing_period_end->toDateString());
        $expectedSnapshot = [
            'version' => 1,
            'membership_user_id' => $member->id,
            'payer_user_id' => $member->id,
            'membership_type_id' => null,
            'rule_id' => null,
            'interval' => 'yearly',
            'full_amount' => '120.00',
            'amount' => '55.89',
            'period_start' => '2026-01-01',
            'period_end' => '2026-12-31',
            'period_days' => 365,
            'billable_days' => 170,
            'active_from' => '2026-07-15',
            'prorated' => true,
            'proration_policy' => 'prorate_days',
            'skip_invoice' => false,
            'rounded_cents' => 5589,
        ];
        $this->assertEquals(
            $expectedSnapshot,
            collect($invoice->contribution_snapshot)->only(array_keys($expectedSnapshot))->all(),
        );

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-07-15'])
            ->assertSuccessful();

        $this->assertSame(1, Invoice::query()->where('membership_user_id', $member->id)->count());
    }

    public function test_rule_can_bill_full_amount_for_mid_period_entry(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create(['name' => 'Vollbetrag Mitglied']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->activatePlan($club);

        $rule = $club->contributionRules()->create([
            'name' => 'Jahr voll',
            'valid_from' => '2026-01-01',
            'billing_interval' => 'yearly',
            'proration_policy' => 'full_amount',
            'amount' => 36,
            'factor_key' => 'standard',
            'is_active' => true,
        ]);

        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
            'joined_on' => '2026-05-17',
            'contribution_amount' => 36,
            'contribution_interval' => 'yearly',
            'contribution_next_invoice_on' => '2026-01-01',
        ]);

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-05-17'])
            ->assertSuccessful();

        $invoice = Invoice::query()->where('membership_user_id', $member->id)->firstOrFail();
        $this->assertSame('36.00', $invoice->amount);
        $this->assertSame($rule->id, $invoice->contribution_snapshot['rule_id']);
        $this->assertSame('full_amount', $invoice->contribution_snapshot['proration_policy']);
        $this->assertFalse($invoice->contribution_snapshot['prorated']);
    }

    public function test_rule_can_start_billing_from_next_period_for_mid_period_entry(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create(['name' => 'Naechster Zeitraum Mitglied']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->activatePlan($club);

        $club->contributionRules()->create([
            'name' => 'Jahr spaeter',
            'valid_from' => '2026-01-01',
            'billing_interval' => 'yearly',
            'proration_policy' => 'next_period',
            'amount' => 36,
            'factor_key' => 'standard',
            'is_active' => true,
        ]);

        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
            'joined_on' => '2026-05-17',
            'contribution_amount' => 36,
            'contribution_interval' => 'yearly',
            'contribution_next_invoice_on' => '2026-01-01',
        ]);

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-05-17'])
            ->assertSuccessful();

        $this->assertSame(0, Invoice::query()->where('membership_user_id', $member->id)->count());
        $this->assertDatabaseHas('club_user', [
            'club_id' => $club->id,
            'user_id' => $member->id,
            'contribution_next_invoice_on' => '2027-01-01',
        ]);
    }

    public function test_membership_change_updates_future_tariff_without_rewriting_existing_invoice(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->activatePlan($club);
        $basic = ClubMembershipType::query()->create([
            'club_id' => $club->id,
            'name' => 'Basis',
            'is_active' => true,
            'is_public' => true,
        ]);
        $premium = ClubMembershipType::query()->create([
            'club_id' => $club->id,
            'name' => 'Premium',
            'is_active' => true,
            'is_public' => true,
        ]);
        $club->contributionRules()->create([
            'club_membership_type_id' => $premium->id,
            'name' => 'Premium 30',
            'valid_from' => '2026-01-01',
            'billing_interval' => 'monthly',
            'amount' => 30,
            'factor_key' => 'standard',
            'is_active' => true,
        ]);
        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
            'club_membership_type_id' => $basic->id,
            'joined_on' => '2026-01-01',
            'contribution_amount' => 20,
            'contribution_interval' => 'monthly',
            'contribution_next_invoice_on' => '2026-09-01',
        ]);

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-09-01'])
            ->assertSuccessful();
        $september = Invoice::query()->where('membership_user_id', $member->id)->firstOrFail();
        $this->assertSame('20.00', $september->amount);

        $change = ClubMembershipRequest::query()->create([
            'club_id' => $club->id,
            'user_id' => $member->id,
            'club_membership_type_id' => $premium->id,
            'type' => 'membership_change',
            'status' => 'pending',
            'application_data' => [],
            'accepted_documents' => [],
            'preview_amount' => 30,
            'preview_interval' => 'monthly',
        ]);

        $this->actingAs($owner)
            ->post(route('auth.club-membership-requests.approve', $change))
            ->assertRedirect();

        $this->assertSame('20.00', $september->fresh()->amount);

        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-10-01'])
            ->assertSuccessful();

        $october = Invoice::query()
            ->where('membership_user_id', $member->id)
            ->whereDate('billing_period_start', '2026-10-01')
            ->firstOrFail();

        $this->assertSame('30.00', $october->amount);
        $this->assertSame(30, $october->contribution_snapshot['rounded_cents'] / 100);
    }

    public function test_run_clips_both_kinds_of_members_to_their_active_days_and_never_charges_after_exit(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->activatePlan($club);
        $dues = [
            'role' => 'member', 'membership_status' => 'active', 'joined_on' => '2026-04-04',
            'membership_ends_on' => '2026-04-16', 'contribution_interval' => 'monthly',
            'contribution_amount' => 29.99, 'contribution_next_invoice_on' => '2026-04-01',
        ];
        $club->users()->attach($member->id, $dues);
        $external = ClubExternalMember::create($dues + [
            'club_id' => $club->id, 'created_by' => $owner->id, 'name' => 'Extern',
            'email' => 'extern@airmius.test',
        ]);

        $service = app(ClubContributionInvoiceRunService::class);
        $preview = $service->preview($club, '2026-04-04');
        $this->assertSame(2, $preview['billable_count']);
        $this->assertSame('24.00', $preview['total_amount']);
        foreach ($preview['rows'] as $row) {
            $this->assertEquals(12, $row['snapshot']['billable_days']);
            $this->assertSame('2026-04-15', $row['snapshot']['active_until']);
            $this->assertSame('12.00', $row['amount']);
        }

        foreach (['2026-04-04', '2026-04-04', '2026-05-01'] as $date) {
            $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => $date])->assertSuccessful();
        }
        $this->assertSame(2, Invoice::where('club_id', $club->id)->count());
        foreach ([['membership_user_id', $member->id], ['club_external_member_id', $external->id]] as [$field, $id]) {
            $invoice = Invoice::where($field, $id)->sole();
            $this->assertSame('12.00', $invoice->amount);
            $this->assertSame(1200, $invoice->contribution_snapshot['rounded_cents']);
        }
    }

    public function test_web_edit_of_same_rule_changes_preview_only_within_dates_and_preserves_old_invoice(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->activatePlan($club);
        $data = ['name' => 'Laufbeitrag', 'valid_from' => '2026-01-01', 'billing_interval' => 'monthly',
            'factor_key' => 'standard', 'amount' => 32.55, 'is_active' => true];
        $rule = $club->contributionRules()->create($data);
        $club->users()->attach($member->id, [
            'role' => 'member', 'membership_status' => 'active', 'joined_on' => '2026-01-01',
            'contribution_amount' => 32.55, 'contribution_interval' => 'monthly',
            'contribution_next_invoice_on' => '2026-09-01',
        ]);
        $this->artisan('airmius:generate-recurring-contribution-invoices', ['--date' => '2026-09-01'])->assertSuccessful();
        $previous = Invoice::where('club_id', $club->id)->where('membership_user_id', $member->id)->sole();
        $snapshot = $previous->contribution_snapshot;
        $this->assertSame($rule->id, $snapshot['rule_id']);

        $calculator = app(ClubContributionCalculator::class);
        $this->assertSame('32.55', $calculator->resolve($club, $member, null, '2026-10-01')['amount']);
        $this->actingAs($owner)->put(route('auth.club-memberships.contribution-rules.update', [$club, $rule]), [
            ...$data, 'amount' => 29.95, 'valid_from' => '2026-10-01', 'valid_until' => '2027-01-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($calculator->resolve($club, $member, null, '2026-09-30'));
        foreach (['2026-10-01', '2027-01-31'] as $date) {
            $quote = $calculator->resolve($club, $member, null, $date);
            $this->assertSame($rule->id, $quote['rule_id']);
            $this->assertSame('29.95', $quote['amount']);
        }
        $this->assertNull($calculator->resolve($club, $member, null, '2027-02-01'));
        $this->assertSame('32.55', $previous->refresh()->amount);
        $this->assertSame($snapshot, $previous->contribution_snapshot);
    }

    private function activatePlan(Club $club): void
    {
        $plan = SubscriptionPlan::query()->firstOrCreate(['slug' => 'pro'], [
            'target_actor' => 'verein',
            'name' => 'Pro',
            'monthly_price_cents' => 2990,
            'yearly_price_cents' => 29900,
            'currency' => 'EUR',
            'features' => [],
            'sort_order' => 1,
            'is_public' => true,
            'is_active' => true,
        ]);

        $club->currentSubscription()->updateOrCreate([], [
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'billing_interval' => 'monthly',
        ]);
        $club->unsetRelation('currentSubscription');
    }
}
