<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\TeamJoinRequest;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubSetupPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_cockpit_uses_the_invoice_summary_statuses_and_counts_beyond_the_three_event_preview(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        foreach (['open', 'waived', 'paid'] as $status) {
            Invoice::create([
                'club_id' => $club->id, 'user_id' => $owner->id, 'number' => 'TEST-'.$status,
                'title' => 'Beitrag', 'amount' => 28, 'status' => $status, 'source' => 'membership',
                'due_date' => now()->subDay(), 'issued_at' => now()->subDays(7),
            ]);
        }
        for ($i = 1; $i <= 4; $i++) {
            Event::create([
                'user_id' => $owner->id, 'club_id' => $club->id, 'title' => 'Termin '.$i,
                'type' => 'training', 'visibility' => 'organization', 'status' => 'scheduled',
                'start_time' => now()->addDays($i),
            ]);
        }
        $this->actingAs($owner)->get('/club-cockpit')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('clubs.0.stats.open_invoice_count', 1)
            ->where('clubs.0.stats.overdue_invoice_count', 1)
            ->where('clubs.0.stats.open_invoice_amount', 28)
            ->where('clubs.0.stats.upcoming_events', 4)
            ->has('clubs.0.upcoming_events', 3)
            ->where('clubs.0.actions.4.count', 4)
            ->where('clubs.0.actions.4.href', route('auth.club-cockpit.index', ['club_id' => $club->id, 'panel' => 'calendar'])));
    }

    public function test_two_registrations_grant_ownership_only_in_the_correct_clubs_and_never_approve_them(): void
    {
        Mail::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $player = User::factory()->create();
        $player->assignRole('player');
        $other = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $this->actingAs($player);
        foreach (['Nord', 'Süd'] as $name) {
            $this->postJson('/api/v1/clubs', [
                'name' => $name, 'country' => 'de', 'official_club_number' => 'VR '.$name,
                'verification_status' => 'verified', 'is_official' => true, 'owner_id' => $other->owner_id,
            ])->assertCreated()
                ->assertJsonPath('data.verification_status', 'pending_verification')
                ->assertJsonPath('data.is_official', false)
                ->assertJsonPath('data.owner_id', $player->id);
        }
        $this->assertEqualsCanonicalizing(['player', 'club_owner'], $player->fresh()->getRoleNames()->all());
        $this->assertFalse($player->fresh()->can('system.manage'));
        $this->putJson('/api/v1/clubs/'.$other->id, ['name' => 'Denied'])->assertForbidden();
        $owned = Club::where('owner_id', $player->id)->orderBy('id')->get();
        $this->assertSame(['Nord', 'Süd'], $owned->pluck('name')->all());
        foreach ($owned as $club) {
            $this->assertDatabaseHas('club_user', [
                'club_id' => $club->id, 'user_id' => $player->id, 'membership_status' => 'active', 'role' => 'owner',
            ]);
            $this->putJson(route('admin.club-verifications.approve', $club), ['mark_official' => true])->assertForbidden();
            $this->assertSame('pending_verification', $club->fresh()->verification_status);
            $this->assertSame('VR '.$club->name, $club->requested_official_club_number);
        }
    }

    public function test_outside_viewer_cannot_read_private_owner_contact_or_review_data_from_a_listed_profile(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id, 'verification_status' => 'verified', 'is_listed' => true,
            'contact_details_public' => false, 'contact_email' => 'team@example.test',
            'official_club_number' => 'VR approved', 'requested_official_club_number' => 'VR requested',
            'verification_notes' => 'Review details',
        ]);
        $this->actingAs($owner)->get('/clubs/'.$club->id)->assertInertia(fn (Assert $page) => $page
            ->where('clubProfile.requested_official_club_number', 'VR requested')
            ->where('clubProfile.verification_notes', 'Review details')
            ->where('clubProfile.official_club_number', 'VR approved'));
        $this->actingAs($visitor)->get('/clubs/'.$club->id)->assertInertia(fn (Assert $page) => $page
            ->missing('clubProfile.owner.email')
            ->where('clubProfile.admins.0.id', $owner->id)
            ->missing('clubProfile.admins.0.pivot')
            ->missing('clubProfile.contact_email')
            ->missing('clubProfile.verification_notes')
            ->missing('clubProfile.requested_official_club_number')
            ->missing('clubProfile.official_club_number'));
    }

    public function test_team_workspace_does_not_export_private_master_data_to_ordinary_members(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id, 'verification_status' => 'verified', 'is_listed' => true,
            'contact_details_public' => false, 'contact_email' => 'private@example.test',
            'verification_notes' => 'Review details', 'tax_number' => 'Internal tax number',
            'requested_official_club_number' => 'VR requested',
        ]);
        $club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $applicant = User::factory()->create();
        TeamJoinRequest::create(['team_id' => $team->id, 'user_id' => $applicant->id, 'status' => 'pending']);
        $this->actingAs($owner)->get('/teams')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('clubs.0.teams.0.pending_join_requests.0.user.id', $applicant->id));
        $this->actingAs($member)->get('/teams')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('clubs.0.teams.0.id', $team->id)
            ->has('clubs.0.teams.0.pending_join_requests', 0)
            ->missing('clubs.0.teams.0.join_requests'));
        foreach (['/teams', '/clubs'] as $path) {
            $this->actingAs($member)->withSession(['club_id' => $club->id])->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('clubs.0.id', $club->id)
                ->missing('clubs.0.tax_number')
                ->missing('clubs.0.sepa_iban')
                ->missing('clubs.0.verification_notes')
                ->missing('clubs.0.requested_official_club_number')
                ->missing('clubs.0.contact_email')
                ->missing('clubs.0.users.0.pivot.sepa_iban')
                ->missing('clubs.0.users.0.pivot.membership_notes')
                ->missing('clubs.0.users.0.email'));
        }
    }

    public function test_resaving_unchanged_application_number_preserves_review_outcome_until_new_submission(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id, 'verification_status' => 'rejected', 'is_official' => false,
            'official_club_number' => null, 'requested_official_club_number' => 'VR 2026',
            'verification_notes' => 'Please correct number', 'verification_requested_at' => now()->subDay(),
        ]);
        $requested = $club->fresh()->verification_requested_at;
        $this->actingAs($owner)->put('/clubs/'.$club->id, [
            'city' => 'New location', 'official_club_number' => 'VR 2026',
        ])->assertRedirect();
        $this->assertSame('rejected', $club->refresh()->verification_status);
        $this->assertSame('Please correct number', $club->verification_notes);
        $this->assertEquals($requested, $club->verification_requested_at);
        $this->putJson('/api/v1/clubs/'.$club->id, [
            'official_club_number' => 'VR 2077', 'verification_status' => 'verified', 'is_official' => true,
        ])->assertOk()->assertJsonPath('data.verification_status', 'pending_verification');
        $this->assertSame('VR 2077', $club->refresh()->requested_official_club_number);
        $this->assertNull($club->verification_notes);
        $this->assertFalse($club->is_official);
    }
}
