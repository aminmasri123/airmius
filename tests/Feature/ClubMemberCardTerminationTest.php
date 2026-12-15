<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubMembershipRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubMemberCardTerminationTest extends TestCase
{
    use RefreshDatabase;

    public function test_exit_invalidates_unexpired_card_without_affecting_second_club(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $second = Club::factory()->create();
        foreach ([$club, $second] as $context) {
            $context->users()->attach($member->id, [
                'role' => 'member', 'roles' => ['member'],
                'membership_status' => 'active', 'joined_on' => now()->subYear()->toDateString(),
            ]);
        }
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member->id, ['role' => 'member']);
        $base = "/api/v1/clubs/{$club->id}";
        $card = "$base/member-card";
        $end = now()->addWeek()->toDateString();
        Sanctum::actingAs($member);
        $this->postJson("$base/termination-requests", [
            'requested_termination_on' => $end, 'termination_reason' => 'Umzug',
        ])->assertCreated();
        $request = ClubMembershipRequest::whereBelongsTo($club)->sole();
        Sanctum::actingAs($owner);
        $this->postJson("$base/membership-requests/{$request->id}/approve")->assertOk();

        Sanctum::actingAs($member);
        $issued = $this->getJson($card)->assertOk()->json('data.token');
        $payload = ['token' => $issued['value']];
        Sanctum::actingAs($owner);
        $this->postJson("$card/verify", $payload)->assertOk()->assertJsonPath('data.verified', true);
        // Process the scheduled date without advancing the QR clock.
        $this->artisan('airmius:process-membership-terminations', ['--date' => $end])->assertExitCode(0);
        $this->assertDatabaseHas('club_user', [
            'club_id' => $club->id, 'user_id' => $member->id, 'membership_status' => 'former',
        ]);
        $this->assertGreaterThan(now()->timestamp, strtotime($issued['expires_at']));
        $this->postJson("$card/verify", $payload)->assertStatus(422)->assertJsonMissingPath('data.member');
        Sanctum::actingAs($member);
        $this->getJson($card)->assertForbidden()->assertJsonMissingPath('data.token');
        $this->postJson("$card/rotate")->assertForbidden()->assertJsonMissingPath('data.token');
        $this->getJson("/api/v1/clubs/{$second->id}/member-card")->assertOk()
            ->assertJsonPath('data.club.id', $second->id);
    }
}
