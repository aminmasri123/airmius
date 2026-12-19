<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Support\ClubAuditLog;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubAuditLogPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_owner_sees_audit_logs_in_administration_and_cockpit_with_tenant_isolation(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();

        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherOwner->id]);

        ClubAuditLog::record($club, $owner, 'club.branding.updated', $club);
        ClubAuditLog::record($club, $owner, 'club.invoice.created', $club);
        ClubAuditLog::record($otherClub, $otherOwner, 'club.branding.updated', $otherClub);

        $this->actingAs($owner)
            ->get(route('auth.clubs.administration', $club))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Clubs/Administration')
                ->where('canViewAuditLogs', true)
                ->has('auditLogs', 2)
            );

        $this->actingAs($owner)
            ->get(route('auth.club-cockpit.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/ClubCockpit/Index')
                ->has('clubs', 1)
                ->has('clubs.0.recent_audit_logs', 2)
            );
    }

    public function test_regular_club_member_cannot_see_audit_logs_in_administration(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

        ClubAuditLog::record($club, $owner, 'club.branding.updated', $club);

        $this->actingAs($member)
            ->get(route('auth.clubs.administration', $club))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Clubs/Administration')
                ->where('canViewAuditLogs', false)
                ->has('auditLogs', 0)
            );
    }

    public function test_club_manager_without_finance_permission_does_not_receive_finance_audit_logs(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($manager->id, [
            'role' => 'admin',
            'membership_status' => 'active',
            'permissions' => json_encode([
                ClubPermissions::CLUB_MANAGE => true,
                ClubPermissions::FINANCE_VIEW => false,
            ]),
        ]);

        ClubAuditLog::record($club, $owner, 'club.branding.updated', $club);
        ClubAuditLog::record($club, $owner, 'club.invoice.created', $club);

        $this->actingAs($manager)
            ->get(route('auth.clubs.administration', $club))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Clubs/Administration')
                ->where('canViewAuditLogs', true)
                ->has('auditLogs', 1)
                ->where('auditLogs.0.type', 'club.branding.updated')
            );
    }
}
