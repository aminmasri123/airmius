<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Conversation;
use App\Models\Notification as AppNotification;
use App\Models\Team;
use App\Models\TeamJoinRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamJoinModeTest extends TestCase
{
    use RefreshDatabase;

    private function createClubAndTeam(string $clubMode = Club::TEAM_JOIN_MODE_APPROVAL_REQUIRED, string $teamMode = Team::JOIN_MODE_INHERIT_CLUB): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();

        $club = Club::create([
            'name' => 'SV Test Join Mode',
            'sport_type' => 'fussball',
            'owner_id' => $owner->id,
            'team_join_mode' => $clubMode,
        ]);

        $club->users()->syncWithoutDetaching([
            $member->id => [
                'role' => 'member',
                'roles' => ['member'],
                'membership_status' => 'active',
            ],
        ]);

        $team = Team::create([
            'club_id' => $club->id,
            'name' => 'Lauftreff',
            'sport_type' => 'fussball',
            'join_mode' => $teamMode,
        ]);

        $team->users()->syncWithoutDetaching([
            $owner->id => ['role' => 'Coach'],
        ]);

        return [$owner, $member, $club, $team];
    }

    public function test_default_approval_required_creates_pending_join_request(): void
    {
        [$owner, $member, $club, $team] = $this->createClubAndTeam();

        $this->actingAs($member)
            ->post(route('auth.teams.join-requests.store', $team))
            ->assertRedirect();

        $this->assertFalse($team->fresh()->users()->where('users.id', $member->id)->exists());
        $this->assertDatabaseHas('team_join_requests', [
            'team_id' => $team->id,
            'user_id' => $member->id,
            'status' => 'pending',
        ]);
    }

    public function test_club_direct_join_allows_active_member_to_join_immediately_via_web_and_syncs_chat(): void
    {
        [$owner, $member, $club, $team] = $this->createClubAndTeam(
            Club::TEAM_JOIN_MODE_DIRECT_JOIN,
            Team::JOIN_MODE_INHERIT_CLUB,
        );

        $this->actingAs($member)
            ->post(route('auth.teams.join-requests.store', $team))
            ->assertRedirect();

        $this->assertDatabaseHas('team_user', [
            'team_id' => $team->id,
            'user_id' => $member->id,
            'role' => 'Player',
        ]);
        $this->assertDatabaseMissing('team_join_requests', [
            'team_id' => $team->id,
            'user_id' => $member->id,
            'status' => 'pending',
        ]);

        $conversation = Conversation::query()->where('team_id', $team->id)->where('type', 'team')->first();
        $this->assertNotNull($conversation);
        $this->assertTrue($conversation->users()->where('users.id', $member->id)->exists());

        $this->assertTrue(
            AppNotification::query()
                ->where('user_id', $owner->id)
                ->where('type', 'team.member_joined_directly')
                ->exists()
        );
    }

    public function test_team_override_blocks_direct_join_when_club_allows_direct_join(): void
    {
        [$owner, $member, $club, $team] = $this->createClubAndTeam(
            Club::TEAM_JOIN_MODE_DIRECT_JOIN,
            Team::JOIN_MODE_APPROVAL_REQUIRED,
        );

        $this->actingAs($member)
            ->post(route('auth.teams.join-requests.store', $team))
            ->assertRedirect();

        $this->assertFalse($team->fresh()->users()->where('users.id', $member->id)->exists());
        $this->assertDatabaseHas('team_join_requests', [
            'team_id' => $team->id,
            'user_id' => $member->id,
            'status' => 'pending',
        ]);
    }

    public function test_team_override_allows_direct_join_via_api_when_club_requires_approval(): void
    {
        [$owner, $member, $club, $team] = $this->createClubAndTeam(
            Club::TEAM_JOIN_MODE_APPROVAL_REQUIRED,
            Team::JOIN_MODE_DIRECT_JOIN,
        );

        Sanctum::actingAs($member);

        $this->postJson("/api/v1/teams/{$team->id}/join-requests")
            ->assertOk()
            ->assertJsonPath('data.viewer_is_member', true)
            ->assertJsonPath('data.allows_direct_join', true);

        $this->assertDatabaseHas('team_user', [
            'team_id' => $team->id,
            'user_id' => $member->id,
            'role' => 'Player',
        ]);

        $conversation = Conversation::query()->where('team_id', $team->id)->where('type', 'team')->first();
        $this->assertNotNull($conversation);
        $this->assertTrue($conversation->users()->where('users.id', $member->id)->exists());
    }

    public function test_api_approve_join_request_syncs_team_chat_members(): void
    {
        [$owner, $member, $club, $team] = $this->createClubAndTeam(
            Club::TEAM_JOIN_MODE_APPROVAL_REQUIRED,
            Team::JOIN_MODE_INHERIT_CLUB,
        );

        $joinRequest = TeamJoinRequest::create([
            'team_id' => $team->id,
            'user_id' => $member->id,
            'status' => 'pending',
        ]);

        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/teams/{$team->id}/join-requests/{$joinRequest->id}/approve")
            ->assertOk();

        $conversation = Conversation::query()->where('team_id', $team->id)->where('type', 'team')->first();
        $this->assertNotNull($conversation);
        $this->assertTrue($conversation->users()->where('users.id', $member->id)->exists());
    }
}
