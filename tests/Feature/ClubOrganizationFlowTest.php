<?php

namespace Tests\Feature;

use App\Jobs\RunWorkAutomationJob;
use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\Notification;
use App\Models\User;
use App\Models\WorkAutomationJob;
use App\Services\WorkAutomationJobService;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClubOrganizationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_delegation_without_offset_still_uses_server_utc(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(8, 59));
        $this->actingAs($owner)->postJson("/api/v1/clubs/{$club->id}/permission-delegations", [
            'grantee_user_id' => $member->id,
            'permissions' => [ClubPermissions::ORGANIZATION_EDIT],
            'starts_at' => '2026-12-14T09:00:00',
            'ends_at' => '2026-12-14T09:30:00',
        ])->assertCreated()
            ->assertJsonPath('data.starts_at', '2026-12-14T09:00:00+00:00')
            ->assertJsonPath('data.ends_at', '2026-12-14T09:30:00+00:00');
        $this->assertFalse(ClubPermissions::allows($club, $member, ClubPermissions::ORGANIZATION_EDIT));
        $this->travel(2)->minutes();
        $this->assertTrue(ClubPermissions::allows($club, $member, ClubPermissions::ORGANIZATION_EDIT));
    }

    public function test_delegation_with_local_offset_respects_the_same_instant_during_and_after_the_period(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(8, 59));
        $path = "/api/v1/clubs/{$club->id}/organization/departments";
        $this->actingAs($owner)->postJson("/api/v1/clubs/{$club->id}/permission-delegations", [
            'grantee_user_id' => $member->id,
            'permissions' => [ClubPermissions::ORGANIZATION_EDIT],
            'starts_at' => '2026-12-14T10:00:00+01:00',
            'ends_at' => '2026-12-14T10:30:00+01:00',
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled');
        $this->actingAs($member)->postJson($path, ['name' => 'Vorher', 'is_public' => false])->assertForbidden();
        $this->travel(2)->minutes();
        $this->postJson($path, ['name' => 'Freigegeben', 'is_public' => false])->assertCreated();
        $this->travel(30)->minutes();
        $this->postJson($path, ['name' => 'Abgelaufen', 'is_public' => false])->assertForbidden();
        $this->travel(45)->minutes();
        $this->postJson($path, ['name' => 'Verschoben', 'is_public' => false])->assertForbidden();
        $this->assertDatabaseCount('club_departments', 1);
    }

    public function test_year_assignment_to_a_meeting_and_training_group_prevents_silent_loss_on_delete(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $this->actingAs($owner);
        foreach (['meeting', 'group'] as $subject) {
            $period = $club->yearPeriods()->create([
                'type' => $subject === 'meeting' ? 'business' : 'sport', 'name' => $subject,
                'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            ]);
            $record = $subject === 'meeting'
                ? $club->governanceMeetings()->create([
                    'type' => 'board', 'title' => 'Jahresabschluss', 'status' => 'held',
                    'participant_scope' => 'custom', 'club_year_period_id' => $period->id,
                ])
                : $club->trainingGroups()->create([
                    'name' => 'Laufgruppe', 'sport_year_period_id' => $period->id, 'is_public' => false,
                ]);
            $this->deleteJson("/api/v1/clubs/{$club->id}/year-periods/{$period->id}")
                ->assertUnprocessable()->assertJsonValidationErrors('year_period');
            $this->assertSame($period->id, $record->fresh()->{$subject === 'meeting' ? 'club_year_period_id' : 'sport_year_period_id'});
        }
    }

    public function test_business_year_with_postings_cannot_be_retyped_into_a_sport_year(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $period = $club->yearPeriods()->create([
            'type' => 'business', 'name' => 'Jahr 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ]);
        $entry = \App\Models\ClubFinanceEntry::create([
            'club_id' => $club->id, 'type' => 'income', 'account' => 'bank', 'category' => 'membership_fee',
            'title' => 'Testbuchung', 'amount' => 25, 'booked_on' => '2026-05-02',
        ]);
        $this->assertSame($period->id, $entry->business_year_period_id);
        $url = "/api/v1/clubs/{$club->id}/year-periods";
        $this->actingAs($owner)->putJson($url.'/'.$period->id, [
            'name' => 'Geschäftsjahr', 'type' => 'sport', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
        ])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson($url.'/'.$period->id, [
            'name' => 'Geschäftsjahr', 'type' => 'business', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-30',
        ])->assertOk();
        $this->getJson($url.'/report?type=business&period_id='.$period->id)->assertOk()
            ->assertJsonPath('data.summary.finance_entries.total_count', 1);
    }

    public function test_external_name_change_keeps_omitted_member_number_but_allows_explicit_clear(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $external = ClubExternalMember::create([
            'club_id' => $club->id, 'created_by' => $owner->id, 'membership_status' => 'active',
            'name' => 'Eintrag', 'email' => 'nummer@example.test', 'role' => 'member', 'member_number' => 'MT-100',
        ]);
        $path = "/api/v1/clubs/{$club->id}/external-members/{$external->id}";
        $payload = ['name' => 'Neu', 'email' => $external->email, 'membership_status' => 'active'];
        $this->actingAs($owner)->putJson($path, $payload)->assertOk();
        $this->assertSame('MT-100', $external->fresh()->member_number);
        $this->putJson($path, $payload + ['member_number' => null])->assertOk();
        $this->assertNull($external->fresh()->member_number);
    }

    public function test_scheduled_two_recipient_job_only_retries_the_missing_delivery(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, [
            'role' => 'member', 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::MEMBERS_MANAGE => true],
        ]);
        $base = "/api/v1/clubs/{$club->id}/work-automation-";
        $this->actingAs($owner)->getJson($base.'recipients?recipient_roles[]=members.manage')
            ->assertOk()->assertJsonPath('data.count', 2);
        $id = $this->postJson($base.'jobs', [
            'kind' => 'reminder', 'idempotency_key' => 'qa-scheduled',
            'recipient_roles' => [ClubPermissions::MEMBERS_MANAGE],
            'scheduled_at' => now()->addHour()->toIso8601String(), 'payload' => ['title' => 'Prüflauf'],
        ])->assertAccepted()->assertJsonPath('data.status', 'scheduled')->json('data.id');
        $this->artisan('airmius:dispatch-work-automation-jobs')->assertExitCode(0);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('notifications', 0);
        $this->travel(61)->minutes();
        $this->artisan('airmius:dispatch-work-automation-jobs')->assertExitCode(0);
        Queue::assertPushed(RunWorkAutomationJob::class, 1);
        $service = app(WorkAutomationJobService::class);
        $writes = 0;
        Event::listen('eloquent.creating: '.Notification::class, function () use (&$writes) {
            if (++$writes === 2) {
                throw new \RuntimeException('Test failure on second delivery');
            }
        });
        $this->assertSame('failed', $service->run($id)->status);
        $delivered = Notification::sole();
        $this->postJson($base."jobs/$id/retry", ['expected_attempts' => 1])->assertSuccessful();
        $job = WorkAutomationJob::findOrFail($id);
        $this->assertSame('completed', $service->run($id, $job->execution_token)->status);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertEqualsCanonicalizing([$owner->id, $member->id], Notification::pluck('user_id')->all());
        $this->assertNotNull($delivered->fresh());
        $this->assertSame(3, $writes);
    }
    public function test_filtered_membership_workspace_still_serializes_managed_clubs_as_a_list(): void
    {
        $member = User::factory()->create();
        $member->assignRole(\Spatie\Permission\Models\Role::findOrCreate('player', 'web'));
        $other = Club::factory()->create(['name' => 'A Mitglied']);
        $other->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $first = Club::factory()->create(['owner_id' => $member->id, 'name' => 'B Leitung']);
        $second = Club::factory()->create(['owner_id' => $member->id, 'name' => 'C Leitung']);

        $response = $this->withoutVite()->actingAs($member)->get('/club-memberships?club_id='.$first->id);
        $response->assertOk();
        $clubs = $response->viewData('page')['props']['clubs'];
        $this->assertIsArray($clubs);
        $this->assertSame([$first->id, $second->id], array_map(fn ($club) => $club['id'], $clubs));
    }
}
