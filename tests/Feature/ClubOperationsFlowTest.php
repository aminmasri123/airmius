<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubInventoryItem;
use App\Models\ClubInventoryLoan;
use App\Models\ClubTask;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClubOperationsFlowTest extends TestCase
{
    use RefreshDatabase;

    private function hall(bool $requiresApproval = false): array
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $item = ClubInventoryItem::create([
            'club_id' => $club->id, 'name' => 'Sporthalle', 'resource_type' => 'hall',
            'quantity_total' => 1, 'quantity_available' => 1, 'condition' => 'good',
            'status' => 'active', 'is_loanable' => true, 'requires_approval' => $requiresApproval,
        ]);
        $this->actingAs($owner);

        return [$club, $item, "/api/v1/clubs/{$club->id}/inventory"];
    }

    private function slot(string $start, string $end, string $offset = 'Z'): array
    {
        $day = today()->addWeek()->toDateString();

        return ['quantity' => 1, 'starts_at' => "{$day}T{$start}:00{$offset}", 'due_at' => "{$day}T{$end}:00{$offset}"];
    }

    public function test_resource_booking_must_have_a_complete_time_window(): void
    {
        [, $item, $base] = $this->hall();
        $this->postJson("$base/{$item->id}/checkout", ['quantity' => 1])->assertUnprocessable();
        $this->assertSame(1, $item->fresh()->quantity_available);
    }

    public function test_overlapping_resource_bookings_compare_instants_instead_of_local_clock_values(): void
    {
        [, $item, $base] = $this->hall();
        $url = "$base/{$item->id}/checkout";
        $this->postJson($url, $this->slot('10', '11', '+01:00'))->assertCreated();
        $this->postJson($url, $this->slot('09', '10'))->assertUnprocessable();
        $this->postJson($url, $this->slot('10', '11'))->assertCreated();
        $this->assertDatabaseCount('club_inventory_loans', 2);
    }

    public function test_pending_resource_request_cannot_be_moved_onto_another_booking_or_lose_its_window(): void
    {
        [$club, $item, $base] = $this->hall(true);
        $url = "$base/{$item->id}/checkout";
        $this->postJson($url, $this->slot('09', '10'))->assertCreated();
        $member = User::factory()->create();
        $club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $id = $this->actingAs($member)->postJson($url, $this->slot('10', '11'))->assertCreated()->json('data.id');
        $path = "$base/loans/$id/request";
        $this->putJson($path, $this->slot('09', '10'))->assertUnprocessable();
        $this->putJson($path, ['quantity' => 1])->assertUnprocessable();
        $this->putJson($path, ['quantity' => 2] + $this->slot('10', '11'))->assertUnprocessable();
        $this->assertSame('10:00', ClubInventoryLoan::findOrFail($id)->starts_at->format('H:i'));
        $this->putJson($path, $this->slot('11', '12', '+01:00'))->assertOk();
        $this->assertSame('10:00', ClubInventoryLoan::findOrFail($id)->starts_at->format('H:i'));
    }

    public function test_finishing_maintenance_releases_only_its_own_time_window(): void
    {
        [, $item, $base] = $this->hall();
        $url = "$base/{$item->id}";
        $period = $this->slot('10', '11');
        $payload = ['title' => 'Reinigung', 'blocks_resource' => true];
        $id = $this->postJson("$url/maintenance", $payload + [
            'starts_at' => $period['starts_at'], 'ends_at' => $period['due_at'],
        ])->assertCreated()->json('data.id');
        $later = $this->slot('12', '13');
        $this->postJson("$url/maintenance", $payload + [
            'starts_at' => $later['starts_at'], 'ends_at' => $later['due_at'],
        ])->assertCreated();
        $this->postJson("$url/checkout", $period)->assertUnprocessable();
        $this->putJson("$base/maintenance/$id", ['status' => 'completed'])->assertOk();
        $this->postJson("$url/checkout", $period)->assertCreated();
        $this->postJson("$url/checkout", $later)->assertUnprocessable();
    }
    public function test_task_year_is_persisted_at_creation_and_reports_respect_personal_visibility(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($reader->id, ['membership_status' => 'active', 'role' => 'member',
            'permission_overrides' => [ClubPermissions::FINANCE_VIEW => true, ClubPermissions::GOVERNANCE_VIEW => true],
        ]);
        $path = "/api/v1/clubs/{$club->id}";
        $this->actingAs($owner);
        $legacy = $this->postJson("$path/tasks", ['title' => 'Alt', 'due_at' => '2028-06-30'])->assertCreated()->json('data.id');
        $period = $club->yearPeriods()->create([
            'name' => 'Spielzeit', 'type' => 'sport', 'starts_on' => '2028-01-01', 'ends_on' => '2028-06-30',
        ]);
        $this->assertNull(ClubTask::find($legacy)->sport_year_period_id);
        $task = $this->postJson("$path/tasks", [
            'title' => 'Privat', 'due_at' => '2028-06-30', 'visibility' => 'personal',
        ])->assertCreated()->assertJsonPath('data.sport_year_period_id', $period->id)->json('data.id');
        ClubTask::find($task)->update(['due_at' => '2028-07-01']);
        $this->postJson("$path/tasks", [
            'title' => 'Aufbau', 'start_at' => '2028-06-30', 'visibility' => 'club',
        ])->assertCreated()->assertJsonPath('data.sport_year_period_id', $period->id);
        $this->deleteJson("$path/year-periods/{$period->id}")->assertUnprocessable();
        $meeting = $club->governanceMeetings()->create([
            'title' => 'Intern', 'status' => 'draft', 'type' => 'board',
            'participant_scope' => 'custom', 'club_year_period_id' => $period->id,
        ]);
        $url = "$path/year-periods/report?type=sport&period_id={$period->id}";
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.summary.tasks.total_count', 2)
            ->assertJsonPath('data.summary.meetings.total_count', 1)
            ->assertJsonPath('data.unassigned.tasks.total_count', 1);
        $this->actingAs($reader)->getJson($url)->assertOk()
            ->assertJsonPath('data.summary.tasks.total_count', 1)
            ->assertJsonPath('data.summary.meetings.total_count', 0);
        $meeting->recipients()->create(['club_id' => $club->id, 'user_id' => $reader->id, 'attendance_eligible' => true, 'delivery_status' => 'pending']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.summary.meetings.total_count', 1);
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
    }
}
