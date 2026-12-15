<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AdminManagementBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function manager(array $permissions = ['users.edit', 'users.assign_roles']): User
    {
        foreach ([...$permissions, 'users.delete', 'moderation.manage', 'system.manage'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        Notification::fake();

        return $user;
    }

    private function details(User $user): array
    {
        return [
            'name' => 'Neu erfasst',
            'email' => $user->email,
            'profile_visibility' => 'public',
            'suspension_action' => '7',
            'suspension_reason' => 'Testfall',
        ];
    }

    public function test_read_only_contract_view_omits_the_owner_picker_and_unrelated_emails(): void
    {
        $viewer = $this->manager(['finance.view']);
        $thirdParty = User::factory()->create();
        $this->actingAs($viewer)->get(route('admin.operating-contracts.index'))
            ->assertOk()->assertDontSee($thirdParty->email)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('canManage', false)->has('owners', 0));
    }

    public function test_admin_cannot_delete_their_own_account_from_either_admin_route(): void
    {
        $manager = $this->manager(['users.delete']);
        foreach (['members.destroy', 'users.destroy'] as $name) {
            $this->actingAs($manager)->deleteJson(route($name, $manager))->assertForbidden();
            $this->assertModelExists($manager);
        }
    }

    public function test_removing_an_existing_role_outside_a_delegates_scope_keeps_the_profile_intact(): void
    {
        $manager = $this->manager();
        $user = User::factory()->create(['profile_visibility' => 'private', 'account_status' => 'active']);
        $role = Role::findOrCreate('records_manager', 'web');
        $role->givePermissionTo('users.delete');
        $user->assignRole($role);
        $this->actingAs($manager)->putJson(route('members.update', $user),
            $this->details($user) + ['roles' => []])->assertForbidden();
        $this->assertTrue($user->fresh()->hasRole($role));
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame('private', $user->fresh()->profile_visibility);
        Notification::assertNothingSent();
    }

    public function test_denied_role_change_does_not_change_profile_suspend_or_notify(): void
    {
        $manager = $this->manager();
        $target = User::factory()->create(['profile_visibility' => 'private', 'account_status' => 'active']);
        $role = Role::findOrCreate('restricted', 'web');
        $role->givePermissionTo('users.delete');
        $this->actingAs($manager)->putJson(route('members.update', $target),
            $this->details($target) + ['roles' => [$role->name]])->assertForbidden();
        $this->assertSame($target->name, $target->fresh()->name);
        $this->assertSame('private', $target->fresh()->profile_visibility);
        $this->assertSame('active', $target->fresh()->account_status);
        Notification::assertNothingSent();
    }

    public function test_delegated_manager_cannot_grant_missing_permissions_through_web_role_editor(): void
    {
        $manager = $this->manager();
        $role = Role::findOrCreate('team_assistant', 'web');
        $this->actingAs($manager)->putJson(route('roles.update', $role), [
            'permissions' => ['users.delete'],
        ])->assertForbidden();
        $this->assertFalse($role->fresh()->hasPermissionTo('users.delete'));
    }

    public function test_delegated_manager_cannot_grant_missing_permissions_through_mobile_role_editor(): void
    {
        $manager = $this->manager();
        $role = Role::findOrCreate('team_assistant', 'web');
        $this->actingAs($manager)->patchJson('/api/v1/admin/platform/roles/'.$role->id, [
            'permissions' => ['moderation.manage'],
        ])->assertForbidden();
        $this->assertFalse($role->fresh()->hasPermissionTo('moderation.manage'));
    }

    public function test_delegated_manager_cannot_strip_a_role_outside_their_scope(): void
    {
        $manager = $this->manager();
        $role = Role::findOrCreate('team_assistant', 'web');
        $role->givePermissionTo('users.delete');
        $this->actingAs($manager)->putJson(route('roles.update', $role), ['permissions' => []])->assertForbidden();
        $this->actingAs($manager)->patchJson('/api/v1/admin/platform/roles/'.$role->id, ['permissions' => []])->assertForbidden();
        $this->assertTrue($role->fresh()->hasPermissionTo('users.delete'));
    }

    public function test_admin_cannot_suspend_their_own_account_from_web_editor(): void
    {
        $manager = $this->manager(['users.edit', 'system.manage']);
        $this->actingAs($manager)->putJson(route('members.update', $manager), $this->details($manager))->assertUnprocessable();
        $this->assertNotSame('suspended', $manager->fresh()->account_status);
        Notification::assertNothingSent();
    }

    public function test_review_queue_filters_on_the_server_and_a_direct_link_never_opens_other_applications(): void
    {
        $manager = $this->manager(['system.manage']);
        $applicant = User::factory()->create();
        $old = UserRoleApplication::create([
            'user_id' => $applicant->id, 'type' => 'trainer', 'status' => 'approved', 'requested_at' => now()->subYear(),
        ]);
        UserRoleApplication::create([
            'user_id' => $applicant->id, 'type' => 'sponsor', 'status' => 'pending', 'requested_at' => now(),
        ]);
        foreach (User::factory()->count(26)->create() as $user) {
            UserRoleApplication::create([
                'user_id' => $user->id, 'type' => 'trainer', 'status' => 'pending', 'requested_at' => now(),
            ]);
        }
        $path = '/admin/trainer-applications';
        $this->actingAs($manager)->get($path.'?page=2')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('counts.pending', 26)
                ->where('counts.reviewed', 1)->where('applications.current_page', 2)->has('applications.data', 1));
        foreach (['application_id='.$old->id, 'query='.urlencode($applicant->email).'&status=reviewed'] as $query) {
            $this->get($path.'?'.$query)->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('applications.total', 1)
                    ->where('applications.data.0.id', $old->id));
        }
        $this->get('/admin/sponsor-applications?application_id='.$old->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('applications.total', 0));
    }

    public function test_verification_queue_can_find_an_older_registration_by_requested_number(): void
    {
        $manager = $this->manager(['system.manage']);
        $owner = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id, 'name' => 'Older', 'verification_requested_at' => now()->subYear(),
            'verification_status' => 'pending_verification', 'requested_official_club_number' => 'VR-OLD-742',
        ]);
        Club::factory()->count(101)->create(['owner_id' => $owner->id, 'verification_requested_at' => now()]);
        $this->actingAs($manager)->get('/admin/club-verifications?query=VR-OLD-742')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->where('clubs.total', 1)->where('clubs.data.0.id', $club->id));
    }
}
