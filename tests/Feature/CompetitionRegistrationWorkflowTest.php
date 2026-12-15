<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionClass;
use App\Models\CompetitionRosterEntry;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use App\Services\CompetitionRegistrationWorkflowService;
use App\Support\ClubPermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompetitionRegistrationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_reply_is_scoped_idempotent_and_independent_of_fees_and_eligibility(): void
    {
        [$club, $manager, $finance, $athlete, $competition] = $this->workflowFixture(['birth_date' => '1990-01-01']);
        $child = User::factory()->create(['birth_date' => now()->subYears(12), 'guardian_consent_at' => null]);
        $club->users()->attach($child, ['role' => 'member', 'membership_status' => 'active']);
        $entries = collect([$athlete, $child])->map(fn ($person) => CompetitionRosterEntry::create([
            'competition_id' => $competition->id, 'user_id' => $person->id, 'metadata' => ['existing' => true],
        ]));
        Sanctum::actingAs($manager);
        $url = "/api/v1/competitions/{$competition->id}";
        $id = $this->postJson("$url/registrations", [
            'roster_ids' => $entries->pluck('id')->all(), 'start_fee_cents' => 1500,
        ])->assertCreated()->json('data.id');
        $accept = "$url/registrations/$id/accept";
        $this->postJson($accept)->assertForbidden();
        foreach ([$finance, $child, User::factory()->create()] as $other) {
            Sanctum::actingAs($other);
            $this->postJson($accept, ['user_id' => $athlete->id])->assertForbidden();
        }

        Sanctum::actingAs($athlete);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.registrations.0.my_nomination_accepted', false)
            ->assertJsonMissingPath('data.registrations.0.accepted_count')
            ->assertJsonMissingPath('data.registrations.0.start_fee_cents');
        foreach ([1, 2] as $attempt) {
            $this->postJson($accept, ['user_id' => $child->id])->assertOk()->assertExactJson([
                'data' => ['id' => $id, 'status' => 'nominated', 'my_nomination_accepted' => true],
            ]);
        }
        $this->assertSame(['existing' => true, 'nomination_accepted' => true], $entries[0]->fresh()->metadata);
        $this->assertSame(['existing' => true], $entries[1]->fresh()->metadata);
        $this->assertDatabaseHas('competition_registrations', [
            'id' => $id, 'status' => 'nominated', 'start_fee_paid_at' => null, 'confirmed_at' => null,
        ]);
        Sanctum::actingAs($manager);
        $this->getJson($url)->assertOk()->assertJsonPath('data.registrations.0.accepted_count', 1)
            ->assertJsonMissingPath('data.registrations.0.my_nomination_accepted');
        $child->forceFill(['guardian_consent_at' => now()])->save();
        Sanctum::actingAs($child);
        $competition->update(['registration_deadline_at' => now()->subMinute()]);
        $this->postJson($accept)->assertUnprocessable()->assertJsonValidationErrors(['registration_deadline_at']);
        $competition->update(['registration_deadline_at' => now()->addDay()]);
        $this->postJson($accept)->assertOk();
        $child->forceFill(['guardian_consent_revoked_at' => now()])->save();
        $this->postJson($accept)->assertForbidden();
        Sanctum::actingAs($athlete);
        foreach (['confirmed', 'withdrawn', 'rejected'] as $status) {
            $competition->registrations()->whereKey($id)->update(['status' => $status]);
            $this->postJson($accept)->assertUnprocessable();
        }
    }

    public function test_nomination_eligibility_fee_confirmation_and_notifications_follow_status_machine(): void
    {
        $club = Club::factory()->create(['owner_id' => User::factory()]);
        $manager = User::factory()->create();
        $finance = User::factory()->create();
        $athlete = User::factory()->create([
            'athlete_license_number' => 'LIC-2026',
            'athlete_license_valid_until' => '2026-12-31',
        ]);
        $club->users()->attach($manager->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::EVENTS_EDIT => true],
        ]);
        $club->users()->attach($finance->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::FINANCE_EDIT => true, ClubPermissions::FINANCE_APPROVE => true],
        ]);
        $club->users()->attach($athlete->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);

        $team = Team::factory()->create(['club_id' => $club->id]);
        $competition = Competition::query()->create([
            'club_id' => $club->id,
            'team_id' => $team->id,
            'name' => 'Cup',
            'status' => 'open',
            'starts_on' => '2026-10-10',
            'registration_deadline_at' => now()->addDay(),
        ]);
        $class = CompetitionClass::query()->create([
            'competition_id' => $competition->id,
            'name' => 'U18',
        ]);

        $workflow = app(CompetitionRegistrationWorkflowService::class);
        $registration = $workflow->nominate($competition, $manager, [
            'competition_class_id' => $class->id,
            'team_id' => $team->id,
            'start_fee_cents' => 2500,
        ]);
        CompetitionRosterEntry::query()->create([
            'competition_id' => $competition->id,
            'competition_registration_id' => $registration->id,
            'competition_class_id' => $class->id,
            'user_id' => $athlete->id,
        ]);

        $this->assertSame('nominated', $registration->status);
        $this->assertSame(1, Notification::query()->where('type', 'competition.registration.nominated')->where('user_id', $manager->id)->count());

        $checked = $workflow->checkEligibility($registration->fresh(), $manager);
        $this->assertSame('pending_confirmation', $checked->status);
        $this->assertSame('valid', $checked->license_status);

        $this->expectException(ValidationException::class);
        $workflow->confirm($checked, $finance);
    }

    public function test_start_fee_payment_and_finance_confirmation_complete_registration(): void
    {
        [$club, $manager, $finance, $athlete, $competition, $class] = $this->workflowFixture();
        $workflow = app(CompetitionRegistrationWorkflowService::class);
        $registration = $workflow->nominate($competition, $manager, ['competition_class_id' => $class->id, 'start_fee_cents' => 1500]);
        CompetitionRosterEntry::query()->create([
            'competition_id' => $competition->id,
            'competition_registration_id' => $registration->id,
            'competition_class_id' => $class->id,
            'user_id' => $athlete->id,
        ]);

        $checked = $workflow->checkEligibility($registration->fresh(), $manager);
        $paid = $workflow->markStartFeePaid($checked, $finance);
        $this->travel(2)->minutes();
        $again = $workflow->markStartFeePaid($checked, $finance);
        $this->assertSame($paid->start_fee_paid_at, $again->start_fee_paid_at);
        $paid->load('competition', 'rosterEntries.user');
        $competition->update(['starts_on' => '2027-01-01']);
        try {
            $workflow->confirm($paid, $finance);
            $this->fail('A rescheduled event must use the new license cutoff.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('license_status', $exception->errors());
            $this->assertNull($paid->fresh()->confirmed_at);
        }
        $competition->update(['registration_deadline_at' => now()->subMinute()]);
        foreach (['2026-12-31', '2027-01-01'] as $expiry) {
            $athlete->forceFill(['athlete_license_valid_until' => $expiry])->save();
            try {
                $workflow->checkEligibility($paid, $manager);
                $this->fail('A closed deadline must block rechecking.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('registration_deadline_at', $exception->errors());
            }
            try {
                $workflow->confirm($paid, $finance);
                $this->fail('A closed deadline must block confirmation regardless of license.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('registration_deadline_at', $exception->errors());
            }
        }
        $competition->update(['registration_deadline_at' => now()->addDay()]);
        $confirmed = $workflow->confirm($paid, $finance);

        $this->assertSame('confirmed', $confirmed->status);
        $this->assertNotNull($confirmed->confirmed_at);
        $this->assertSame(1, Notification::query()->where('type', 'competition.registration.confirmed')->where('user_id', $manager->id)->count());
    }

    public function test_reopening_and_resubmitting_does_not_duplicate_a_nomination(): void
    {
        [, $manager, , $athlete, $competition] = $this->workflowFixture();
        $row = CompetitionRosterEntry::create(['competition_id' => $competition->id, 'user_id' => $athlete->id]);
        \Laravel\Sanctum\Sanctum::actingAs($manager);
        $url = "/api/v1/competitions/{$competition->id}";
        $body = ['roster_ids' => [$row->id], 'start_fee_cents' => 0];
        $id = $this->postJson("$url/registrations", $body)->assertCreated()->json('data.id');
        $this->getJson($url)->assertOk()->assertJsonPath('data.registrations.0.id', $id);
        $this->postJson("$url/registrations", $body)->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.registrations');
    }

    public function test_only_positive_pending_fees_can_be_recorded(): void
    {
        [, $manager, $finance, , $competition] = $this->workflowFixture();
        $workflow = app(CompetitionRegistrationWorkflowService::class);
        $entry = $workflow->nominate($competition, $manager, ['start_fee_cents' => 100]);
        foreach ([['nominated', 100], ['rejected', 100], ['confirmed', 100], ['pending_confirmation', 0]] as [$status, $fee]) {
            $entry->forceFill(['status' => $status, 'start_fee_cents' => $fee])->save();
            try {
                $workflow->markStartFeePaid($entry, $finance);
                $this->fail('No fee may be recorded in this state.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('start_fee_cents', $exception->errors());
                $this->assertNull($entry->fresh()->start_fee_paid_at);
            }
        }
    }

    public function test_roles_deadlines_licenses_and_club_boundaries_are_enforced(): void
    {
        [$club, $manager, $finance, $athlete, $competition, $class] = $this->workflowFixture([
            'athlete_license_valid_until' => '2026-01-01',
        ]);
        $otherClub = Club::factory()->create(['owner_id' => User::factory()]);
        $outsider = User::factory()->create();
        $otherTeam = Team::factory()->create(['club_id' => $otherClub->id]);
        $workflow = app(CompetitionRegistrationWorkflowService::class);

        try {
            $workflow->nominate($competition, $outsider, ['competition_class_id' => $class->id]);
            $this->fail('Expected outsider authorization to fail.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        try {
            $workflow->nominate($competition, $manager, ['competition_class_id' => $class->id, 'team_id' => $otherTeam->id]);
            $this->fail('Expected cross-club team validation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('team_id', $exception->errors());
        }

        $registration = $workflow->nominate($competition, $manager, ['competition_class_id' => $class->id]);
        CompetitionRosterEntry::query()->create([
            'competition_id' => $competition->id,
            'competition_registration_id' => $registration->id,
            'competition_class_id' => $class->id,
            'user_id' => $athlete->id,
        ]);
        $rejected = $workflow->checkEligibility($registration->fresh(), $manager);
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame([$athlete->id], $rejected->payload['eligibility']['missing_license_user_ids']);

        $competition->forceFill(['registration_deadline_at' => now()->subMinute()])->save();
        try {
            $workflow->nominate($competition->fresh(), $manager, ['competition_class_id' => $class->id]);
            $this->fail('Expected expired registration deadline to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('registration_deadline_at', $exception->errors());
        }
    }

    /** @param array<string, mixed> $athleteOverrides */
    private function workflowFixture(array $athleteOverrides = []): array
    {
        $club = Club::factory()->create(['owner_id' => User::factory()]);
        $manager = User::factory()->create();
        $finance = User::factory()->create();
        $athlete = User::factory()->create(array_merge([
            'athlete_license_number' => 'LIC-2026',
            'athlete_license_valid_until' => '2026-12-31',
        ], $athleteOverrides));
        $club->users()->attach($manager->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::EVENTS_EDIT => true],
        ]);
        $club->users()->attach($finance->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::FINANCE_EDIT => true, ClubPermissions::FINANCE_APPROVE => true],
        ]);
        $club->users()->attach($athlete->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
        $competition = Competition::query()->create([
            'club_id' => $club->id,
            'name' => 'Cup',
            'status' => 'open',
            'starts_on' => '2026-10-10',
            'registration_deadline_at' => now()->addDay(),
        ]);
        $class = CompetitionClass::query()->create([
            'competition_id' => $competition->id,
            'name' => 'U18',
        ]);

        return [$club, $manager, $finance, $athlete, $competition, $class];
    }
}
