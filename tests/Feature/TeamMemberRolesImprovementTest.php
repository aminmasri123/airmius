<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\TeamResource;
use App\Models\Club;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamRoleOfferService;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamMemberRolesImprovementTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignable_team_roles_include_assistant_coach_and_team_manager_and_exclude_club_president(): void
    {
        $assignable = TeamRoles::all();

        $this->assertContains(TeamRoles::COACH, $assignable);
        $this->assertContains(TeamRoles::ASSISTANT_COACH, $assignable);
        $this->assertContains(TeamRoles::TEAM_MANAGER, $assignable);
        $this->assertContains(TeamRoles::CAPTAIN, $assignable);
        $this->assertContains(TeamRoles::PLAYER, $assignable);
        $this->assertContains(TeamRoles::TREASURER, $assignable);
        $this->assertContains(TeamRoles::PARENT_CONTACT, $assignable);
        $this->assertNotContains(TeamRoles::CLUB_PRESIDENT, $assignable);
    }

    public function test_multi_role_membership_preserves_player_role_when_becoming_captain_or_treasurer(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'roles' => json_encode(['owner'])]]);
        $club->users()->attach($player->id, ['role' => 'member', 'roles' => json_encode(['member'])]);

        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($player->id, [
            'role' => TeamRoles::PLAYER,
            'roles' => json_encode([TeamRoles::PLAYER]),
        ]);

        $service = app(TeamRoleOfferService::class);
        $offer = $service->change($team, $owner, $player, TeamRoles::TREASURER);

        $this->assertNotNull($offer);
        $service->respond($offer, $player, 'accept');

        $pivot = $team->users()->whereKey($player->id)->first()->pivot;
        $roles = TeamRoles::memberRoles($pivot);

        $this->assertSame(TeamRoles::TREASURER, $pivot->role);
        $this->assertContains(TeamRoles::TREASURER, $roles);
        $this->assertContains(TeamRoles::PLAYER, $roles);
        $this->assertTrue(TeamRoles::hasAnyRole($team, $player, [TeamRoles::PLAYER]));
        $this->assertTrue(TeamRoles::hasAnyRole($team, $player, TeamRoles::TEAM_FINANCE_ROLES));
    }

    public function test_treasurer_and_captain_do_not_receive_coaching_exercise_or_leadership_permissions(): void
    {
        $owner = User::factory()->create();
        $treasurer = User::factory()->create();
        $captain = User::factory()->create();
        $assistantCoach = User::factory()->create();

        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'roles' => json_encode(['owner'])]]);
        $club->users()->attach($treasurer->id, ['role' => 'member', 'roles' => json_encode(['member'])]);
        $club->users()->attach($captain->id, ['role' => 'member', 'roles' => json_encode(['member'])]);
        $club->users()->attach($assistantCoach->id, ['role' => 'trainer', 'roles' => json_encode(['trainer'])]);

        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($treasurer->id, ['role' => TeamRoles::TREASURER, 'roles' => json_encode([TeamRoles::TREASURER, TeamRoles::PLAYER])]);
        $team->users()->attach($captain->id, ['role' => TeamRoles::CAPTAIN, 'roles' => json_encode([TeamRoles::CAPTAIN, TeamRoles::PLAYER])]);
        $team->users()->attach($assistantCoach->id, ['role' => TeamRoles::ASSISTANT_COACH, 'roles' => json_encode([TeamRoles::ASSISTANT_COACH])]);

        $this->assertFalse(TeamRoles::hasAnyRole($team, $treasurer, TeamRoles::TEAM_COACHING_ROLES));
        $this->assertFalse(TeamRoles::hasAnyRole($team, $captain, TeamRoles::TEAM_LEADERSHIP_ROLES));
        $this->assertTrue(TeamRoles::hasAnyRole($team, $assistantCoach, TeamRoles::TEAM_COACHING_ROLES));
        $this->assertTrue(TeamRoles::hasAnyRole($team, $assistantCoach, TeamRoles::TEAM_LEADERSHIP_ROLES));
        $this->assertFalse(TeamResource::canCreateTrainingExercises($team, $treasurer));
        $this->assertFalse(TeamResource::canCreateTrainingExercises($team, $captain));
    }

    public function test_member_can_receive_and_hold_player_captain_and_treasurer_roles_simultaneously(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'roles' => json_encode(['owner'])]]);
        $club->users()->attach($member->id, ['role' => 'member', 'roles' => json_encode(['member'])]);
        $club->users()->attach($outsider->id, ['role' => 'member', 'roles' => json_encode(['member'])]);

        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member->id, [
            'role' => TeamRoles::PLAYER,
            'roles' => json_encode([TeamRoles::PLAYER]),
        ]);
        $team->users()->attach($outsider->id, [
            'role' => TeamRoles::PLAYER,
            'roles' => json_encode([TeamRoles::PLAYER]),
        ]);

        // Unauthorized member cannot assign multiple roles
        $this->actingAs($outsider)
            ->putJson(route('auth.teams.members.update', [$team, $member]), [
                'roles' => [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            ])
            ->assertForbidden();
        $this->assertDatabaseCount('team_role_offers', 0);

        // Owner assigns Player + Captain + Treasurer simultaneously via web route
        $this->actingAs($owner)
            ->put(route('auth.teams.members.update', [$team, $member]), [
                'roles' => [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $offer = \App\Models\TeamRoleOffer::latest('id')->firstOrFail();
        $this->assertSame(TeamRoles::CAPTAIN, $offer->role);
        $this->assertEqualsCanonicalizing(
            [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            $offer->roles
        );

        // Until accepted, member remains Player only
        $pivotBefore = $team->users()->whereKey($member->id)->first()->pivot;
        $this->assertSame([TeamRoles::PLAYER], TeamRoles::memberRoles($pivotBefore));

        // Member accepts offer -> all three roles become active
        $this->actingAs($member)
            ->post(route('auth.team-role-offers.respond', [$offer, 'accept']))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pivotAfter = $team->users()->whereKey($member->id)->first()->pivot;
        $activeRoles = TeamRoles::memberRoles($pivotAfter);
        $this->assertSame(TeamRoles::CAPTAIN, $pivotAfter->role);
        $this->assertEqualsCanonicalizing(
            [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            $activeRoles
        );
        $this->assertTrue(TeamRoles::hasAnyRole($team, $member, [TeamRoles::PLAYER]));
        $this->assertTrue(TeamRoles::hasAnyRole($team, $member, [TeamRoles::CAPTAIN]));
        $this->assertTrue(TeamRoles::hasAnyRole($team, $member, [TeamRoles::TREASURER]));

        // Revoking only Treasurer takes effect immediately while keeping Player + Captain
        $this->actingAs($owner)
            ->put(route('auth.teams.members.update', [$team, $member]), [
                'roles' => [TeamRoles::PLAYER, TeamRoles::CAPTAIN],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pivotRevoked = $team->users()->whereKey($member->id)->first()->pivot;
        $this->assertEqualsCanonicalizing(
            [TeamRoles::PLAYER, TeamRoles::CAPTAIN],
            TeamRoles::memberRoles($pivotRevoked)
        );
        $this->assertFalse(TeamRoles::hasAnyRole($team, $member, [TeamRoles::TREASURER]));
    }

    public function test_external_squad_members_can_receive_and_update_multiple_roles_and_appear_on_team_profile(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'roles' => json_encode(['owner'])]]);
        $club->users()->attach($outsider->id, ['role' => 'member', 'roles' => json_encode(['member'])]);

        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($outsider->id, [
            'role' => TeamRoles::PLAYER,
            'roles' => json_encode([TeamRoles::PLAYER]),
        ]);

        $external = \App\Models\ClubExternalMember::create([
            'club_id' => $club->id,
            'name' => 'Max Extern',
            'email' => 'max.extern@example.test',
            'membership_status' => 'active',
        ]);

        // Owner adds external member with initial role Captain
        $this->actingAs($owner)
            ->post(route('auth.teams.external-members.store', $team), [
                'club_external_member_id' => $external->id,
                'role' => TeamRoles::CAPTAIN,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pivotAfterAdd = $team->externalMembers()->whereKey($external->id)->firstOrFail()->pivot;
        $this->assertSame(TeamRoles::CAPTAIN, $pivotAfterAdd->role);
        $this->assertSame([TeamRoles::CAPTAIN], TeamRoles::memberRoles($pivotAfterAdd));

        // Unauthorized member cannot update external member roles
        $this->actingAs($outsider)
            ->putJson(route('auth.teams.external-members.update', [$team, $external]), [
                'roles' => [TeamRoles::PLAYER, TeamRoles::TREASURER],
            ])
            ->assertForbidden();

        // Owner updates external member to Player + Captain + Treasurer
        $this->actingAs($owner)
            ->put(route('auth.teams.external-members.update', [$team, $external]), [
                'roles' => [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $pivotAfterUpdate = $team->externalMembers()->whereKey($external->id)->firstOrFail()->pivot;
        $this->assertSame(TeamRoles::CAPTAIN, $pivotAfterUpdate->role);
        $this->assertEqualsCanonicalizing(
            [TeamRoles::PLAYER, TeamRoles::CAPTAIN, TeamRoles::TREASURER],
            TeamRoles::memberRoles($pivotAfterUpdate)
        );

        // External member and roles are exposed on the Team Profile for internal viewers
        $this->actingAs($outsider)
            ->get(route('auth.teams.show', $team))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('teamProfile.external_members', 1)
                ->where('teamProfile.external_members.0.name', 'Max Extern')
                ->where('teamProfile.external_members.0.pivot.role', TeamRoles::CAPTAIN)
            );
    }
}
