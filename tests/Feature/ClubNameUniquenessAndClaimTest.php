<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubNameClaim;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ClubNameUniquenessAndClaimTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesPermissionsSeeder::class);
    }

    public function test_registering_two_clubs_keeps_both_available_on_teams_page(): void
    {
        $owner = User::factory()->create();
        $owner->givePermissionTo(['clubs.create', 'teams.view']);

        $this->actingAs($owner)
            ->post(route('auth.clubs.store'), [
                'name' => 'Oeconomos',
                'country' => 'DE',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('auth.clubs.store'), [
                'name' => 'X-Lauf',
                'country' => 'DE',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->get(route('auth.teams.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Teams/Index')
                ->has('clubs', 2)
                ->where('workspaceContext.clubs', fn ($clubs) => collect($clubs)->pluck('name')->sort()->values()->all() === ['Oeconomos', 'X-Lauf'])
                ->where('workspaceContext.current.name', 'X-Lauf')
            );
    }

    public function test_club_name_is_unique_case_insensitively_across_web_and_api_and_released_when_rejected(): void
    {
        $ownerA = User::factory()->create();
        $ownerA->givePermissionTo(['clubs.create']);
        $ownerB = User::factory()->create();
        $ownerB->givePermissionTo(['clubs.create']);
        $admin = $this->hardenedStaff(['system.manage']);

        $existing = Club::factory()->create([
            'name' => 'Laufgemeinschaft Saarbrücken',
            'owner_id' => $ownerA->id,
            'verification_status' => 'pending_verification',
        ]);

        // Web duplicate (different case + extra spaces)
        $this->actingAs($ownerB)
            ->post(route('auth.clubs.store'), [
                'name' => '  laufgemeinschaft   saarbrücken ',
                'country' => 'DE',
            ])
            ->assertSessionHasErrors(['name', 'club_name_taken']);

        // API duplicate returns 422 with machine-readable code
        Sanctum::actingAs($ownerB);
        $this->postJson('/api/v1/clubs', [
            'name' => 'LAUFGEMEINSCHAFT SAARBRÜCKEN',
            'country' => 'DE',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'club_name_taken')
            ->assertJsonValidationErrors(['name']);

        // Rejecting the existing club releases the name
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.club-verifications.reject', $existing), [
                'verification_notes' => 'Nicht nachgewiesen.',
            ])
            ->assertRedirect();

        $existing->refresh();
        $this->assertNull($existing->normalized_name);

        // Now ownerB can register the released name
        Sanctum::actingAs($ownerB);
        $this->postJson('/api/v1/clubs', [
            'name' => 'Laufgemeinschaft Saarbrücken',
            'country' => 'DE',
        ])->assertCreated();

        // Admin cannot re-approve the rejected club while another active/pending club holds the name
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.club-verifications.approve', $existing), [
                'verification_notes' => 'Versuch',
            ])
            ->assertStatus(422);
    }

    public function test_claim_submission_proof_isolation_moderator_review_and_admin_rename_flow(): void
    {
        Storage::fake('local');

        $existingOwner = User::factory()->create();
        $claimant = User::factory()->create();
        $claimant->givePermissionTo(['clubs.create']);
        $bystander = User::factory()->create();
        $moderator = $this->hardenedStaff(['moderation.manage']);
        $admin = $this->hardenedStaff(['system.manage']);

        $existingClub = Club::factory()->create([
            'name' => 'Laufgemeinschaft Saarbrücken',
            'owner_id' => $existingOwner->id,
            'verification_status' => 'verified',
        ]);

        // Submit claim with proof PDF
        $proof = UploadedFile::fake()->create('vereinsregister.pdf', 120, 'application/pdf');
        $this->actingAs($claimant)
            ->post(route('auth.club-name-claims.store'), [
                'claimed_name' => 'Laufgemeinschaft Saarbrücken',
                'reason' => 'Wir sind der eingetragene Verein laut Amtsgericht Saarbrücken.',
                'registry_authority' => 'Amtsgericht Saarbrücken',
                'registry_number' => 'VR 4711',
                'proof' => $proof,
            ])
            ->assertRedirect();

        $claim = ClubNameClaim::query()->firstOrFail();
        $this->assertSame($existingClub->id, $claim->existing_club_id);
        $this->assertSame(ClubNameClaim::STATUS_OPEN, $claim->status);
        Storage::disk('local')->assertExists($claim->proof_path);

        // Existing owner is NOT notified on unreviewed claim submission
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $existingOwner->id,
            'type' => 'club.name_claim.submitted',
        ]);
        // Moderator & admin ARE notified
        $this->assertDatabaseHas('notifications', [
            'user_id' => $moderator->id,
            'type' => 'club.name_claim.submitted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'club.name_claim.submitted',
        ]);

        // Duplicate open claim from same user is rejected
        $this->actingAs($claimant)
            ->post(route('auth.club-name-claims.store'), [
                'claimed_name' => 'laufgemeinschaft saarbrücken',
                'reason' => 'Zweiter Versuch mit gleicher Begründung.',
            ])
            ->assertSessionHasErrors(['claimed_name']);

        // Proof download authorization
        $this->actingAs($bystander)->get(route('auth.club-name-claims.proof', $claim))->assertForbidden();
        $this->actingAs($existingOwner)->get(route('auth.club-name-claims.proof', $claim))->assertForbidden();
        $this->actingAs($claimant)->get(route('auth.club-name-claims.proof', $claim))->assertOk();
        $this->actingAs($moderator)->get(route('auth.club-name-claims.proof', $claim))->assertOk();
        $this->actingAs($admin)->get(route('auth.club-name-claims.proof', $claim))->assertOk();

        // Moderator can open claims tab and review, but cannot rename club
        $this->actingAs($moderator)
            ->get(route('admin.club-verifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Admin/ClubVerifications/Index')
                ->where('activeTab', 'claims')
                ->where('canManageVerifications', false)
                ->where('canReviewNameClaims', true)
                ->where('canRenameClaimedClubs', false)
                ->has('claims.data', 1)
            );

        $this->actingAs($moderator)
            ->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.club-name-claims.review', $claim), [
                'status' => ClubNameClaim::STATUS_IN_REVIEW,
                'decision_reason' => 'Wir prüfen euren Registerauszug.',
                'admin_note' => 'Registerauszug plausibel.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('club_name_claims', [
            'id' => $claim->id,
            'status' => ClubNameClaim::STATUS_IN_REVIEW,
            'reviewed_by' => $moderator->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $claimant->id,
            'type' => 'club.name_claim.updated',
        ]);

        $this->actingAs($moderator)
            ->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.club-name-claims.rename-club', $claim), [
                'new_name' => 'Alter Verein Temp',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('authorization');

        // Admin renames existing club -> frees name & notifies existing owner
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->put(route('admin.club-name-claims.rename-club', $claim), [
                'new_name' => 'Laufgruppe Saarbrücken (Alt)',
                'decision_reason' => 'Registerauszug bestätigt.',
            ])
            ->assertRedirect();

        $existingClub->refresh();
        $claim->refresh();
        $this->assertSame('Laufgruppe Saarbrücken (Alt)', $existingClub->name);
        $this->assertSame(ClubNameClaim::STATUS_RESOLVED, $claim->status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $existingOwner->id,
            'type' => 'club.name_claim.club_renamed',
        ]);

        // Claimant can now register the freed club name
        Sanctum::actingAs($claimant);
        $this->postJson('/api/v1/clubs', [
            'name' => 'Laufgemeinschaft Saarbrücken',
            'country' => 'DE',
        ])->assertCreated();
    }

    public function test_club_cockpit_exposes_deletion_access_only_for_owner(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('club_owner');
        $manager = User::factory()->create();
        $manager->assignRole('club_admin');

        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'name' => 'Löschtest Verein',
        ]);
        $club->users()->attach($manager->id, [
            'role' => 'admin',
            'roles' => ['admin'],
            'membership_status' => 'active',
        ]);

        $this->actingAs($owner)
            ->get(route('auth.club-cockpit.index', ['panel' => 'setup', 'club_id' => $club->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubs.0.can_delete', true)
                ->where('clubs.0.verification_status', $club->fresh()->verification_status)
            );

        $this->actingAs($owner)
            ->get(route('auth.clubs.settings.deletion', $club))
            ->assertOk();

        $this->actingAs($manager)
            ->get(route('auth.club-cockpit.index', ['panel' => 'setup', 'club_id' => $club->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubs.0.can_delete', false)
            );

        $this->actingAs($manager)
            ->get(route('auth.clubs.settings.deletion', $club))
            ->assertForbidden();
    }

    public function test_club_registration_in_app_notifications_still_arrive_when_mail_delivery_fails(): void
    {
        $applicant = User::factory()->create();
        $applicant->givePermissionTo(['clubs.create']);
        $admin = User::factory()->create();
        $admin->givePermissionTo(['system.manage']);

        Notification::shouldReceive('send')
            ->andThrow(new \RuntimeException('Simulated SMTP failure'));

        $this->actingAs($applicant)
            ->post(route('auth.clubs.store'), [
                'name' => 'Mail-Resilienter Verein',
                'country' => 'DE',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $applicant->id,
            'type' => 'club.registration_submitted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'club.registration_review_requested',
        ]);
    }

    public function test_updating_official_club_number_notifies_admins_while_plain_profile_edits_stay_quiet(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $admin->givePermissionTo(['system.manage']);

        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'name' => 'Prüfnummer Verein',
            'country' => 'DE',
            'verification_status' => 'verified',
        ]);

        // Plain address edit does not notify admins
        $this->actingAs($owner)
            ->put(route('auth.clubs.update', $club), [
                'name' => 'Prüfnummer Verein',
                'country' => 'DE',
                'city' => 'Saarbrücken',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('notifications', [
            'user_id' => $admin->id,
            'type' => 'club.verification_number_requested',
        ]);

        // New official_club_number triggers pending_verification + admin notification
        $this->actingAs($owner)
            ->put(route('auth.clubs.update', $club), [
                'name' => 'Prüfnummer Verein',
                'country' => 'DE',
                'official_club_number' => '11111111122',
            ])
            ->assertRedirect();

        $club->refresh();
        $this->assertSame('pending_verification', $club->verification_status);
        $this->assertSame('11111111122', $club->requested_official_club_number);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'club.verification_number_requested',
        ]);
    }

    public function test_club_memberships_exposes_tab_permissions_and_minimizes_data_for_partial_roles(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('club_owner');
        $financeOnly = User::factory()->create();
        $financeOnly->assignRole('financial_controller');

        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'name' => 'Rechte-Test Verein',
        ]);
        $club->users()->attach($financeOnly->id, [
            'role' => 'financial_controller',
            'roles' => ['financial_controller'],
            'membership_status' => 'active',
        ]);

        // Owner sees all tabs including audit and finance sidebar flag
        $this->actingAs($owner)
            ->get(route('auth.club-memberships.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubFinanceAvailable', true)
                ->where('clubs.0.can_view_members', true)
                ->where('clubs.0.can_view_finance', true)
                ->where('clubs.0.can_view_audit', true)
            );

        // Finance-only staff cannot open memberships workspace, sees finance workspace with clubFinanceAvailable=true, but no audit logs
        $this->actingAs($financeOnly)
            ->get(route('auth.club-memberships.index'))
            ->assertForbidden();

        $this->actingAs($financeOnly)
            ->get(route('auth.club-finance.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('clubFinanceAvailable', true)
                ->where('clubs.0.can_view_finance', true)
                ->where('clubs.0.can_view_audit', false)
                ->where('clubs.0.audit_logs', [])
            );
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function hardenedStaff(array $permissions): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user;
    }
}
