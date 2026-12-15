<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubStaffAssignment;
use App\Models\GuardianChildRelationship;
use App\Models\User;
use App\Services\ClubStaffSchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubShiftCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_guardian_sees_only_active_child_shifts_in_the_linked_club_until_revocation(): void
    {
        $guardian = User::factory()->create();
        $child = User::factory()->create(['birth_date' => now()->subYears(10), 'guardian_consent_at' => now()]);
        [$club, $other] = Club::factory()->count(2)->create(['owner_id' => $guardian->id]);
        foreach ([$club, $other] as $context) {
            $context->users()->attach($child, ['role' => 'member', 'membership_status' => 'active']);
            foreach (['confirmed', 'cancelled', 'waitlisted'] as $status) {
                ClubStaffAssignment::create([
                    'club_id' => $context->id, 'user_id' => $child->id, 'assigned_by' => $guardian->id,
                    'role' => 'Vereinsfest', 'status' => $status,
                    'starts_at' => '2027-03-16 12:00', 'ends_at' => '2027-03-16 13:00',
                ]);
            }
        }
        $link = GuardianChildRelationship::create([
            'club_id' => $club->id, 'child_user_id' => $child->id,
            'guardian_user_id' => $guardian->id, 'status' => 'accepted',
        ]);
        Sanctum::actingAs($guardian);
        $url = '/api/v1/family-calendar?month=2027-03';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.person_id', $child->id)
            ->assertJsonPath('data.services.0.club_id', $club->id)
            ->assertJsonPath('data.services.0.status', 'confirmed');
        $link->update(['revoked_at' => now()]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.services');
    }

    public function test_reserve_promotion_keeps_the_accepted_substitute_in_the_calendar(): void
    {
        [$manager, $holder, $helper] = User::factory()->count(3)->create();
        $club = Club::factory()->create(['owner_id' => $manager->id]);
        foreach ([$holder, $helper] as $user) {
            $club->users()->attach($user->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
        }
        Sanctum::actingAs($manager);
        $url = "/api/v1/clubs/{$club->id}/staff-scheduling";
        [$primary, $reserve] = $this->postJson("$url/assignments", [
            'role' => 'Kiosk',
            'starts_at' => '2027-02-14T09:00:00Z',
            'ends_at' => '2027-02-14T11:00:00Z',
            'capacity' => 1,
            'reserve_capacity' => 1,
            'status' => 'open',
        ])->assertCreated()->json('data.slot_ids');
        $this->postJson("$url/assignments/$primary/signup")->assertOk();
        Sanctum::actingAs($holder);
        $this->postJson("$url/assignments/$reserve/signup")->assertOk();
        $request = $this->postJson("$url/assignments/$reserve/substitute", [
            'substitute_user_id' => $helper->id,
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($helper);
        $this->postJson("$url/change-requests/$request/respond", ['decision' => 'accept'])->assertOk();
        $calendar = '/api/v1/family-calendar?month=2027-02';
        $this->getJson($calendar)->assertJsonPath('data.services.0.slot_type', 'reserve');
        Sanctum::actingAs($manager);
        $this->postJson("$url/assignments/$primary/release")->assertOk();
        Sanctum::actingAs($holder);
        $this->getJson($calendar)->assertJsonCount(0, 'data.services');
        Sanctum::actingAs($helper);
        $this->getJson($calendar)->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.slot_type', 'primary')
            ->assertJsonPath('data.services.0.is_substitute', true);
    }

    public function test_calendar_follows_accepted_changes_only_and_drops_released_shift(): void
    {
        [$manager, $first, $second] = User::factory()->count(3)->create(['timezone' => 'Europe/Paris']);
        $club = Club::factory()->create(['owner_id' => $manager->id]);
        foreach ([$first, $second] as $user) {
            $club->users()->attach($user->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
        }
        $url = "/api/v1/clubs/{$club->id}/staff-scheduling";
        Sanctum::actingAs($manager);
        $id = $this->postJson("$url/assignments", [
            'role' => 'Einlass',
            'starts_at' => '2027-01-31T23:15:00Z',
            'ends_at' => '2027-01-31T23:45:00Z',
            'status' => 'open',
        ])->assertCreated()->json('data.id');
        $slot = "$url/assignments/$id";
        $calendar = function (User $user, int $count) {
            Sanctum::actingAs($user);

            return $this->getJson('/api/v1/family-calendar?month=2027-02')
                ->assertOk()->assertJsonCount($count, 'data.services');
        };
        Sanctum::actingAs($first);
        $this->postJson("$slot/signup")->assertOk();
        $this->getJson("$url?from=2027-01-31&to=2027-02-02")->assertOk()
            ->assertJsonPath('data.assignments.0.calendar_month', '2027-02');
        $calendar($first, 1)->assertJsonPath('data.services.0.id', $id);
        $request = $this->postJson("$slot/swap", ['target_user_id' => $second->id])->assertCreated()->json('data.id');
        $calendar($first, 1);
        $calendar($second, 0);
        $this->postJson("$url/change-requests/$request/respond", ['decision' => 'accept'])->assertOk();
        $calendar($first, 0);
        $calendar($second, 1)->assertJsonPath('data.services.0.is_substitute', false);
        foreach (['decline', 'accept'] as $decision) {
            $request = $this->postJson("$slot/substitute", ['substitute_user_id' => $first->id])->assertCreated()->json('data.id');
            $calendar($first, 0);
            $this->postJson("$url/change-requests/$request/respond", ['decision' => $decision])->assertOk();
            $calendar($second, $decision === 'accept' ? 0 : 1);
        }
        $calendar($first, 1)->assertJsonPath('data.services.0.is_substitute', true);
        $assignment = ClubStaffAssignment::findOrFail($id);
        $overlaps = fn (User $user) => collect(app(ClubStaffSchedulingService::class)
            ->conflictsFor($club, $user->id, $assignment->starts_at, $assignment->ends_at))
            ->where('type', 'assignment_overlap');
        $this->assertCount(1, $overlaps($first));
        $this->assertCount(0, $overlaps($second));
        $calendar($manager, 0);
        $this->postJson("$slot/release")->assertOk();
        $calendar($first, 0);
        $calendar($second, 0);
    }
}
