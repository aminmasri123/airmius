<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\ClubMemberTimelineEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubMemberStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_change_only_updates_reviewed_members_of_this_club_and_no_other_fields(): void
    {
        [$club, $actor, $person, $record] = $this->records();
        $other = Club::factory()->create(['owner_id' => $actor->id]);
        $other->users()->attach($person, ['role' => 'member', 'membership_status' => 'active']);
        $foreign = User::factory()->create();
        $other->users()->attach($foreign, ['role' => 'member', 'membership_status' => 'active']);
        $stale = User::factory()->create();
        $club->users()->attach($stale, ['role' => 'member', 'membership_status' => 'former']);
        $item = fn ($u) => ['id' => $u->id, 'type' => 'member', 'previous_status' => 'active'];
        $payload = ['membership_status' => 'paused', 'members' => [
            $item($person), ['id' => $record->id, 'type' => 'external_member', 'previous_status' => 'active'],
            $item($foreign), $item($stale), $item($actor),
        ]];
        $url = "/api/v1/clubs/{$club->id}/membership/statuses";
        Sanctum::actingAs($person);
        $this->putJson($url, $payload)->assertForbidden();
        Sanctum::actingAs($actor);
        $this->putJson($url, ['members' => [$item($person) + ['role' => 'owner']], 'membership_status' => 'active'])
            ->assertUnprocessable();
        $this->putJson($url, $payload)->assertOk()
            ->assertJsonPath('data.0.result', 'updated')->assertJsonPath('data.1.result', 'updated')
            ->assertJsonPath('data.2.result', 'unavailable')->assertJsonPath('data.3.result', 'stale')
            ->assertJsonPath('data.4.result', 'unavailable');
        $this->putJson($url, $payload)->assertOk()->assertJsonPath('data.0.result', 'unchanged');
        $this->assertSame(2, ClubMemberTimelineEntry::where('club_id', $club->id)->where('type', 'status_change')->count());
        $this->assertDatabaseHas('club_user', ['club_id' => $other->id, 'user_id' => $person->id, 'membership_status' => 'active']);
        $this->assertDatabaseHas('club_user', ['club_id' => $club->id, 'user_id' => $stale->id, 'membership_status' => 'former']);
        $this->assertDatabaseHas('club_user', [
            'club_id' => $club->id, 'user_id' => $person->id, 'membership_status' => 'paused',
            'role' => 'trainer', 'member_number' => 'A-1', 'contribution_amount' => 46,
        ]);
        $this->assertDatabaseHas('club_external_members', [
            'id' => $record->id, 'membership_status' => 'paused', 'member_number' => 'A-2', 'membership_notes' => 'intern',
        ]);
    }

    public function test_member_numbers_are_unique_across_both_lists_and_membership_dates_are_ordered(): void
    {
        [$club, $actor, $person, $record] = $this->records();
        Sanctum::actingAs($actor);
        $url = "/api/v1/clubs/{$club->id}/members/{$person->id}";
        $external = "/api/v1/clubs/{$club->id}/external-members/{$record->id}";
        $status = ['membership_status' => 'active'];
        $this->putJson($url, $status + ['member_number' => 'a-2'])->assertJsonValidationErrors('member_number');
        $this->putJson($external, $status + ['email' => $record->email, 'member_number' => 'a-1'])
            ->assertJsonValidationErrors('member_number');
        $dates = ['joined_on' => '2026-03-01', 'membership_ends_on' => '2026-02-28'];
        $this->putJson($url, $status + $dates)->assertJsonValidationErrors('membership_ends_on');
        $this->putJson($external, $status + $dates + ['email' => $record->email])->assertJsonValidationErrors('membership_ends_on');
        $this->putJson($url, $status + ['member_number' => 'A-3'])->assertOk();
        $this->assertDatabaseHas('club_user', ['club_id' => $club->id, 'user_id' => $person->id,
            'role' => 'trainer', 'contribution_amount' => 46, 'member_number' => 'A-3']);
        $this->assertSame('Lizenz', $person->fresh()->athlete_license_number);
    }

    private function records(): array
    {
        $actor = User::factory()->create();
        $person = User::factory()->create(['athlete_license_number' => 'Lizenz']);
        $club = Club::factory()->create(['owner_id' => $actor->id]);
        $club->users()->syncWithoutDetaching([$actor->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->users()->attach($person, [
            'role' => 'trainer', 'roles' => ['trainer', 'member'], 'membership_status' => 'active',
            'member_number' => 'A-1', 'contribution_amount' => 46,
        ]);
        $record = ClubExternalMember::create([
            'club_id' => $club->id, 'created_by' => $actor->id, 'email' => 'external@example.test',
            'role' => 'member', 'membership_status' => 'active', 'member_number' => 'A-2', 'membership_notes' => 'intern',
        ]);

        return [$club, $actor, $person, $record];
    }
}
