<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubPermissionDelegation;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ClubAdministrationMembersPayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_administration_payload_includes_member_avatars_active_roles_and_delegations(): void
    {
        $owner = User::factory()->create(['name' => 'Alpha Owner']);
        $member = User::factory()->create([
            'name' => 'Beta Coach',
            'profile_photo_path' => 'profile-photos/beta-coach.jpg',
        ]);

        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'is_official' => true,
        ]);

        $club->users()->attach($member->id, ['role' => 'member']);

        $activeRole = ClubRoleDefinition::query()->create([
            'club_id' => $club->id,
            'key' => 'treasurer',
            'name' => 'Kassenwart',
            'permissions' => [ClubPermissions::FINANCE_VIEW],
            'is_active' => true,
        ]);

        $inactiveRole = ClubRoleDefinition::query()->create([
            'club_id' => $club->id,
            'key' => 'archived_role',
            'name' => 'Inaktive Rolle',
            'permissions' => [ClubPermissions::FINANCE_VIEW],
            'is_active' => false,
        ]);

        ClubRoleAssignment::query()->create([
            'club_id' => $club->id,
            'user_id' => $member->id,
            'club_role_definition_id' => $activeRole->id,
            'scope_type' => 'club',
            'scope_id' => null,
        ]);

        ClubRoleAssignment::query()->create([
            'club_id' => $club->id,
            'user_id' => $member->id,
            'club_role_definition_id' => $inactiveRole->id,
            'scope_type' => 'club',
            'scope_id' => null,
        ]);

        ClubPermissionDelegation::query()->create([
            'club_id' => $club->id,
            'grantor_user_id' => $owner->id,
            'grantee_user_id' => $member->id,
            'permissions' => [ClubPermissions::MEMBERS_MANAGE],
            'scope_type' => 'club',
            'scope_id' => null,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
        ]);

        ClubPermissionDelegation::query()->create([
            'club_id' => $club->id,
            'grantor_user_id' => $owner->id,
            'grantee_user_id' => $member->id,
            'permissions' => [ClubPermissions::MEMBERS_MANAGE],
            'scope_type' => 'club',
            'scope_id' => null,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDay(),
        ]);

        $this->actingAs($owner)
            ->get(route('auth.clubs.administration', $club))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/Dashboard/Clubs/Administration')
                ->has('administrationMembers', 2)
                ->where('administrationMembers.1.id', $member->id)
                ->where('administrationMembers.1.profile_photo_url', fn (string $url) => str_contains($url, 'profile-photos/beta-coach.jpg'))
                ->where('administrationMembers.1.profile_photo_thumb', fn (string $url) => str_contains($url, 'profile-photos/beta-coach.jpg'))
                ->where('administrationMembers.1.active_delegations_count', 1)
                ->has('administrationMembers.1.assigned_roles', 1)
                ->where('administrationMembers.1.assigned_roles.0.name', 'Kassenwart')
            );
    }

    public function test_regular_member_does_not_receive_administration_members_and_outsider_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'is_official' => true,
        ]);

        $club->users()->attach($member->id, ['role' => 'member']);

        $this->actingAs($member)
            ->get(route('auth.clubs.administration', $club))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/Dashboard/Clubs/Administration')
                ->has('administrationMembers', 0)
            );

        $this->actingAs($outsider)
            ->get(route('auth.clubs.administration', $club))
            ->assertForbidden();
    }
}
