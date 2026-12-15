<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\User;
use App\Services\SponsorOrganizationService;
use App\Services\SponsorProfileReviewService;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SponsorTeamAndReviewTest extends TestCase
{
    use RefreshDatabase;

    private Sponsor $company;
    private User $owner;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed(RolesPermissionsSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole('sponsor');
        $this->company = Sponsor::create([
            'scope' => 'platform', 'name' => 'Team QA', 'owner_user_id' => $this->owner->id,
            'verification_status' => 'pending_review',
        ]);
        $this->membership($this->owner, 'owner');
        $this->member = User::factory()->create();
    }

    private function membership(User $user, string $role): SponsorMembership
    {
        return SponsorMembership::create([
            'sponsor_id' => $this->company->id, 'user_id' => $user->id, 'email' => $user->email,
            'role' => $role, 'status' => 'active', 'accepted_at' => now(),
        ]);
    }

    private function loginAs(User $user): void
    {
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    public static function clients(): array
    {
        return [
            'web' => ['/sponsor-cockpit/team', '/admin/sponsors'],
            'app' => ['/api/v1/sponsor-workspace/team', '/api/v1/sponsor-management'],
        ];
    }

    #[DataProvider('clients')]
    public function test_team_invitation_role_transfer_and_removal(string $url, string $profiles): void
    {
        $service = app(SponsorOrganizationService::class);
        $input = ['sponsor_id' => $this->company->id, 'email' => $this->member->email, 'role' => 'viewer'];
        $this->loginAs($this->owner);
        $id = $this->postJson($url, $input)->assertOk()->json('data.id');
        $this->assertNotNull($id);
        $this->assertNull($service->role($this->member, $this->company));
        $this->assertSame([$id], $service->pendingInvitations($this->member)->modelKeys());
        $this->loginAs(User::factory()->create());
        $this->postJson("$url/$id/accept")->assertForbidden();
        $this->postJson("$url/$id/decline")->assertForbidden();
        $this->loginAs($this->member);
        $this->postJson("$url/$id/decline")->assertOk();
        $this->assertFalse($service->canAccess($this->member));
        $this->loginAs($this->owner);
        $id = $this->postJson($url, $input)->assertOk()->json('data.id');
        $this->postJson("$url/$id/transfer-ownership", ['confirmed' => true])->assertUnprocessable();
        $this->loginAs($this->member);
        $this->postJson("$url/$id/accept")->assertOk();
        $this->postJson("$url/$id/accept")->assertConflict();
        $this->assertSame('viewer', $service->role($this->member, $this->company));
        $this->patchJson("$url/$id", ['confirmed' => true, 'role' => 'finance'])->assertForbidden();
        $this->loginAs($this->owner);
        $this->patchJson("$url/$id", ['role' => 'finance'])->assertUnprocessable();
        $this->patchJson("$url/$id", ['confirmed' => true, 'role' => 'finance'])->assertOk();
        $this->assertTrue($service->can($this->member, $this->company, 'finance'));
        $this->postJson("$url/$id/transfer-ownership", ['confirmed' => true])->assertOk();
        $this->assertSame($this->member->id, $this->company->refresh()->owner_user_id);
        $this->assertSame('administrator', $service->role($this->owner, $this->company));
        $this->assertFalse($service->can($this->owner, $this->company, 'finance'));
        $this->assertDatabaseHas('notifications', ['type' => 'sponsor.ownership_transferred', 'user_id' => $this->member->id]);
        $old = $this->company->memberships()->where('user_id', $this->owner->id)->sole();
        $this->loginAs($this->member);
        $this->deleteJson("$url/{$old->id}", ['confirmed' => false])->assertUnprocessable();
        $this->deleteJson("$url/{$old->id}", ['confirmed' => true])->assertOk();
        $this->assertFalse($service->canAccess($this->owner));
        $this->assertSame(1, $this->company->memberships()->count());
        $this->assertSame(1, $this->company->activityLogs()->where('action', 'member.joined')->count());
    }

    #[DataProvider('clients')]
    public function test_review_requires_an_independent_decision_and_notifies_the_owner_once(string $team, string $profiles): void
    {
        $url = "$profiles/{$this->company->id}/review";
        $this->loginAs($this->member);
        $this->postJson($url, ['decision' => 'verified'])->assertForbidden();
        $this->owner->givePermissionTo('system.manage');
        $this->loginAs($this->owner);
        $this->postJson($url, ['decision' => 'verified'])->assertUnprocessable();
        $reviewer = User::factory()->create();
        $reviewer->givePermissionTo('system.manage');
        $this->loginAs($reviewer);
        $this->postJson($url, ['decision' => 'rejected', 'note' => '  '])->assertUnprocessable();
        $response = $this->postJson($url, ['decision' => 'rejected', 'note' => 'Adresse fehlt']);
        str_starts_with($url, '/api/') ? $response->assertOk() : $response->assertRedirect();
        $this->assertSame('rejected', $this->company->refresh()->verification_status);
        $this->postJson($url, ['decision' => 'verified'])->assertUnprocessable();
        $notice = Notification::where('user_id', $this->owner->id)->where('type', 'sponsor.profile_review_decided')->sole();
        $this->assertSame('Adresse fehlt', $notice->data['verification_note']);
        $this->assertSame($this->company->id, $notice->data['sponsor_id']);
        $this->assertSame(1, $this->company->activityLogs()->where('action', 'profile.reviewed')->count());
    }

    public function test_a_second_review_bound_before_the_first_decision_cannot_reverse_it(): void
    {
        $service = app(SponsorProfileReviewService::class);
        $snapshot = $this->company->fresh();
        $service->decide($this->company, $this->member, 'verified', null);
        try {
            $service->decide($snapshot, User::factory()->create(), 'rejected', 'Alte Antwort');
            $this->fail('A completed review was overwritten.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('decision', $error->errors());
        }
        $this->assertSame('verified', $snapshot->refresh()->verification_status);
        $this->assertSame(1, $snapshot->activityLogs()->where('action', 'profile.reviewed')->count());
    }

    public function test_a_changed_email_does_not_duplicate_the_old_owner_or_pass_their_access_to_another_account(): void
    {
        $service = app(SponsorOrganizationService::class);
        $old = $this->owner->email;
        $this->owner->update(['email' => 'new-owner@example.test']);
        $other = User::factory()->create(['email' => $old]);
        $service->transferOwnership($this->owner, $this->membership($this->member, 'viewer'), true);
        $this->assertSame(2, $this->company->memberships()->count());
        $this->assertSame(1, $this->company->memberships()->where('role', 'owner')->count());
        $this->assertFalse($service->canAccess($other));
        $this->assertNull($service->role($other, $this->company->refresh()));
        $this->assertSame('administrator', $service->role($this->owner, $this->company));
    }

    public function test_a_membership_belongs_to_the_original_account_after_a_change_of_address(): void
    {
        $service = app(SponsorOrganizationService::class);
        $this->membership($this->member, 'finance');
        $previous = $this->member->email;
        $this->member->update(['email' => 'new-member@example.test']);
        $other = User::factory()->create(['email' => $previous]);
        $this->assertTrue($service->can($this->member, $this->company, 'finance'));
        $this->assertFalse($service->canAccess($other));
        $this->assertNull($service->role($other, $this->company));
        $this->assertEmpty($service->organizations($other));
    }

    public function test_a_pending_invitation_bound_to_an_account_cannot_move_to_the_next_holder_of_its_email(): void
    {
        $service = app(SponsorOrganizationService::class);
        $pending = $service->invite($this->owner, $this->company, $this->member->email, 'finance');
        $this->member->update(['email' => 'changed-member@example.test']);
        $next = User::factory()->create(['email' => $pending->email]);
        $this->loginAs($next);
        $this->postJson("/api/v1/sponsor-workspace/team/{$pending->id}/accept")->assertForbidden();
        $this->assertEmpty($service->pendingInvitations($next));
        $this->assertFalse($service->canAccess($next));
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_inviting_a_person_before_registration_still_works_for_the_matching_address(): void
    {
        $service = app(SponsorOrganizationService::class);
        $pending = $service->invite($this->owner, $this->company, 'Later@example.test', 'viewer');
        $this->assertNull($pending->user_id);
        $next = User::factory()->create(['email' => 'later@example.test']);
        $this->assertTrue($service->canAccess($next));
        $this->assertSame([$pending->id], $service->pendingInvitations($next)->modelKeys());
        $this->loginAs($next);
        $this->postJson("/api/v1/sponsor-workspace/team/{$pending->id}/accept")->assertOk();
        $this->assertSame('viewer', $service->role($next, $this->company));
    }

    public function test_a_global_reviewer_is_not_the_previous_owner_during_a_transfer(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        $target = $this->membership($this->member, 'finance');
        $this->loginAs($admin);
        $this->postJson("/api/v1/sponsor-workspace/team/{$target->id}/transfer-ownership", ['confirmed' => true])->assertForbidden();
        $this->assertSame($this->owner->id, $this->company->refresh()->owner_user_id);
        $this->assertSame(1, $this->company->memberships()->where('role', 'owner')->count());
        $this->assertFalse($this->company->memberships()->where('user_id', $admin->id)->exists());
    }

    public function test_after_transfer_the_old_approved_application_does_not_create_a_second_company(): void
    {
        $service = app(SponsorOrganizationService::class);
        $application = \App\Models\UserRoleApplication::create([
            'user_id' => $this->owner->id, 'type' => 'sponsor', 'status' => 'approved',
            'application_data' => ['company_name' => 'Team QA', 'country_code' => 'DE'],
            'requested_at' => now()->subDay(), 'reviewed_at' => now()->subHour(),
        ]);
        $service->createForApprovedApplication($application);
        $service->transferOwnership($this->owner, $this->membership($this->member, 'viewer'), true);
        $workspace = app(\App\Services\SponsorWorkspaceService::class)->payload($this->owner->fresh());
        $this->assertDatabaseCount('sponsors', 1);
        $this->assertSame($this->company->id, $workspace['current_organization']['id']);
        $this->assertSame('administrator', $workspace['current_organization']['role']);
        $this->assertFalse($workspace['capabilities']['manage_finance']);
    }

    #[DataProvider('clients')]
    public function test_profile_edit_cannot_approve_the_owners_own_company(string $team, string $profiles): void
    {
        $this->owner->givePermissionTo('system.manage');
        $this->loginAs($this->owner);
        $this->putJson("$profiles/{$this->company->id}", [
            'name' => $this->company->name, 'scope' => 'platform', 'verification_status' => 'verified',
        ])->assertUnprocessable();
        $this->assertSame('pending_review', $this->company->fresh()->verification_status);
    }

    public function test_a_change_bound_before_an_ownership_transfer_cannot_overwrite_the_new_owner(): void
    {
        $service = app(SponsorOrganizationService::class);
        $target = $this->membership($this->member, 'viewer');
        $stale = $target->fresh('sponsor');
        $service->transferOwnership($this->owner, $target, true);

        foreach (['role', 'remove'] as $action) {
            try {
                if ($action === 'role') {
                    $service->updateRole($this->owner, $stale, 'finance');
                } else {
                    $service->remove($this->owner, $stale, true);
                }
                $this->fail('A stale request changed the new owner');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                $this->assertSame(422, $error->getStatusCode());
            }
            $this->assertSame('owner', $target->fresh()->role);
        }
    }

    public function test_two_administrators_cannot_change_or_remove_each_other(): void
    {
        $this->membership($this->member, 'administrator');
        $other = $this->membership(User::factory()->create(), 'administrator');
        $url = "/api/v1/sponsor-workspace/team/{$other->id}";
        $this->loginAs($this->member);
        $this->deleteJson($url, ['confirmed' => true])->assertForbidden();
        $this->patchJson($url, ['role' => 'viewer', 'confirmed' => true])->assertForbidden();
        $this->assertSame('administrator', $other->refresh()->role);
    }
}
