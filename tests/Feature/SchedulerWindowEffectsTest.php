<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubDunningEvent;
use App\Models\ClubDunningRule;
use App\Models\ClubSubscription;
use App\Models\ConnectedSportAccount;
use App\Models\ConnectedSportActivity;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\LearningSecurityEvent;
use App\Models\MailDelivery;
use App\Models\Notification;
use App\Models\NutritionGoal;
use App\Models\OutfitSubscription;
use App\Models\OutfitSubscriptionPlan;
use App\Models\Sport;
use App\Models\SportMatching;
use App\Models\SportMatchingAttendance;
use App\Models\SubscriptionPlan;
use App\Models\Team;
use App\Models\User;
use App\Models\UserSubscription;
use App\Notifications\ScheduledCommunicationMail;
use App\Services\WorkAutomationJobService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as Notices;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SchedulerWindowEffectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync', 'mail.default' => 'array']);
        Http::preventStrayRequests();
        Mail::fake();
        Notices::fake();
        $this->travelTo(Carbon::parse('2026-03-10 08:00:00'));
    }

    public function test_last_paid_delivery_does_not_move_the_cancellation_date_before_the_0840_run(): void
    {
        $user = User::factory()->create();
        $plan = OutfitSubscriptionPlan::create([
            'name' => 'Box', 'slug' => 'box', 'monthly_price_cents' => 1990,
            'currency' => 'EUR', 'items_per_box' => 2, 'branding_type' => 'none',
        ]);
        $lastDay = today()->addDay();
        $subscription = OutfitSubscription::create([
            'user_id' => $user->id, 'outfit_subscription_plan_id' => $plan->id,
            'status' => 'cancels_at_period_end', 'payment_status' => 'paid',
            'monthly_price_cents' => 1990, 'currency' => 'EUR', 'cancelled_at' => now(),
            'next_delivery_at' => $lastDay, 'current_period_ends_at' => $lastDay,
        ]);
        $planDelivery = 'airmius:prepare-outfit-deliveries';
        $finish = 'airmius:process-outfit-subscription-lifecycle';
        $this->travelTo(now()->setTime(8, 30));
        $this->artisan($planDelivery)->assertSuccessful();
        $this->travel(10)->minutes();
        $this->artisan($finish)->assertSuccessful();
        $this->assertSame('cancels_at_period_end', $subscription->refresh()->status);
        $this->assertFalse($subscription->deliveries()->exists());

        $this->travelTo($lastDay->copy()->setTime(8, 30));
        foreach ([1, 2] as $run) {
            $this->artisan($planDelivery)->assertSuccessful();
            $this->assertSame(1, $subscription->deliveries()->count());
            $this->assertSame(1, Notification::where('type', 'outfit.delivery.planned')->count());
            $this->assertTrue($subscription->refresh()->current_period_ends_at->equalTo($lastDay));
            $this->assertNull($subscription->next_delivery_at);
        }
        $this->travel(10)->minutes();
        $this->artisan($finish)->assertSuccessful();
        $this->assertSame('cancelled', $subscription->refresh()->status);
        $this->travel(1)->month();
        $this->artisan($planDelivery)->assertSuccessful();
        $this->artisan($finish)->assertSuccessful();
        $this->assertSame(1, $subscription->deliveries()->count());
        $this->assertSame('cancelled', $subscription->refresh()->status);
    }

    public function test_drinking_and_event_reminders_wait_for_the_first_eligible_five_minute_slot(): void
    {
        $due = now('UTC')->setTime(10, 0);
        $this->travelTo($due->copy()->subMinutes(5));
        $user = User::factory()->create(['timezone' => 'UTC']);
        NutritionGoal::create([
            'user_id' => $user->id, 'goal_type' => 'maintain', 'diet_style' => 'balanced',
            'water_target_ml' => 2000, 'water_target_mode' => 'manual', 'water_reminders_per_day' => 2,
            'water_reminder_start_hour' => 10, 'water_reminder_end_hour' => 18,
        ]);
        $club = Club::factory()->create(['owner_id' => $user->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($user->id, ['role' => 'Coach']);
        $event = Event::create([
            'user_id' => $user->id, 'team_id' => $team->id, 'club_id' => $club->id,
            'title' => 'QA', 'type' => 'training', 'visibility' => 'private', 'status' => 'scheduled',
            'start_time' => now()->addHour(), 'reminder_at' => now()->addMinutes(5),
        ]);
        foreach ([0, 1, 1] as $expected) {
            $this->artisan('airmius:send-water-reminders')->assertSuccessful();
            $this->artisan('airmius:send-event-reminders')->assertSuccessful();
            $this->assertSame((bool) $expected, $event->refresh()->reminder_sent_at !== null);
            foreach (['nutrition.water.reminder', 'event.reminder'] as $type) {
                $this->assertSame($expected, Notification::where('type', $type)->where('user_id', $user->id)->count());
            }
            $this->travel(5)->minutes();
        }
    }

    public function test_club_deletion_reminder_and_completion_are_each_processed_once(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = User::factory()->create();
        $other = Club::factory()->create(['owner_id' => $owner->id]);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $due = now()->addDays(30);
        $club->forceFill([
            'deletion_requested_at' => now(), 'deletion_owner_id' => $owner->id,
            'deletion_requested_by' => $owner->id, 'deletion_scheduled_at' => $due,
        ])->save();
        $command = 'airmius:process-club-deletions';
        $remind = $due->copy()->subDays(7);
        $this->travelTo($remind->copy()->subHour());
        $this->artisan($command)->assertSuccessful();
        $this->assertNull($club->refresh()->deletion_reminded_at);
        foreach ([$remind, $remind->copy()->addHour(), $due->copy()->subHour()] as $when) {
            $this->travelTo($when);
            $this->artisan($command)->assertSuccessful();
            $this->assertTrue($club->refresh()->deletion_reminded_at->equalTo($remind));
        }
        $this->travelTo($due);
        foreach ([1, 2] as $run) {
            $this->artisan($command)->assertSuccessful();
            $this->assertModelMissing($club);
            $this->assertModelExists($other);
            $this->assertModelExists($owner);
            $this->travel(1)->hour();
        }
    }

    public function test_membership_notice_starts_at_thirty_days_and_is_not_resent(): void
    {
        [$owner, $member] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, [
            'role' => 'member', 'membership_status' => 'active', 'membership_ends_on' => today()->addDays(31)->toDateString(),
        ]);
        $notices = Notification::where('type', 'club.membership_ending_soon')->where('user_id', $member->id);
        foreach ([0, 1, 1] as $count) {
            $this->artisan('airmius:send-membership-billing-reminders')->assertSuccessful();
            $this->assertSame($count, $notices->count());
            $this->travel(1)->day();
        }
        $ending = $notices->sole()->created_at->copy()->addDays(30)->setTime(8, 5);
        $ended = Notification::where('type', 'club.membership_ended')->where('user_id', $member->id);
        $this->travelTo($ending->copy()->subDay());
        foreach ([0, 1, 1] as $count) {
            $this->artisan('airmius:process-membership-terminations')->assertSuccessful();
            $this->assertSame($count, $ended->count());
            $this->assertDatabaseHas('club_user', [
                'club_id' => $club->id, 'user_id' => $member->id, 'membership_status' => $count ? 'former' : 'active',
            ]);
            $this->travel(1)->day();
        }
    }

    public function test_dispatcher_and_worker_are_idle_before_and_after_a_real_automation(): void
    {
        config(['queue.default' => 'database']);
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'target_actor' => 'verein', 'is_active' => true,
        ]);
        $job = app(WorkAutomationJobService::class)->enqueue(
            $club, 'reminder', 'qa-run', $owner, null, [], ['title' => 'QA'], now()->addMinute()
        );
        foreach ([0, 1, 1] as $count) {
            $this->artisan('airmius:dispatch-work-automation-jobs')->assertSuccessful();
            $this->artisan('queue:work database --queue=work-automation --once --sleep=0 --tries=1 --timeout=60')->assertSuccessful();
            $this->assertDatabaseCount('jobs', 0);
            $this->assertSame($count, Notification::where('type', 'club.work_automation.reminder')
                ->where('user_id', $owner->id)->count());
            $this->travel(1)->minute();
        }
        $this->assertSame('completed', $job->refresh()->status);
    }

    public function test_recurring_fee_and_later_dunning_do_not_duplicate_or_advance_early(): void
    {
        [$owner, $member] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'target_actor' => 'verein', 'is_active' => true,
            'monthly_price_cents' => 2990, 'yearly_price_cents' => 29900, 'currency' => 'EUR',
        ]);
        $club->currentSubscription()->updateOrCreate([], [
            'subscription_plan_id' => $plan->id, 'status' => 'active', 'billing_interval' => 'monthly',
        ]);
        $due = Carbon::parse('2026-04-01 07:30:00');
        $club->users()->attach($member->id, [
            'role' => 'member', 'membership_status' => 'active', 'joined_on' => '2025-01-01',
            'contribution_amount' => 25, 'contribution_interval' => 'monthly',
            'contribution_next_invoice_on' => $due->toDateString(),
        ]);
        $generate = 'airmius:generate-recurring-contribution-invoices';
        $this->travelTo($due->copy()->subDay());
        $this->artisan($generate)->assertSuccessful();
        $this->assertDatabaseCount('invoices', 0);
        $this->travelTo($due);
        foreach ([1, 2] as $run) {
            $this->artisan($generate)->assertSuccessful();
            $invoice = Invoice::sole();
            $this->assertSame($member->id, $invoice->membership_user_id);
            $this->assertSame('25.00', $invoice->amount);
            $this->assertSame('2026-05-01', DB::table('club_user')
                ->where('user_id', $member->id)->where('club_id', $club->id)->value('contribution_next_invoice_on'));
        }
        ClubDunningRule::create([
            'club_id' => $club->id, 'name' => 'QA', 'created_by' => $owner->id, 'version' => 1,
            'is_active' => true, 'stages' => [['stage' => 1, 'days_after_due' => 7, 'channel' => 'email']],
        ]);
        $this->travelTo($invoice->due_date->copy()->addDays(6)->setTime(8, 10));
        foreach ([0, 1, 1] as $count) {
            $this->artisan('airmius:process-club-dunning')->assertSuccessful();
            $this->assertSame($count, ClubDunningEvent::where('invoice_id', $invoice->id)->count());
            $this->assertSame($count, Notification::where('type', 'invoice.reminder')->where('user_id', $member->id)->count());
            $this->travel(1)->day();
        }
    }

    public function test_subscription_cancellation_waits_for_the_cutoff_and_notifies_only_once(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::create([
            'slug' => 'qa', 'name' => 'Premium', 'target_actor' => 'sportler',
            'monthly_price_cents' => 900, 'yearly_price_cents' => 9000, 'currency' => 'EUR',
        ]);
        $this->travelTo(now()->setTime(8, 45));
        $subscription = UserSubscription::create([
            'user_id' => $user->id, 'subscription_plan_id' => $plan->id, 'status' => 'cancels_at_period_end',
            'cancel_at_period_end' => true, 'cancels_at' => now()->addDay(), 'cancelled_at' => now()->subMonth(),
            'cancellation_email_sent_at' => now()->subMonth(),
        ]);
        $deadline = $subscription->cancels_at->copy();
        $this->travelTo($deadline->copy()->subSecond());
        $this->artisan('airmius:process-subscription-lifecycle')->assertSuccessful();
        $this->assertSame('cancels_at_period_end', $subscription->refresh()->status);
        $this->travelTo($deadline);
        $this->artisan('airmius:process-subscription-lifecycle --dry-run')->assertSuccessful();
        $this->assertSame('cancels_at_period_end', $subscription->refresh()->status);
        foreach ([1, 2] as $run) {
            $this->artisan('airmius:process-subscription-lifecycle')->assertSuccessful();
            $this->assertSame('cancelled', $subscription->refresh()->status);
            $this->assertSame(1, Notification::where('type', 'subscription.ended')->where('user_id', $user->id)->count());
            $this->travel(1)->day();
        }
    }

    public function test_club_subscription_with_later_deadline_waits_for_the_next_run(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'target_actor' => 'verein', 'is_active' => true,
        ]);
        $this->travelTo(now()->setTime(8, 45));
        $subscription = ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => $plan->id, 'status' => 'cancels_at_period_end',
            'cancel_at_period_end' => true, 'cancels_at' => now()->addSecond(), 'cancelled_at' => now()->subMonth(),
            'cancellation_email_sent_at' => now()->subMonth(),
        ]);
        $this->artisan('airmius:process-subscription-lifecycle')->assertSuccessful();
        $this->assertSame('cancels_at_period_end', $subscription->refresh()->status);
        $this->travel(1)->day();
        $this->artisan('airmius:process-subscription-lifecycle')->assertSuccessful();
        $this->assertSame('cancelled', $subscription->refresh()->status);
        $this->assertFalse($subscription->cancel_at_period_end);
    }

    public function test_paid_deliveries_before_the_cancellation_date_keep_the_final_month_only(): void
    {
        $plan = OutfitSubscriptionPlan::create([
            'name' => 'Box', 'slug' => 'box', 'monthly_price_cents' => 1990,
            'currency' => 'EUR', 'items_per_box' => 2, 'branding_type' => 'none',
        ]);
        $end = today()->addMonth();
        $subscription = OutfitSubscription::create([
            'user_id' => User::factory()->create()->id, 'outfit_subscription_plan_id' => $plan->id,
            'status' => 'cancels_at_period_end', 'payment_status' => 'paid',
            'monthly_price_cents' => 1990, 'currency' => 'EUR', 'cancelled_at' => now(),
            'next_delivery_at' => today(), 'current_period_ends_at' => $end,
        ]);
        $this->travelTo(now()->setTime(8, 30));
        $this->artisan('airmius:prepare-outfit-deliveries')->assertSuccessful();
        $this->assertTrue($subscription->refresh()->next_delivery_at->equalTo($end));
        $this->assertTrue($subscription->current_period_ends_at->equalTo($end));
        $this->travel(1)->month();
        $this->artisan('airmius:prepare-outfit-deliveries')->assertSuccessful();
        $this->assertNull($subscription->refresh()->next_delivery_at);
        $this->assertSame(2, $subscription->deliveries()->count());
    }

    public function test_hourly_monitors_repeat_a_failure_until_the_window_closes(): void
    {
        $disk = Storage::fake('scheduler-monitor');
        $disk->put('operations.log', '['.now()->format('Y-m-d H:i:s').'] testing.ERROR: synthetic failure');
        config([
            'airmius_monitoring.errors.log_file_patterns' => [$disk->path('operations.log')],
            'airmius_monitoring.errors.require_external_monitoring_in_production' => false,
            'airmius_monitoring.webhooks.warn_missing_provider_secrets' => false,
            'airmius_monitoring.backup.enabled' => false,
            'airmius_monitoring.mobile_push.enabled' => false,
        ]);
        $event = LearningSecurityEvent::create(['type' => 'qa', 'severity' => 'critical']);
        $start = now();
        foreach ([0, 23, 24, 25, 26] as $hours) {
            $this->travelTo($start->copy()->addHours($hours));
            $exit = $hours <= 24 ? 1 : 0;
            $this->artisan('airmius:monitor-learning-health')->assertExitCode($exit);
            $this->artisan('airmius:monitor-operations', ['--hours' => 24])->assertExitCode($exit);
            $this->assertModelExists($event);
        }
    }

    public function test_scheduled_communication_sends_once_when_due(): void
    {
        [$admin, $recipient] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $admin->id]);
        $club->users()->attach($recipient->id, ['role' => 'member']);
        $delivery = MailDelivery::create([
            'dedupe_key' => 'qa-scheduled', 'mail_type' => 'communication.scheduled', 'club_id' => $club->id,
            'status' => 'scheduled', 'template_key' => 'custom', 'subject' => 'QA', 'body' => 'QA',
            'primary_category' => 'system', 'context' => ['recipient_ids' => [$recipient->id]],
            'scheduled_at' => now()->addMinute(), 'timezone' => 'UTC', 'created_by' => $admin->id,
        ]);
        $command = 'airmius:send-scheduled-communications --limit=250';
        $this->artisan($command)->assertSuccessful();
        Notices::assertNothingSent();
        $this->assertSame('scheduled', $delivery->refresh()->status);
        $this->travel(1)->minute();
        foreach ([1, 2] as $run) {
            $this->artisan($command)->assertSuccessful();
            $this->assertSame('sent', $delivery->refresh()->status);
            Notices::assertSentToTimes($recipient, ScheduledCommunicationMail::class, 1);
            $this->travel(1)->minute();
        }
    }

    public function test_sport_sync_only_imports_connected_accounts_and_merges_a_second_delivery(): void
    {
        $this->travelTo(now()->setTime(6, 0));
        $user = User::factory()->create();
        $account = ConnectedSportAccount::create([
            'user_id' => $user->id, 'provider' => 'strava', 'status' => 'disconnected',
            'display_name' => 'QA', 'provider_user_id' => 'qa-id', 'access_token' => 'synthetic-only',
            'token_expires_at' => now()->addDays(3), 'last_synced_at' => now()->subDay(),
        ]);
        $activity = [['id' => 37, 'name' => 'QA', 'type' => 'Run', 'start_date' => now()->subHour()->toIso8601String()]];
        Http::fake(['https://www.strava.com/api/v3/athlete/activities*' => Http::response($activity)]);
        $command = 'airmius:sync-sport-integrations';
        $this->artisan($command)->assertSuccessful();
        Http::assertNothingSent();
        $account->update(['status' => 'connected']);
        foreach ([1, 2] as $run) {
            $this->travel(12)->hours();
            $this->artisan($command)->assertSuccessful();
            Http::assertSentCount($run);
            $this->assertSame($user->id, ConnectedSportActivity::sole()->user_id);
            $this->assertTrue($account->refresh()->last_synced_at->equalTo(now()));
        }
    }

    public function test_ai_expiration_window_creates_one_local_admin_notice_for_the_day(): void
    {
        $admin = User::factory()->create();
        Permission::findOrCreate('system.manage', 'web');
        $admin->givePermissionTo('system.manage');
        User::factory()->create();
        config([
            'airmius_ai.primary_provider' => 'qa',
            'airmius_ai.fallback_provider' => null,
            'airmius_ai.features' => [],
        ]);
        // The status service reads time() directly. Keep each sample well away from rounding boundaries.
        foreach ([[8, 0], [6, 1], [6, 1]] as [$days, $count]) {
            $payload = base64_encode(json_encode(['exp' => time() + $days * 86400], JSON_THROW_ON_ERROR));
            config(['airmius_ai.providers' => ['qa' => ['api_key' => 'qa.'.$payload.'.test', 'model' => 'local']]]);
            $this->artisan('airmius:check-ai-provider-tokens')->assertSuccessful();
            $this->assertSame($count, Notification::count());
        }
        $this->assertSame($admin->id, Notification::sole()->user_id);
        $this->assertSame('admin.ai_token.expiring', Notification::sole()->type);
        Http::assertNothingSent();
    }

    public function test_sport_matching_sends_at_twenty_four_and_two_hours_only_once_each(): void
    {
        $user = User::factory()->create();
        $sport = Sport::create(['name' => 'Lauf', 'slug' => 'qa-run', 'category' => 'endurance', 'is_active' => true]);
        $start = now()->addDay()->addMinutes(5);
        $matching = SportMatching::create([
            'user_id' => $user->id, 'sport_id' => $sport->id, 'mode' => 'partner', 'title' => 'Lauf',
            'city' => 'Bonn', 'country_code' => 'DE', 'radius_km' => 10, 'starts_at' => $start,
            'participants_needed' => 1, 'skill_level' => 'recreational', 'status' => 'matched',
        ]);
        SportMatchingAttendance::create([
            'sport_matching_id' => $matching->id, 'user_id' => $user->id, 'status' => 'pending',
        ]);
        foreach ([1445 => [], 1440 => ['24h'], 125 => ['24h'], 120 => ['24h', '2h'], 115 => ['24h', '2h']] as $minutes => $expected) {
            $this->travelTo($start->copy()->subMinutes($minutes));
            $this->artisan('airmius:send-sport-matching-reminders')->assertSuccessful();
            $this->assertSame($expected, Notification::where('type', 'sport_matching.reminder')
                ->where('user_id', $user->id)->orderBy('id')->get()->pluck('data.reminder')->all());
        }
    }
}
