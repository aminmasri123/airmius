<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\ClubFinanceEntry;
use App\Models\ClubGovernanceAssignment;
use App\Models\ClubGovernanceBody;
use App\Models\ClubPolicyDocument;
use App\Models\ClubSubscription;
use App\Models\ClubTask;
use App\Models\Event;
use App\Models\File;
use App\Models\Post;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\Team;
use App\Models\User;
use App\Notifications\ClubDeletionChanged;
use App\Notifications\ClubDeletionCodeRequested;
use App\Services\ClubDeletionService;
use App\Services\ClubService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ClubDeletionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        config(['filesystems.uploads_disk' => 'public']);
        $this->travelTo(now()->startOfSecond());
    }

    private function ownedClub(): Club
    {
        $owner = User::factory()->create(['language' => 'de']);
        Sanctum::actingAs($owner);

        return Club::factory()->create(['owner_id' => $owner->id]);
    }

    private function requestDeletion(Club $club)
    {
        Cache::put("club_deletion_code:{$club->id}:{$club->owner_id}", Hash::make('123456'), now()->addMinutes(15));

        return $this->deleteJson('/api/v1/clubs/'.$club->id, [
            'confirmation' => 'Ja, ich bin mir sicher', 'code' => '123456',
        ]);
    }

    public function test_confirmation_is_required_and_only_owner_can_request_or_cancel(): void
    {
        $club = $this->ownedClub();
        $this->deleteJson('/api/v1/clubs/'.$club->id)->assertUnprocessable();
        $this->deleteJson('/api/v1/clubs/'.$club->id, ['confirmation' => 'delete', 'code' => '123456'])->assertUnprocessable();
        $manager = User::factory()->create();
        $club->users()->attach($manager, ['role' => 'admin', 'roles' => ['admin']]);
        Sanctum::actingAs($manager);
        $this->requestDeletion($club)->assertForbidden();
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertForbidden();
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')->assertForbidden();
        $this->assertNull($club->fresh()->deletion_scheduled_at);
    }

    public function test_missing_or_wrong_confirmation_does_not_consume_the_code_and_expired_code_is_denied(): void
    {
        $club = $this->ownedClub();
        $path = route('auth.clubs.deletion.request', $club);
        $this->actingAs($club->owner)->postJson(route('auth.clubs.deletion.code', $club), ['identity' => 'password'])->assertOk();
        $code = Notification::sent($club->owner, ClubDeletionCodeRequested::class)->first()->code;
        foreach (['', 'Ja, ich bin mir sicher!'] as $confirmation) {
            $this->postJson($path, compact('code', 'confirmation'))->assertUnprocessable()
                ->assertJsonValidationErrors('confirmation');
        }
        $this->assertNull($club->fresh()->deletion_requested_at);
        $this->assertTrue(Cache::has("club_deletion_code:{$club->id}:{$club->owner_id}"));
        $this->travel(16)->minutes();
        $this->postJson($path, ['code' => $code, 'confirmation' => 'Ja, ich bin mir sicher'])->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertNull($club->fresh()->deletion_scheduled_at);
        Notification::assertNotSentTo($club->owner, ClubDeletionChanged::class);
    }

    public function test_password_email_code_and_replay_protection(): void
    {
        $club = $this->ownedClub();
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-code', ['identity' => 'wrong'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-code', ['identity' => 'password'])
            ->assertOk();
        Notification::assertSentTo($club->owner, ClubDeletionCodeRequested::class);
        $code = Notification::sent($club->owner, ClubDeletionCodeRequested::class)->first()->code;
        $this->deleteJson('/api/v1/clubs/'.$club->id, [
            'confirmation' => __('club_deletion.confirmation'), 'code' => '000000',
        ])->assertUnprocessable();
        $this->deleteJson('/api/v1/clubs/'.$club->id, [
            'confirmation' => __('club_deletion.confirmation'), 'code' => $code,
        ])->assertAccepted();
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk();
        $this->deleteJson('/api/v1/clubs/'.$club->id, [
            'confirmation' => __('club_deletion.confirmation'), 'code' => $code,
        ])->assertUnprocessable();
    }

    public function test_code_requests_do_not_block_the_immediate_financial_export(): void
    {
        $club = $this->ownedClub();
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Mitgliedsbeitrag',
            'amount' => 25, 'account' => 'cash',
        ]);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-code', ['identity' => 'password'])->assertOk();
        }
        $code = Notification::sent($club->owner, ClubDeletionCodeRequested::class)->last()->code;
        $this->deleteJson('/api/v1/clubs/'.$club->id, [
            'confirmation' => __('club_deletion.confirmation'), 'code' => $code,
        ])->assertAccepted();

        $this->get('/api/v1/clubs/'.$club->id.'/deletion-financial-export')->assertOk();
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-code', ['identity' => 'password'])->assertStatus(429);
    }

    public function test_mail_transport_failure_is_reported_without_replacing_the_previous_code(): void
    {
        $club = $this->ownedClub();
        $key = "club_deletion_code:{$club->id}:{$club->owner_id}";
        $previous = Hash::make('123456');
        Cache::put($key, $previous, now()->addMinutes(15));
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Test mail transport unavailable.'));

        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-code', ['identity' => 'password'], ['X-Locale' => 'de'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Der Bestätigungscode konnte gerade nicht per E-Mail versendet werden. Bitte versuche es später erneut.');

        $this->assertSame($previous, Cache::get($key));
        $this->assertNull($club->fresh()->deletion_requested_at);
    }

    public function test_legacy_review_endpoint_returns_status_without_creating_a_support_ticket(): void
    {
        $club = $this->ownedClub();
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Mitgliedsbeitrag',
            'amount' => 25, 'account' => 'cash',
        ]);
        $url = '/api/v1/clubs/'.$club->id.'/deletion-review';

        $this->postJson($url)->assertOk()
            ->assertJsonPath('data.review_status', 'export_required')
            ->assertJsonPath('data.requested_at', null);
        $this->assertNull($club->fresh()->deletion_scheduled_at);

        $manager = User::factory()->create();
        $club->users()->attach($manager, ['role' => 'admin', 'roles' => ['admin']]);
        Sanctum::actingAs($manager);
        $this->postJson($url)->assertForbidden();
        $this->assertFalse(SupportTicket::query()->where('report_source', 'club_deletion_review')->exists());
    }

    public function test_financial_club_requires_a_current_export_and_archive_confirmation_before_automatic_purge(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $club = $this->ownedClub();
        $other = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $entry = ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Fee', 'amount' => 25, 'account' => 'cash',
        ]);
        $foreign = ClubFinanceEntry::create([
            'club_id' => $other->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Other fee', 'amount' => 20, 'account' => 'cash',
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'club_id' => $club->id, 'number' => 'TEST-CLUB-1', 'amount' => 25, 'due_date' => now(),
        ]);
        $batchId = DB::table('club_sepa_batches')->insertGetId([
            'club_id' => $club->id, 'reference' => 'TEST-SEPA-1',
            'collection_date' => today(), 'notice_days' => 14, 'creditor_snapshot' => '{}',
        ]);
        $itemId = DB::table('club_sepa_batch_items')->insertGetId([
            'club_sepa_batch_id' => $batchId, 'invoice_id' => $invoiceId,
            'amount_cents' => 2500, 'debtor_snapshot' => '{}',
        ]);
        $noticeId = DB::table('club_sepa_notices')->insertGetId([
            'club_sepa_batch_id' => $batchId, 'club_sepa_batch_item_id' => $itemId, 'content' => 'Notice',
        ]);
        DB::table('club_sepa_notice_provider_events')->insert([
            'club_sepa_notice_id' => $noticeId, 'provider' => 'test',
            'event_key' => 'TEST-SEPA-EVENT-1', 'event_type' => 'delivered', 'occurred_at' => now(),
        ]);
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $platformInvoice = SubscriptionInvoice::create([
            'user_id' => $club->owner_id, 'club_id' => $club->id,
            'subscription_plan_id' => $plan->id,
            'number' => 'PLATFORM-1', 'title' => 'Airmius Starter',
            'amount_cents' => 900, 'currency' => 'EUR', 'status' => 'paid', 'issued_at' => now(),
        ]);
        $this->requestDeletion($club)->assertAccepted()
            ->assertJsonPath('data.review_status', 'export_required')
            ->assertJsonPath('data.scheduled_at', null);
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-archive-confirmation', ['archive_confirmed' => true])
            ->assertUnprocessable();
        $this->travel(30)->days();
        $service = app(ClubDeletionService::class);
        $service->process($club->id);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);

        $this->get('/api/v1/clubs/'.$club->id.'/deletion-financial-export')->assertOk();
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertJsonPath('data.review_status', 'archive_required');
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-archive-confirmation', ['archive_confirmed' => true])
            ->assertOk()->assertJsonPath('data.review_status', 'passed');
        $service->process($club->id);
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertJsonPath('data.scheduled_at', now()->addDays(7)->toIso8601String());
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->assertFalse(SupportTicket::query()->where('report_source', 'club_deletion_review')->exists());

        $this->travel(7)->days();
        $service->process($club->id);
        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('club_finance_entries', ['id' => $entry->id]);
        $this->assertDatabaseMissing('club_sepa_batches', ['id' => $batchId]);
        $this->assertDatabaseMissing('club_sepa_batch_items', ['id' => $itemId]);
        $this->assertDatabaseMissing('club_sepa_notices', ['id' => $noticeId]);
        $this->assertDatabaseMissing('invoices', ['id' => $invoiceId]);
        $this->assertDatabaseHas('subscription_invoices', ['id' => $platformInvoice->id, 'club_id' => null]);
        $this->assertSame($club->name, $platformInvoice->fresh()->recipient_snapshot['club_name']);
        $this->assertDatabaseHas('club_finance_entries', ['id' => $foreign->id]);
        $this->assertDatabaseHas('users', ['id' => $club->owner_id]);
        $this->assertDatabaseHas('club_deletion_financial_reviews', [
            'club_id' => null, 'club_id_snapshot' => $club->id, 'approved_by' => null,
        ]);
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array('club_id', Schema::getColumnListing($table), true)) {
                $this->assertFalse(DB::table($table)->where('club_id', $club->id)->exists(), $table.' still references the deleted club');
            }
        }
    }

    public function test_legacy_airmius_invoice_keeps_club_recipient_after_club_deletion(): void
    {
        $club = $this->ownedClub();
        $owner = User::findOrFail($club->owner_id);
        $plan = SubscriptionPlan::query()->where('slug', 'starter')->firstOrFail();
        $legacyInvoice = SubscriptionInvoice::create([
            'user_id' => $owner->id, 'club_id' => $club->id,
            'subscription_plan_id' => $plan->id,
            'number' => 'PLATFORM-LEGACY-1', 'title' => 'Airmius Starter',
            'amount_cents' => 900, 'currency' => 'EUR', 'status' => 'paid', 'issued_at' => now(),
        ]);
        DB::table('subscription_invoices')->where('id', $legacyInvoice->id)->update(['recipient_snapshot' => null]);
        $partialInvoice = SubscriptionInvoice::create([
            'user_id' => $owner->id, 'club_id' => $club->id,
            'subscription_plan_id' => $plan->id,
            'number' => 'PLATFORM-LEGACY-2', 'title' => 'Airmius Starter',
            'amount_cents' => 900, 'currency' => 'EUR', 'status' => 'paid', 'issued_at' => now(),
        ]);
        $partialInvoice->update(['recipient_snapshot' => [
            'name' => 'Historischer Empfänger', 'email' => 'historic@example.test',
        ]]);

        $this->requestDeletion($club)->assertAccepted();
        $this->travel(30)->days();
        app(ClubDeletionService::class)->process($club->id);

        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseHas('subscription_invoices', ['id' => $legacyInvoice->id, 'club_id' => null]);
        $snapshot = $legacyInvoice->fresh()->recipient_snapshot;
        $this->assertSame($club->name, $snapshot['club_name']);
        $this->assertSame($owner->name, $snapshot['name']);
        $this->assertSame($owner->email, $snapshot['email']);
        $partialSnapshot = $partialInvoice->fresh()->recipient_snapshot;
        $this->assertSame($club->name, $partialSnapshot['club_name']);
        $this->assertSame('Historischer Empfänger', $partialSnapshot['name']);
        $this->assertSame('historic@example.test', $partialSnapshot['email']);
    }

    public function test_financial_review_is_invalidated_when_a_new_record_is_added(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $club = $this->ownedClub();
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Fee', 'amount' => 25, 'account' => 'cash',
        ]);
        $this->get('/api/v1/clubs/'.$club->id.'/deletion-financial-export')->assertOk();
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-archive-confirmation', ['archive_confirmed' => true])->assertOk();
        $this->requestDeletion($club)->assertAccepted()->assertJsonPath('data.review_status', 'passed');
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'expense',
            'category' => 'other', 'title' => 'Late expense', 'amount' => 5, 'account' => 'cash',
        ]);
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertJsonPath('data.review_status', 'export_required')
            ->assertJsonPath('data.financial_exported_at', null)
            ->assertJsonPath('data.scheduled_at', null);
        $this->travel(30)->days();
        app(ClubDeletionService::class)->process($club->id);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->assertNotNull(app(ClubDeletionService::class)->blocker($club));
    }

    public function test_cancellation_revokes_the_archive_confirmation_for_future_requests(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $club = $this->ownedClub();
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Fee', 'amount' => 25, 'account' => 'cash',
        ]);
        $this->get('/api/v1/clubs/'.$club->id.'/deletion-financial-export')->assertOk();
        $this->postJson('/api/v1/clubs/'.$club->id.'/deletion-archive-confirmation', ['archive_confirmed' => true])->assertOk();
        $this->requestDeletion($club)->assertAccepted();
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk()
            ->assertJsonPath('data.financial_revoked_at', now()->toIso8601String())
            ->assertJsonPath('data.can_request', true)
            ->assertJsonPath('data.review_status', 'export_required');
        $this->requestDeletion($club)->assertAccepted()->assertJsonPath('data.scheduled_at', null);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
    }

    public function test_web_settings_request_uses_the_same_owner_and_code_checks(): void
    {
        $owner = User::factory()->create(['language' => 'de']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $stranger = User::factory()->create();
        Sanctum::actingAs($stranger);
        $this->postJson(route('auth.clubs.deletion.request', $club), [
            'confirmation' => 'Ja, ich bin mir sicher', 'code' => '123456',
        ])->assertForbidden();

        Cache::put("club_deletion_code:{$club->id}:{$owner->id}", Hash::make('123456'), now()->addMinutes(15));
        Sanctum::actingAs($owner);
        $this->postJson(route('auth.clubs.deletion.request', $club), [
            'confirmation' => 'Ja, ich bin mir sicher', 'code' => '123456',
        ])->assertAccepted()->assertJsonPath('data.grace_days', 30);
        $this->assertNotNull($club->fresh()->deletion_scheduled_at);
    }

    public function test_notice_requires_a_current_board_and_membership_in_the_same_club(): void
    {
        $club = $this->ownedClub();
        $other = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $current = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Vorstand', 'starts_on' => today(), 'ends_on' => today()]);
        $former = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Alt', 'ends_on' => today()->subDay()]);
        $future = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Neu', 'starts_on' => today()->addDay()]);
        $foreign = ClubGovernanceBody::create(['club_id' => $other->id, 'type' => 'board', 'name' => 'Fremd']);
        $denied = [];
        foreach ([$former, $future, $foreign, $current] as $body) {
            $user = User::factory()->create();
            $club->users()->attach($user, ['role' => 'member', 'membership_status' => $body === $current ? 'inactive' : 'active']);
            ClubGovernanceAssignment::create([
                'club_id' => $club->id, 'club_governance_body_id' => $body->id,
                'user_id' => $user->id, 'position_title' => 'Vorsitz',
            ]);
            $denied[] = $user;
        }
        foreach ([[$club, 'active', 'board'], [$other, 'active', 'foreign'], [$club, 'inactive', 'former']] as [$home, $status, $name]) {
            $external = ClubExternalMember::create([
                'club_id' => $home->id, 'name' => $name, 'email' => $name.'@airmius.test', 'membership_status' => $status,
            ]);
            ClubGovernanceAssignment::create([
                'club_id' => $club->id, 'club_governance_body_id' => $current->id,
                'club_external_member_id' => $external->id, 'position_title' => 'Beisitz',
            ]);
        }
        $this->requestDeletion($club)->assertAccepted();
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk();
        Notification::assertNotSentTo($denied, ClubDeletionChanged::class);
        Notification::assertSentToTimes($club->owner, ClubDeletionChanged::class, 2);
        Notification::assertSentOnDemandTimes(ClubDeletionChanged::class, 2);
        foreach (['requested', 'cancelled'] as $event) {
            Notification::assertSentOnDemand(ClubDeletionChanged::class, fn ($notice, $channels, $recipient) =>
                $notice->event === $event && $recipient->routes['mail'] === 'board@airmius.test');
        }
    }

    public function test_pending_request_cannot_issue_or_leave_a_code_for_a_later_request(): void
    {
        $club = $this->ownedClub();
        $path = '/api/v1/clubs/'.$club->id;
        $this->requestDeletion($club)->assertAccepted();
        $this->postJson($path.'/deletion-code', ['identity' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('identity');
        Notification::assertNotSentTo($club->owner, ClubDeletionCodeRequested::class);
        // A challenge cached by an older client during the pending request must expire on cancellation.
        Cache::put("club_deletion_code:{$club->id}:{$club->owner_id}", Hash::make('123456'), now()->addMinutes(15));
        $this->deleteJson($path.'/deletion')->assertOk();
        $this->deleteJson($path, ['confirmation' => 'Ja, ich bin mir sicher', 'code' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertNull($club->fresh()->deletion_requested_at);
    }

    public function test_pending_club_overview_matches_the_owner_status_during_and_after_a_payment_block(): void
    {
        $club = $this->ownedClub();
        $path = '/api/v1/clubs/'.$club->id;
        $plan = SubscriptionPlan::create(['slug' => 'test-plan', 'name' => 'Plan']);
        $subscription = ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => $plan->id, 'provider_subscription_id' => 'sub_test', 'status' => 'active',
        ]);
        $request = $this->requestDeletion($club)->assertAccepted()->assertJsonPath('data.blocked', true);
        $this->getJson($path)->assertOk()->assertJsonPath('data.deletion_scheduled_at', null)
            ->assertJsonPath('data.deletion_requested_at', $request->json('data.requested_at'));
        $request->assertJsonPath('message', __('club_deletion.requested_pending_title'));
        $this->travel(32)->days();
        $service = app(ClubDeletionService::class);
        $service->process($club->id);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $subscription->update(['status' => 'cancelled']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.deletion_scheduled_at', null);
        $service->process($club->id);
        $due = now()->addDays(7)->toIso8601String();
        $this->getJson($path.'/deletion')->assertOk()->assertJsonPath('data.scheduled_at', $due);
        $this->getJson($path)->assertOk()->assertJsonPath('data.deletion_scheduled_at', $due);
        $this->deleteJson($path.'/deletion')->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.deletion_requested_at', null)
            ->assertJsonPath('data.deletion_scheduled_at', null);
    }

    public function test_request_notifies_owner_and_board_and_retry_does_not_extend_deadline(): void
    {
        $club = $this->ownedClub();
        $president = User::factory()->create();
        $club->users()->attach($president, ['role' => 'member', 'membership_status' => 'active']);
        $board = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Vorstand']);
        ClubGovernanceAssignment::create([
            'club_id' => $club->id, 'club_governance_body_id' => $board->id,
            'user_id' => $president->id, 'position_title' => 'Präsident',
        ]);
        $due = now()->addDays(30)->toIso8601String();
        $this->requestDeletion($club)->assertStatus(202)->assertJsonPath('data.scheduled_at', $due);
        Notification::assertSentTo($club->owner, ClubDeletionChanged::class);
        Notification::assertSentTo($president, ClubDeletionChanged::class);
        Notification::assertSentTo($president, ClubDeletionChanged::class, function (ClubDeletionChanged $notice) use ($club): bool {
            return $notice->event === 'requested'
                && str_contains($notice->body, $club->name)
                && str_contains($notice->body, $club->fresh()->deletion_scheduled_at->utc()->format('Y-m-d H:i').' UTC')
                && $notice->url === route('auth.clubs.show', $club->id);
        });
        $this->travel(1)->days();
        $this->requestDeletion($club)->assertStatus(202)->assertJsonPath('data.scheduled_at', $due);
        Notification::assertSentTimes(ClubDeletionChanged::class, 2);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->assertDatabaseHas('activities', [
            'club_id' => $club->id,
            'type' => 'club.deletion.requested',
        ]);
    }

    public function test_cancel_keeps_data_after_deadline_and_new_request_gets_full_period(): void
    {
        $club = $this->ownedClub();
        $board = User::factory()->create();
        $club->users()->attach($board, ['role' => 'admin', 'membership_status' => 'active']);
        $body = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Vorstand']);
        ClubGovernanceAssignment::create([
            'club_id' => $club->id, 'club_governance_body_id' => $body->id,
            'user_id' => $board->id, 'position_title' => 'Vorsitz',
        ]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $this->requestDeletion($club)->assertStatus(202);
        Notification::assertSentTo($board, ClubDeletionChanged::class, fn ($notice) => $notice->event === 'requested');
        $this->travel(29)->days();
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk()->assertJsonPath('data.scheduled_at', null);
        $this->assertDatabaseHas('activities', [
            'club_id' => $club->id,
            'type' => 'club.deletion.cancelled',
        ]);
        Notification::assertSentTo($board, ClubDeletionChanged::class, fn ($notice) => $notice->event === 'cancelled');
        $this->travel(2)->days();
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();
        $this->assertDatabaseHas('clubs', ['id' => $club->id, 'deletion_requested_at' => null, 'deletion_scheduled_at' => null]);
        $this->assertDatabaseHas('teams', ['id' => $team->id, 'club_id' => $club->id]);
        $this->assertDatabaseHas('club_user', ['club_id' => $club->id, 'user_id' => $board->id]);
        Notification::assertSentToTimes($board, ClubDeletionChanged::class, 2);
        $this->requestDeletion($club)->assertStatus(202)->assertJsonPath('data.scheduled_at', now()->addDays(30)->toIso8601String());
    }

    public function test_due_deletion_erases_owned_data_and_uploads_but_preserves_other_club_and_accounts(): void
    {
        $club = $this->ownedClub();
        $other = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $otherTeam = Team::factory()->create(['club_id' => $other->id]);
        $event = Event::create(['club_id' => null, 'team_id' => $team->id, 'title' => 'Training', 'type' => 'training', 'visibility' => 'private', 'start_time' => now()]);
        $task = ClubTask::create(['club_id' => $club->id, 'title' => 'Task', 'created_by' => $club->owner_id]);
        $post = Post::factory()->create(['club_id' => null, 'team_id' => $team->id, 'user_id' => $club->owner_id]);
        $file = File::create(['club_id' => null, 'event_id' => $event->id, 'user_id' => $club->owner_id, 'path' => 'events/test.pdf', 'type' => 'application/pdf', 'size' => 3]);
        $shared = File::create(['club_id' => $club->id, 'user_id' => $club->owner_id, 'path' => 'shared.pdf', 'type' => 'application/pdf', 'size' => 3]);
        $otherFile = File::create(['club_id' => $other->id, 'user_id' => $other->owner_id, 'path' => 'shared.pdf', 'type' => 'application/pdf', 'size' => 3]);
        $meetingId = DB::table('club_governance_meetings')->insertGetId([
            'club_id' => $club->id, 'type' => 'board',
            'title' => 'Vorstandssitzung', 'participant_scope' => 'board',
        ]);
        $volunteerId = DB::table('club_volunteer_profiles')->insertGetId([
            'club_id' => $club->id, 'user_id' => $club->owner_id,
        ]);
        $competitionId = DB::table('competitions')->insertGetId([
            'club_id' => $club->id, 'name' => 'Vereinswettkampf',
        ]);
        Storage::disk('public')->put('events/test.pdf', 'test');
        Storage::disk('public')->put('shared.pdf', 'test');
        $ownerId = $club->owner_id;
        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(30)->days();
        $this->travel(-1)->seconds();
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        Storage::disk('public')->assertExists('events/test.pdf');
        $this->travel(1)->seconds();
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();
        foreach (['clubs' => $club, 'teams' => $team, 'events' => $event, 'club_tasks' => $task, 'posts' => $post, 'files' => $file] as $table => $model) {
            $this->assertDatabaseMissing($table, ['id' => $model->id]);
        }
        $this->assertDatabaseMissing('files', ['id' => $shared->id]);
        $this->assertDatabaseMissing('club_governance_meetings', ['id' => $meetingId]);
        $this->assertDatabaseMissing('club_volunteer_profiles', ['id' => $volunteerId]);
        $this->assertDatabaseMissing('competitions', ['id' => $competitionId]);
        $this->assertDatabaseHas('files', ['id' => $otherFile->id]);
        $this->assertDatabaseHas('clubs', ['id' => $other->id]);
        $this->assertDatabaseHas('teams', ['id' => $otherTeam->id]);
        $this->assertDatabaseHas('users', ['id' => $ownerId]);
        $this->getJson('/api/v1/clubs/'.$club->id)->assertNotFound();
        Sanctum::actingAs($other->owner);
        $this->getJson('/api/v1/clubs/'.$other->id)->assertOk();
        Storage::disk('public')->assertMissing('events/test.pdf');
        Storage::disk('public')->assertExists('shared.pdf');
        $this->assertDatabaseCount('club_deletion_file_cleanups', 0);
    }

    public function test_service_hour_period_does_not_require_a_financial_archive_review(): void
    {
        $club = $this->ownedClub();
        $periodId = DB::table('club_year_periods')->insertGetId([
            'club_id' => $club->id, 'type' => 'calendar_year', 'name' => '2026',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ]);
        $hoursId = DB::table('club_service_hour_records')->insertGetId([
            'club_id' => $club->id, 'club_year_period_id' => $periodId,
            'user_id' => $club->owner_id, 'recorded_by' => $club->owner_id,
            'served_on' => '2026-10-15', 'minutes' => 120, 'title' => 'Aufbau',
        ]);

        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(30)->days();
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();

        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('club_year_periods', ['id' => $periodId]);
        $this->assertDatabaseMissing('club_service_hour_records', ['id' => $hoursId]);
        $this->assertDatabaseHas('users', ['id' => $club->owner_id]);
    }

    public function test_reminder_sent_once_and_late_subscription_blocks_deletion(): void
    {
        $club = $this->ownedClub();
        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(23)->days();
        $service = app(ClubDeletionService::class);
        $service->process($club->id);
        $service->process($club->id);
        Notification::assertSentTimes(ClubDeletionChanged::class, 2);
        $plan = SubscriptionPlan::create(['slug' => 'test-plan', 'name' => 'Plan']);
        $subscription = ClubSubscription::updateOrCreate(['club_id' => $club->id], ['subscription_plan_id' => $plan->id, 'status' => 'active']);
        $subscription->update(['provider_subscription_id' => 'sub_test', 'status' => 'active']);
        $this->travel(7)->days();
        $service->process($club->id);
        $service->process($club->id);
        $this->assertNotNull($club->fresh()->deletion_blocked_at);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertOk()
            ->assertJsonPath('data.blocked', true)
            ->assertJsonPath('data.blocker', __('club_deletion.subscription'));
        Notification::assertSentTimes(ClubDeletionChanged::class, 3);
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk();
    }

    public function test_web_delete_uses_same_confirmation_and_grace_period(): void
    {
        $club = $this->ownedClub();
        Cache::put("club_deletion_code:{$club->id}:{$club->owner_id}", Hash::make('123456'), now()->addMinutes(15));
        $this->actingAs($club->owner)->from('/dashboard')->delete(route('auth.clubs.destroy', $club), [
            'confirmation' => 'Ja, ich bin mir sicher',
            'code' => '123456',
        ])->assertRedirect();
        $this->assertNotNull($club->fresh()->deletion_scheduled_at);
        $this->deleteJson(route('auth.clubs.deletion.cancel', $club))->assertOk();
    }

    public function test_owner_change_cancels_previous_owners_request(): void
    {
        $club = $this->ownedClub();
        $this->requestDeletion($club)->assertStatus(202);
        $club->update(['owner_id' => User::factory()->create()->id]);
        $this->travel(30)->days();
        app(ClubDeletionService::class)->process($club->id);
        $this->assertNull($club->fresh()->deletion_scheduled_at);
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
    }

    public function test_accounting_records_block_scheduling_but_the_pending_request_can_be_cancelled(): void
    {
        $club = $this->ownedClub();
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Beleg', 'amount' => 25, 'account' => 'cash',
        ]);
        $this->requestDeletion($club)->assertAccepted()
            ->assertJsonPath('data.blocked', true)
            ->assertJsonPath('data.scheduled_at', null);
        $this->deleteJson('/api/v1/clubs/'.$club->id.'/deletion')->assertOk()
            ->assertJsonPath('data.requested_at', null);
        $this->assertNull($club->fresh()->deletion_scheduled_at);
    }

    public function test_new_accounting_record_blocks_execution_after_request(): void
    {
        $club = $this->ownedClub();
        $this->requestDeletion($club)->assertStatus(202);
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
            'category' => 'other', 'title' => 'Beleg', 'amount' => 25, 'account' => 'cash',
        ]);

        $this->travel(30)->days();
        app(ClubDeletionService::class)->process($club->id);

        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertOk()
            ->assertJsonPath('data.blocked', true)
            ->assertJsonPath('data.blocker', __('club_deletion.finance_retention'));
    }

    public function test_restricted_document_links_are_deleted_in_dependency_order(): void
    {
        $club = $this->ownedClub();
        $file = File::create(['club_id' => $club->id, 'user_id' => $club->owner_id, 'path' => 'policy.pdf', 'type' => 'application/pdf', 'size' => 3]);
        ClubPolicyDocument::create([
            'club_id' => $club->id, 'file_id' => $file->id, 'type' => 'statutes',
            'title' => 'Satzung', 'version_label' => '1', 'valid_from' => today(),
        ]);
        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(30)->days();
        app(ClubDeletionService::class)->process($club->id);
        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
    }

    public function test_rejected_model_delete_preserves_dependencies_until_retry(): void
    {
        $club = $this->ownedClub();
        $task = ClubTask::create(['club_id' => $club->id, 'title' => 'Gespräch', 'created_by' => $club->owner_id]);
        $this->requestDeletion($club)->assertAccepted();
        $this->travel(30)->days();
        $this->mock(ClubService::class, function ($mock) {
            $mock->shouldReceive('delete')->once()->andReturn(false);
        });

        $this->artisan('airmius:process-club-deletions')->assertFailed();
        $this->assertDatabaseHas('club_tasks', ['id' => $task->id, 'club_id' => $club->id]);
        $this->assertNotNull($club->fresh()->deletion_scheduled_at);
        Notification::assertSentToTimes($club->owner, ClubDeletionChanged::class, 1);

        app()->forgetInstance(ClubService::class);
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();
        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('club_tasks', ['id' => $task->id]);
        Notification::assertSentToTimes($club->owner, ClubDeletionChanged::class, 2);
    }

    public function test_failed_erasure_rolls_back_database_and_keeps_stored_files_for_retry(): void
    {
        $club = $this->ownedClub();
        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(30)->days();
        $file = File::create(['club_id' => $club->id, 'user_id' => $club->owner_id, 'path' => 'retry/test.pdf', 'type' => 'application/pdf', 'size' => 4]);
        Storage::disk('public')->put($file->path, 'test');
        $this->mock(ClubService::class, function ($mock) {
            $mock->shouldReceive('delete')->once()->andThrow(new \RuntimeException('Injected failure'));
        });
        $this->artisan('airmius:process-club-deletions')->assertFailed();
        $this->assertDatabaseHas('clubs', ['id' => $club->id]);
        $this->assertDatabaseCount('club_deletion_file_cleanups', 0);
        $this->assertNotNull($club->fresh()->deletion_scheduled_at);
        $this->assertDatabaseHas('files', ['id' => $file->id]);
        Storage::disk('public')->assertExists($file->path);
        Notification::assertSentToTimes($club->owner, ClubDeletionChanged::class, 1);
        app()->forgetInstance(ClubService::class);
        $this->artisan('airmius:process-club-deletions')->assertSuccessful();
        $this->assertDatabaseMissing('clubs', ['id' => $club->id]);
        $this->assertDatabaseMissing('files', ['id' => $file->id]);
        Storage::disk('public')->assertMissing($file->path);
        Notification::assertSentTo($club->owner, ClubDeletionChanged::class, fn ($notice) => $notice->event === 'completed');
    }

    public function test_due_deletion_removes_private_media_from_the_local_disk(): void
    {
        Storage::fake('local');
        $club = $this->ownedClub();
        $post = Post::factory()->create([
            'club_id' => $club->id, 'user_id' => $club->owner_id,
            'image' => 'private-post-media/audit/image.jpg', 'visibility' => 'private',
        ]);
        Storage::disk('local')->put($post->image, 'private');
        Storage::disk('public')->put($post->image, 'unrelated file on another disk');
        $this->requestDeletion($club)->assertStatus(202);
        $this->travel(31)->days();

        $this->artisan('airmius:process-club-deletions')->assertSuccessful();

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        Storage::disk('local')->assertMissing($post->image);
        Storage::disk('public')->assertExists($post->image);
        $this->assertDatabaseCount('club_deletion_file_cleanups', 0);
    }

    public function test_active_sponsor_partnership_blocks_club_deletion_and_appears_in_preflight_checks(): void
    {
        $club = $this->ownedClub();
        $sponsorOwner = User::factory()->create();
        $sponsor = \App\Models\Sponsor::create([
            'name' => 'Active Partner GmbH',
            'owner_user_id' => $sponsorOwner->id,
            'scope' => 'platform',
            'verification_status' => 'verified',
        ]);
        $partnership = \App\Models\SponsorPartnership::create([
            'sponsor_id' => $sponsor->id,
            'club_id' => $club->id,
            'created_by' => $sponsorOwner->id,
            'status' => \App\Models\SponsorPartnership::STATUS_ACTIVE,
            'starts_at' => today()->subDays(5),
            'ends_at' => today()->addDays(60),
        ]);

        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertOk()
            ->assertJsonPath('data.active_sponsor_partnerships_count', 1)
            ->assertJsonPath('data.preflight_checks.1.key', 'sponsor_partnerships')
            ->assertJsonPath('data.preflight_checks.1.status', 'blocked');

        $this->assertNotNull(app(ClubDeletionService::class)->blocker($club));

        $partnership->update(['status' => \App\Models\SponsorPartnership::STATUS_ENDED]);

        $this->getJson('/api/v1/clubs/'.$club->id.'/deletion')
            ->assertOk()
            ->assertJsonPath('data.active_sponsor_partnerships_count', 0)
            ->assertJsonPath('data.preflight_checks.1.status', 'passed');

        $this->assertNull(app(ClubDeletionService::class)->blocker($club));
    }
}
