<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\ClubMemberRemovalService;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamReturnFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_invitation_explains_the_restriction_in_each_locale_without_blocking_another_club(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $invite = function (Club $club) use ($member, $owner): TeamInvitation {
            $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

            return TeamInvitation::create([
                'team_id' => Team::factory()->create(['club_id' => $club->id])->id,
                'inviter_id' => $owner->id, 'recipient_id' => $member->id, 'email' => $member->email,
                'token' => 'test-invitation-'.$club->id, 'role' => TeamRoles::PLAYER, 'status' => 'pending',
            ]);
        };
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $blocked = $invite($club);
        $allowed = $invite(Club::factory()->create(['owner_id' => $owner->id]));
        app(ClubMemberRemovalService::class)->request($club, $member, $owner, 'Synthetische Prüfung');

        $this->actingAs($member);
        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            $key = 'organization.team.membership_restricted';
            $this->assertTrue(app('translator')->hasForLocale($key, $locale));
            $reason = __($key, [], $locale);
            $this->postJson(route('auth.team-invitations.accept', $blocked), [], ['X-Locale' => $locale])
                ->assertUnprocessable()->assertJsonPath('errors.team.0', $reason);
            $this->postJson("/api/v1/team-invitations/token/{$blocked->token}/accept", [], ['X-Locale' => $locale])
                ->assertUnprocessable()->assertJsonPath('errors.team.0', $reason);
        }

        $this->postJson("/api/v1/team-invitations/{$allowed->id}/accept")->assertOk();
        $this->assertDatabaseHas('team_user', ['team_id' => $allowed->team_id, 'user_id' => $member->id]);
        $this->assertDatabaseMissing('team_user', ['team_id' => $blocked->team_id, 'user_id' => $member->id]);
        $this->assertSame('pending', $blocked->fresh()->status);
    }

    public function test_api_return_after_leaving_requires_renewed_approval_and_preserves_club_membership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
        ]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $teamUrl = "/api/v1/teams/{$team->id}";
        $criteria = ['team_id' => $team->id, 'user_id' => $member->id];

        foreach (['entry', 'return'] as $attempt) {
            Sanctum::actingAs($member);
            $this->getJson($teamUrl)->assertOk()->assertJsonPath('data.can_request_join', true);
            $response = $this->postJson($teamUrl.'/join-requests')
                ->assertCreated()->assertJsonPath('data.can_request_join', false);
            $requestId = $response->json('data.viewer_pending_join_request_id');
            $this->assertNotNull($requestId);
            $this->assertDatabaseHas('team_join_requests', $criteria + [
                'id' => $requestId, 'status' => 'pending', 'responded_at' => null,
            ]);
            $this->postJson($teamUrl.'/join-requests')->assertUnprocessable()->assertJsonValidationErrors('team');
            $this->assertDatabaseMissing('team_user', $criteria);

            Sanctum::actingAs($owner);
            $this->postJson($teamUrl."/join-requests/{$requestId}/approve")->assertOk();
            $this->assertDatabaseHas('team_join_requests', $criteria + ['id' => $requestId, 'status' => 'accepted']);
            $this->assertDatabaseHas('team_user', $criteria + ['role' => TeamRoles::PLAYER]);
            $this->assertSame(1, DB::table('team_user')->where($criteria)->count());

            Sanctum::actingAs($member);
            $this->getJson($teamUrl)->assertOk()->assertJsonPath('data.can_request_join', false)
                ->assertJsonPath('data.viewer_pending_join_request_id', null);
            if ($attempt === 'entry') {
                $this->deleteJson($teamUrl."/members/{$member->id}")->assertSuccessful();
                $this->assertDatabaseMissing('team_user', $criteria);
            }
            $this->assertDatabaseHas('club_user', [
                'user_id' => $member->id, 'club_id' => $club->id, 'membership_status' => 'active', 'role' => 'member',
            ]);
        }
    }
}
