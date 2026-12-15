<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeamEntryPreservesClubMembershipTest extends TestCase
{
    use RefreshDatabase;

    public static function entryMethods(): array
    {
        return [['invitation'], ['token'], ['join-request'], ['app-invitation'], ['app-token'], ['app-join-request']];
    }

    #[DataProvider('entryMethods')]
    public function test_team_entry_preserves_existing_club_role_and_join_date(string $method): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, [
            'role' => 'trainer', 'roles' => ['trainer'],
            'membership_status' => 'active', 'joined_on' => '2025-03-01',
        ]);
        $team = Team::factory()->create(['club_id' => $club->id]);

        if (str_starts_with($method, 'app-')) {
            if ($method === 'app-join-request') {
                $this->actingAs($member)->postJson("/api/v1/teams/{$team->id}/join-requests")->assertSuccessful();
                $request = $team->joinRequests()->where('user_id', $member->id)->firstOrFail();
                $this->actingAs($owner)->postJson("/api/v1/team-join-requests/{$request->id}/approve", ['role' => 'Player'])->assertSuccessful();
            } else {
                $this->actingAs($owner)->postJson("/api/v1/teams/{$team->id}/invite", [
                    'email' => $member->email, 'role' => 'Player',
                ])->assertSuccessful();
                $invitation = TeamInvitation::where('team_id', $team->id)->firstOrFail();
                $url = $method === 'app-token'
                    ? "/api/v1/team-invitations/token/{$invitation->token}/accept"
                    : "/api/v1/team-invitations/{$invitation->id}/accept";
                $this->actingAs($outsider)->postJson($url)->assertForbidden();
                $this->actingAs($member)->postJson($url)->assertSuccessful();
            }
        } elseif ($method !== 'join-request') {
            $this->actingAs($owner)->post(route('auth.teams.invite', $team), [
                'user_id' => $member->id, 'role' => 'Player',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $invitation = TeamInvitation::where('team_id', $team->id)->firstOrFail();
            if ($method === 'token') {
                $this->actingAs($outsider)->get(route('auth.team-invitations.accept-by-token', $invitation->token))
                    ->assertForbidden();
                $this->actingAs($member)->get(route('auth.team-invitations.accept-by-token', $invitation->token))
                    ->assertRedirect()->assertSessionHasNoErrors();
            } else {
                $this->actingAs($outsider)->postJson(route('auth.team-invitations.accept', $invitation))
                    ->assertForbidden();
                $this->actingAs($member)->post(route('auth.team-invitations.accept', $invitation))
                    ->assertRedirect()->assertSessionHasNoErrors();
            }
        } else {
            $this->actingAs($member)->post(route('auth.teams.join-requests.store', $team))
                ->assertRedirect()->assertSessionHasNoErrors();
            $request = $team->joinRequests()->where('user_id', $member->id)->firstOrFail();
            $this->actingAs($outsider)->postJson(route('auth.team-join-requests.approve', $request), ['role' => 'Player'])
                ->assertForbidden();
            $this->actingAs($owner)->post(route('auth.team-join-requests.approve', $request), ['role' => 'Player'])
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertDatabaseHas('team_user', ['team_id' => $team->id, 'user_id' => $member->id, 'role' => 'Player']);
        $membership = $club->users()->where('users.id', $member->id)->firstOrFail()->pivot;
        $this->assertSame('trainer', $membership->role);
        $this->assertSame(['trainer'], $membership->roles);
        $this->assertSame('active', $membership->membership_status);
        $this->assertSame('2025-03-01', $membership->joined_on);
    }
}
