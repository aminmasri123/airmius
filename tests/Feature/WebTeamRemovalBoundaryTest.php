<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\ClubMemberRemovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebTeamRemovalBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_linked_external_removal_blocks_token_acceptance_without_direct_membership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        ClubExternalMember::create([
            'club_id' => $club->id, 'created_by' => $owner->id,
            'linked_user_id' => $member->id, 'name' => $member->name,
            'email' => $member->email, 'membership_status' => 'removal_pending',
        ]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $invitation = TeamInvitation::create([
            'team_id' => $team->id, 'recipient_id' => $member->id, 'inviter_id' => $owner->id,
            'email' => $member->email, 'token' => 'synthetic-external-removal', 'role' => 'Player', 'status' => 'pending',
        ]);

        $this->actingAs($member)->getJson(route('auth.team-invitations.accept-by-token', $invitation->token))
            ->assertUnprocessable()->assertJsonValidationErrors('team');
        $this->assertDatabaseMissing('team_user', ['team_id' => $team->id, 'user_id' => $member->id]);
        $this->assertDatabaseMissing('club_user', ['club_id' => $club->id, 'user_id' => $member->id]);
        $this->assertSame('pending', $invitation->fresh()->status);
    }

    public static function actions(): array
    {
        $cases = [];
        foreach (['pending', 'objected'] as $status) {
            foreach (['send', 'invite', 'token', 'request', 'approve', 'add'] as $action) {
                $cases[] = [$status, $action, false];
                $cases[] = [$status, $action, true];
            }
        }
        return $cases;
    }

    #[DataProvider('actions')]
    public function test_pending_removal_cannot_be_bypassed_by_team_entry(string $status, string $action, bool $mobile): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $invitation = TeamInvitation::create([
            'team_id' => $team->id, 'recipient_id' => $member->id, 'inviter_id' => $owner->id,
            'email' => $member->email, 'token' => 'synthetic-removal-token', 'role' => 'Player', 'status' => 'pending',
        ]);
        $request = $action === 'request' ? null : $team->joinRequests()->create(['user_id' => $member->id, 'status' => 'pending']);
        $service = app(ClubMemberRemovalService::class);
        $removal = $service->request($club, $member, $owner, 'Synthetische Prüfung');
        if ($status === 'objected') {
            $service->respond($removal, $member, 'object', 'Synthetischer Widerspruch');
        }

        $this->actingAs(in_array($action, ['send', 'approve', 'add']) ? $owner : $member);
        $response = $mobile ? match ($action) {
            'send' => $this->postJson("/api/v1/teams/{$team->id}/invite", ['email' => $member->email, 'role' => 'Player']),
            'invite' => $this->postJson("/api/v1/team-invitations/{$invitation->id}/accept"),
            'token' => $this->postJson("/api/v1/team-invitations/token/{$invitation->token}/accept"),
            'request' => $this->postJson("/api/v1/teams/{$team->id}/join-requests"),
            'approve' => $this->postJson("/api/v1/team-join-requests/{$request->id}/approve", ['role' => 'Player']),
            'add' => $this->postJson("/api/v1/teams/{$team->id}/members", ['user_id' => $member->id, 'role' => 'Player']),
        } : match ($action) {
            'send' => $this->postJson(route('auth.teams.invite', $team), ['user_id' => $member->id, 'role' => 'Player']),
            'invite' => $this->postJson(route('auth.team-invitations.accept', $invitation)),
            'token' => $this->getJson(route('auth.team-invitations.accept-by-token', $invitation->token)),
            'request' => $this->postJson(route('auth.teams.join-requests.store', $team)),
            'approve' => $this->postJson(route('auth.team-join-requests.approve', $request), ['role' => 'Player']),
            'add' => $this->postJson(route('auth.teams.members.store', $team), ['user_id' => $member->id, 'role' => 'Player']),
        };
        $response->assertUnprocessable()->assertJsonValidationErrors('team');
        $this->assertDatabaseMissing('team_user', ['team_id' => $team->id, 'user_id' => $member->id]);
        $this->assertDatabaseHas('club_user', ['club_id' => $club->id, 'user_id' => $member->id, 'membership_status' => 'removal_'.$status]);
        $this->assertSame('pending', $invitation->fresh()->status);
        if ($request) {
            $this->assertSame('pending', $request->fresh()->status);
        } else {
            $this->assertDatabaseMissing('team_join_requests', ['team_id' => $team->id, 'user_id' => $member->id]);
        }
    }
}
