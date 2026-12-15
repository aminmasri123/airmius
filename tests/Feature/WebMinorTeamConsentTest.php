<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WebMinorTeamConsentTest extends TestCase
{
    use RefreshDatabase;

    public static function consentStates(): array
    {
        return [['pending'], ['rejected'], ['revoked'], ['approved']];
    }

    #[DataProvider('consentStates')]
    public function test_minor_team_entry_respects_guardian_consent(string $state): void
    {
        Notification::fake();
        $this->seed(RolesPermissionsSeeder::class);
        $owner = User::factory()->create();
        $child = User::factory()->create([
            'birth_date' => now()->subYears(12)->toDateString(),
            'guardian_email' => 'guardian@example.test',
            'guardian_consent_requested_at' => now(),
            'guardian_consent_token' => 'synthetic-consent-token',
            'guardian_consent_at' => in_array($state, ['approved', 'revoked']) ? now()->subDay() : null,
            'guardian_consent_rejected_at' => $state === 'rejected' ? now() : null,
            'guardian_consent_revoked_at' => $state === 'revoked' ? now() : null,
        ]);
        $child->assignRole($state === 'approved' ? 'minor_player' : 'minor_pending_consent');
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($child->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $requestTeam = Team::factory()->create(['club_id' => $club->id]);
        $invitation = TeamInvitation::create([
            'team_id' => $team->id, 'recipient_id' => $child->id, 'inviter_id' => $owner->id,
            'email' => $child->email, 'token' => 'synthetic-team-token', 'role' => 'Player', 'status' => 'pending',
        ]);
        $this->actingAs($child);
        $accept = $this->postJson(route('auth.team-invitations.accept', $invitation));
        $request = $this->postJson(route('auth.teams.join-requests.store', $requestTeam));
        if ($state === 'approved') {
            $accept->assertRedirect();
            $request->assertRedirect();
            $this->assertDatabaseHas('team_user', ['team_id' => $team->id, 'user_id' => $child->id]);
            $this->assertDatabaseHas('team_join_requests', ['team_id' => $requestTeam->id, 'user_id' => $child->id, 'status' => 'pending']);
        } else {
            $accept->assertForbidden();
            $request->assertForbidden();
            $this->assertDatabaseMissing('team_user', ['team_id' => $team->id, 'user_id' => $child->id]);
            $this->assertDatabaseMissing('team_join_requests', ['team_id' => $requestTeam->id, 'user_id' => $child->id]);
            $this->assertSame('pending', $invitation->fresh()->status);
        }
    }
}
