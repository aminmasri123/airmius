<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubAnnouncement;
use App\Models\Conversation;
use App\Models\MailDelivery;
use App\Models\Message;
use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\Notification;
use App\Models\OutfitSubscription;
use App\Models\OutfitSubscriptionPlan;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\InactiveAccountNotice;
use App\Notifications\OutfitPaymentReminder;
use App\Notifications\SubscriptionInvoiceReminder;
use App\Services\ClubMemberRemovalService;
use App\Services\MobilePushDeliveryService;
use App\Support\TransactionalMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as Notices;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SchedulerDueEffectsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null', 'queue.default' => 'sync', 'mail.default' => 'array']);
        Http::preventStrayRequests();
        Mail::fake();
        Notices::fake();
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00'));
    }

    private function runScheduled(string $command): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            fn ($event) => str_ends_with((string) $event->command, ' '.$command)
        );
        $this->assertNotNull($event, 'Missing scheduler registration: '.$command);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->isDue($this->app), $command.' at '.now());
        $this->artisan($command)->assertSuccessful();
    }

    public function test_local_scheduler_inventory_resolves_commands_and_worker_slots_without_starting_them(): void
    {
        $commands = Artisan::all();
        $fixed = [];
        $slots = [];
        $callbacks = [];
        foreach (app(Schedule::class)->events() as $event) {
            if ($event->command === null) {
                $callbacks[] = $event->description;

                continue;
            }
            $this->assertSame(1, preg_match('/\s(airmius:[\w-]+|queue:work)\s*(.*)$/', $event->command, $parts));
            $this->assertArrayHasKey($parts[1], $commands);
            if ($parts[1] === 'airmius:training-ai-worker') {
                $slots[] = explode(' ', $parts[2])[0];
            } else {
                $fixed[] = $parts[1];
            }
        }
        $this->assertCount(38, array_unique($fixed));
        $expected = config('queue.connections.training_ai.split_queues')
            ? ['short-1', 'short-2', 'long'] : ['shared-1', 'shared-2', 'shared-3'];
        $this->assertEqualsCanonicalizing(config('queue.connections.training_ai.scheduler_workers') ? $expected : [], $slots);
        $this->assertContains('prune-training-ai-generations', $callbacks);
    }

    public function test_announcement_is_published_once_to_current_members_only(): void
    {
        [$owner, $member, $former] = User::factory()->count(3)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach([$member->id, $former->id], ['role' => 'member', 'membership_status' => 'active']);
        $notice = ClubAnnouncement::create([
            'club_id' => $club->id, 'user_id' => $owner->id, 'title' => 'Termin', 'body' => 'Training',
            'audience_type' => 'all_members', 'workflow_status' => 'published', 'published_at' => now()->addMinute(),
        ]);
        $command = 'airmius:publish-club-announcements';
        $this->runScheduled($command);
        $this->assertNull($notice->refresh()->notified_at);
        $this->assertDatabaseMissing('notifications', ['type' => 'club.announcement']);
        $club->users()->detach($former->id);
        $this->travel(1)->minute();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            $this->assertNotNull($notice->refresh()->notified_at);
            $sent = Notification::where('type', 'club.announcement')->sole();
            $this->assertSame($member->id, $sent->user_id);
            $this->assertSame($notice->id, $sent->data['announcement_id']);
        }
    }

    public function test_membership_deadline_only_completes_the_affected_club_once(): void
    {
        [$owner, $member] = User::factory()->count(2)->create();
        [$club, $other] = Club::factory()->count(2)->create(['owner_id' => $owner->id]);
        foreach ([$club, $other] as $group) {
            $group->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        }
        $removal = app(ClubMemberRemovalService::class)->request($club, $member, $owner, 'QA');
        $command = 'airmius:process-member-removals';
        $this->travelTo($removal->expires_at->copy()->subMinute());
        $this->runScheduled($command);
        $this->assertSame('pending', $removal->refresh()->status);
        $this->assertTrue($club->users()->whereKey($member)->exists());
        $this->travel(1)->minute();
        $completed = now();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            $this->assertSame('completed', $removal->refresh()->status);
            $this->assertTrue($removal->completed_at->equalTo($completed));
            $this->assertFalse($club->users()->whereKey($member)->exists());
            $this->assertTrue($other->users()->whereKey($member)->exists());
            $this->assertSame(1, Notification::where('type', 'club.member_removed')->where('user_id', $member->id)->count());
            $this->travel(1)->minute();
        }
    }

    public function test_scheduled_chat_generates_only_one_recipient_receipt(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create();
        $chat = Conversation::create(['type' => 'direct']);
        $chat->users()->attach([$sender->id, $recipient->id]);
        $message = Message::create([
            'conversation_id' => $chat->id, 'sender_id' => $sender->id,
            'message' => 'Termin', 'status' => 'scheduled', 'scheduled_at' => now()->addMinute(),
        ]);
        $command = 'airmius:send-scheduled-chat-messages --limit=250';
        $this->runScheduled($command);
        $this->assertSame('scheduled', $message->refresh()->status);
        $this->assertFalse($message->receipts()->exists());
        $this->travel(1)->minute();
        $published = now();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            $this->assertSame('sent', $message->refresh()->status);
            $this->assertTrue($message->created_at->equalTo($published));
            $this->assertSame($recipient->id, $message->receipts()->sole()->user_id);
            $this->travel(1)->minute();
        }
    }

    public function test_subscription_reminder_only_on_day_after_due_date_and_not_for_paid_invoices(): void
    {
        $user = User::factory()->create();
        $plan = SubscriptionPlan::create([
            'slug' => 'qa', 'name' => 'Premium', 'target_actor' => 'sportler',
            'monthly_price_cents' => 900, 'yearly_price_cents' => 9000, 'currency' => 'EUR',
        ]);
        $this->travelTo(now()->setTime(8, 15));
        $invoice = SubscriptionInvoice::create([
            'user_id' => $user->id, 'subscription_plan_id' => $plan->id, 'number' => 'TEST-1',
            'amount_cents' => 900, 'currency' => 'EUR', 'status' => 'open', 'title' => 'Premium', 'due_at' => today(),
        ]);
        $paid = $invoice->replicate()->fill(['number' => 'TEST-2', 'status' => 'paid']);
        $paid->save();
        $command = 'airmius:send-subscription-invoice-emails';
        $this->runScheduled($command);
        Notices::assertNothingSent();
        $this->assertSame('open', $invoice->refresh()->status);
        $this->travel(1)->day();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            Notices::assertSentToTimes($user, SubscriptionInvoiceReminder::class, 1);
            $this->assertSame('overdue', $invoice->refresh()->status);
            $this->assertEquals(1, $invoice->reminder_count);
            $this->assertNull($paid->refresh()->reminder_email_sent_at);
            $this->assertSame($invoice->id, Notification::where('type', 'subscription.invoice.reminder')->sole()->data['subscription_invoice_id']);
            $this->travel(1)->day();
        }
    }

    public function test_outfit_reminder_preserves_its_three_day_interval(): void
    {
        $this->travelTo(now()->setTime(9, 0));
        $user = User::factory()->create();
        $plan = OutfitSubscriptionPlan::create([
            'name' => 'Box', 'slug' => 'box', 'monthly_price_cents' => 1990,
            'currency' => 'EUR', 'items_per_box' => 2, 'branding_type' => 'club_logo',
        ]);
        $subscription = OutfitSubscription::create([
            'user_id' => $user->id, 'outfit_subscription_plan_id' => $plan->id, 'status' => 'pending_payment',
            'payment_status' => 'pending', 'monthly_price_cents' => 1990, 'currency' => 'EUR',
        ]);
        foreach ([2 => 0, 3 => 1, 4 => 1, 6 => 2] as $days => $count) {
            $this->travelTo($subscription->created_at->copy()->addDays($days));
            $this->runScheduled('airmius:send-outfit-payment-reminders');
            $this->assertSame($count, (int) $subscription->refresh()->payment_reminders_sent);
            Notices::assertSentToTimes($user, OutfitPaymentReminder::class, $count);
        }
    }

    public function test_inactivity_warnings_sent_only_once_per_stage_without_account_deletion(): void
    {
        $login = now()->setTime(3, 30);
        $user = User::factory()->create(['last_login_at' => $login, 'privacy_status' => 'active']);
        foreach ([11 => 0, 12 => 1, 13 => 1, 18 => 2, 19 => 2, 24 => 3, 25 => 3] as $months => $count) {
            $this->travelTo($login->copy()->addMonths($months));
            $this->runScheduled('airmius:process-inactive-accounts');
            $this->assertSame($count, MailDelivery::where('recipient_id', $user->id)->count());
        }
        $this->assertSame('scheduled_for_anonymization', $user->refresh()->privacy_status);
        $this->assertSame('private', $user->profile_visibility);
        $this->assertTrue($user->deletion_scheduled_at->equalTo($login->copy()->addMonths(36)));
    }

    public static function warningStages(): array
    {
        return [
            'first' => [12, 'inactivity_first_warning_sent_at'],
            'second' => [18, 'inactivity_second_warning_sent_at'],
        ];
    }

    #[DataProvider('warningStages')]
    public function test_failed_inactivity_notice_keeps_the_warning_due_for_the_next_run(int $months, string $column): void
    {
        $this->travelTo(now()->setTime(3, 30));
        $user = User::factory()->create(['last_login_at' => now()->subMonths($months), 'privacy_status' => 'active']);
        $command = 'airmius:process-inactive-accounts';
        $this->artisan($command, ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($user->refresh()->{$column});
        $this->assertDatabaseCount('mail_deliveries', 0);
        Notices::assertNothingSent();
        $this->mock(TransactionalMail::class)->shouldReceive('notifyWithFallback')->once()->andReturn(false);
        $this->runScheduled($command);
        $this->assertNull($user->refresh()->{$column});
        $this->assertSame('active', $user->privacy_status);
        $this->app->forgetInstance(TransactionalMail::class);
        $this->travel(1)->day();
        $this->runScheduled($command);
        $this->assertTrue($user->refresh()->{$column}->equalTo(now()));
        $this->runScheduled($command);
        Notices::assertSentToTimes($user, InactiveAccountNotice::class, 1);
    }

    public function test_mail_retry_sends_once_and_skips_an_address_changed_after_queueing(): void
    {
        $users = User::factory()->count(2)->create();
        $create = fn (User $user) => MailDelivery::create([
            'recipient_id' => $user->id, 'recipient_email' => $user->email, 'primary_category' => 'system',
            'dedupe_key' => 'qa-'.$user->id, 'mail_type' => 'inactive_account.first',
            'status' => 'queued', 'queued_at' => now(), 'next_attempt_at' => now()->addMinute(),
        ]);
        [$valid, $stale] = $users->map($create);
        $users[1]->update(['email' => 'other@example.test']);
        $command = 'airmius:mail-delivery-dispatch --limit=500';
        $this->runScheduled($command);
        $this->assertSame('queued', $valid->refresh()->status);
        $this->assertSame('queued', $stale->refresh()->status);
        Notices::assertNothingSent();
        $this->travel(1)->minute();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            Notices::assertSentToTimes($users[0], InactiveAccountNotice::class, 1);
            Notices::assertNotSentTo($users[1], InactiveAccountNotice::class);
            $this->assertSame('sent', $valid->refresh()->status);
            $this->assertEquals(1, $valid->attempts);
            $this->assertSame('skipped', $stale->refresh()->status);
        }
    }

    public function test_push_retry_rechecks_device_revocation_at_the_deadline(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id, 'type' => 'event.reminder', 'data' => ['title' => 'Training', 'event_id' => 42],
        ]);
        $device = MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id, 'device_id' => 'qa', 'platform' => 'android', 'provider' => 'fcm',
            'token' => 'qa-only', 'token_hash' => hash('sha256', 'qa-only'),
            'channels' => ['event_reminders'], 'permissions' => ['notifications' => true],
        ]);
        app(MobilePushDeliveryService::class)->queueForNotification($notification);
        $delivery = MobilePushDelivery::sole();
        $delivery->update(['next_attempt_at' => now()->addMinute()]);
        $device->update(['disabled_at' => now()]);
        $command = 'airmius:mobile-push-dispatch --limit=500';
        $this->runScheduled($command);
        $this->assertSame('queued', $delivery->refresh()->status);
        $this->travel(1)->minute();
        foreach ([1, 2] as $run) {
            $this->runScheduled($command);
            $this->assertSame('skipped', $delivery->refresh()->status);
            $this->assertSame('device_disabled_or_missing', $delivery->error);
            $this->assertNull($delivery->sent_at);
            Http::assertNothingSent();
        }
    }
}
