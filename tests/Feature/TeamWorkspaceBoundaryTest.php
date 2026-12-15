<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\File;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamWorkspaceBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function roster(): array
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($player->id, ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($player->id, ['role' => 'Player']);

        return [$team, $owner, $player];
    }

    public function test_club_peer_gets_roster_identity_without_private_account_fields(): void
    {
        [$team, $owner, $player] = $this->roster();
        $peer = User::factory()->create();
        $team->club->users()->attach($peer->id, ['role' => 'member', 'membership_status' => 'active']);
        $this->actingAs($peer)->getJson("/api/v1/teams/{$team->id}")
            ->assertOk()->assertJsonPath('data.users.0.name', $player->name)
            ->assertJsonPath('data.users.0.team_role', 'Player')
            ->assertJsonMissingPath('data.users.0.phone')
            ->assertJsonMissingPath('data.users.0.email')
            ->assertJsonMissingPath('data.users.0.birth_date')
            ->assertJsonMissingPath('data.users.0.two_factor_enabled');
        $this->get("/teams/{$team->id}")->assertInertia(fn (Assert $page) => $page
            ->where('teamProfile.members.0.id', $player->id)
            ->missing('teamProfile.members.0.email')
            ->where('teamProfile.attendance_stats', null));
        $this->actingAs(User::factory()->create())->getJson("/api/v1/teams/{$team->id}")->assertNotFound();
    }

    public function test_team_coach_sees_only_own_stats_and_explicit_denial_wins(): void
    {
        [$team, $owner, $coach] = $this->roster();
        $other = Team::factory()->create(['club_id' => $team->club_id]);
        $team->users()->updateExistingPivot($coach->id, ['role' => 'Coach']);
        $this->actingAs($coach);
        foreach (['/api/v1', ''] as $prefix) {
            $this->getJson("{$prefix}/teams/{$team->id}/attendance-stats")->assertOk()
                ->assertJsonPath('data.members.0.user_id', $coach->id)->assertJsonMissingPath('data.members.0.email');
            $this->getJson("{$prefix}/teams/{$other->id}/attendance-stats")->assertForbidden();
        }
        $team->club->users()->updateExistingPivot($coach->id, ['permission_overrides' => ['members.view' => false]]);
        $this->getJson("/api/v1/teams/{$team->id}/attendance-stats")->assertForbidden();
        $this->getJson("/teams/{$team->id}/attendance-stats")->assertForbidden();
    }

    public function test_future_transfer_requires_a_decision_on_or_after_the_effective_date(): void
    {
        [$source, $owner, $player] = $this->roster();
        $target = Team::factory()->create(['club_id' => $source->club_id]);
        $id = $this->actingAs($player)->postJson("/api/v1/teams/{$target->id}/transfer-requests", [
            'source_team_id' => $source->id, 'effective_on' => today()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        $url = "/api/v1/team-transfer-requests/{$id}/approve";
        $this->actingAs($owner)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('effective_on');
        $this->assertDatabaseHas('team_transfer_requests', ['id' => $id, 'status' => 'pending']);
        $this->assertTrue($source->users()->whereKey($player->id)->exists());
        $this->assertFalse($target->users()->whereKey($player->id)->exists());
        $this->travel(1)->days();
        $this->postJson($url)->assertOk()->assertJsonPath('data.status', 'applied');
        $this->assertFalse($source->users()->whereKey($player->id)->exists());
        $this->assertTrue($target->users()->whereKey($player->id)->exists());
    }

    public function test_target_coach_cannot_take_a_member_from_another_roster_without_removal_rights(): void
    {
        [$source, $owner, $player] = $this->roster();
        $target = Team::factory()->create(['club_id' => $source->club_id]);
        $coach = User::factory()->create();
        $source->club->users()->attach($coach->id, ['role' => 'member', 'membership_status' => 'active']);
        $target->users()->attach($coach->id, ['role' => 'Coach']);
        $this->assertTrue($coach->can('manageMembers', $target));
        $this->assertFalse($coach->can('removeMember', $source));
        $this->actingAs($coach)->postJson("/api/v1/teams/{$target->id}/transfers", [
            'user_id' => $player->id, 'source_team_id' => $source->id, 'role' => 'Player',
        ])->assertForbidden();
        $this->assertDatabaseCount('team_transfer_requests', 0);
        $this->assertTrue($source->users()->whereKey($player->id)->exists());
        $this->assertFalse($target->users()->whereKey($player->id)->exists());
    }

    public function test_null_fee_uses_fixed_rule_amount_zero_is_rejected_and_marking_paid_is_idempotent(): void
    {
        [$team, $owner, $player] = $this->roster();
        $rule = $this->actingAs($owner)->postJson("/api/v1/teams/{$team->id}/penalty-rules", [
            'title' => 'Teamdienst', 'calculation_type' => 'fixed', 'amount' => 3.50,
        ])->assertCreated()->json('data.id');
        $url = "/api/v1/teams/{$team->id}/penalty-fees";
        $payload = ['user_id' => $player->id, 'penalty_rule_id' => $rule];
        $this->postJson($url, $payload + ['amount' => 0])->assertUnprocessable();
        $fee = $this->postJson($url, $payload + ['amount' => null])->assertCreated()->json('data');
        $this->assertSame(3.50, (float) $fee['amount']);
        $paid = "{$url}/{$fee['id']}/paid";
        $entry = $this->postJson($paid)->assertOk()->assertJsonPath('data.status', 'paid')->json('data.club_finance_entry_id');
        $this->assertNotNull($entry);
        $this->postJson($paid)->assertOk()->assertJsonPath('data.club_finance_entry_id', $entry);
        $this->postJson("{$url}/{$fee['id']}/cancel")->assertUnprocessable();
        $this->assertDatabaseCount('team_fees', 1);
        $this->assertDatabaseCount('club_finance_entries', 1);
    }

    public function test_stale_transfer_preserves_current_membership_and_pending_decision(): void
    {
        [$source, $owner, $player] = $this->roster();
        $target = Team::factory()->create(['club_id' => $source->club_id]);
        $id = $this->actingAs($player)->postJson("/api/v1/teams/{$target->id}/transfer-requests", [
            'source_team_id' => $source->id,
        ])->assertCreated()->json('data.id');
        $source->users()->detach($player->id);
        $this->actingAs($owner)->postJson("/api/v1/team-transfer-requests/{$id}/approve")->assertUnprocessable();
        $this->assertDatabaseHas('team_transfer_requests', ['id' => $id, 'status' => 'pending', 'decided_at' => null]);
        $this->assertDatabaseMissing('team_user', ['team_id' => $target->id, 'user_id' => $player->id]);
        $this->assertDatabaseMissing('activities', ['subject_id' => $id, 'type' => 'club.team_transfer.approved']);
        $this->assertDatabaseCount('club_member_timeline_entries', 0);
    }

    public function test_team_messages_resolve_in_all_supported_locales(): void
    {
        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            $this->assertTrue(app('translator')->hasForLocale('team_workspace.linked_records', $locale));
            $this->assertStringContainsString('2026-12-15', __('team_workspace.transfer_too_early', ['date' => '2026-12-15'], $locale));
        }
    }

    public function test_file_alone_protects_team_even_without_training_or_inventory(): void
    {
        [$team, $owner] = $this->roster();
        $this->assertFalse($team->hasBlockingDependencies());
        $file = File::create([
            'user_id' => $owner->id, 'club_id' => $team->club_id, 'team_id' => $team->id,
            'path' => 'private-files/qa-team.txt', 'display_name' => 'Plan', 'size' => 42, 'type' => 'text/plain',
        ]);
        $this->assertTrue($team->hasBlockingDependencies());
        $this->actingAs($owner)->deleteJson("/api/v1/teams/{$team->id}")->assertUnprocessable()
            ->assertJsonValidationErrors('team');
        $this->assertSame($team->id, $file->refresh()->team_id);
    }

    public function test_attendance_period_and_dependent_training_are_protected_on_both_routes(): void
    {
        [$team, $owner, $player] = $this->roster();
        foreach ([2, 16, 60] as $days) {
            Event::create([
                'club_id' => $team->club_id, 'team_id' => $team->id, 'user_id' => $owner->id,
                'title' => 'Training', 'type' => 'training', 'visibility' => 'private', 'status' => 'scheduled',
                'start_time' => now()->subDays($days), 'completed_at' => now()->subDays($days)->addHour(),
            ]);
        }
        foreach (['/api/v1', ''] as $prefix) {
            $url = "{$prefix}/teams/{$team->id}";
            $this->actingAs($player)->getJson("{$url}/attendance-stats?days=7")->assertForbidden();
            $this->actingAs($owner)->getJson("{$url}/attendance-stats?days=7")->assertOk()->assertJsonPath('data.trainings_total', 1);
            $this->getJson("{$url}/attendance-stats?days=30")->assertOk()->assertJsonPath('data.trainings_total', 2);
            $this->getJson("{$url}/attendance-stats")->assertOk()->assertJsonPath('data.trainings_total', 3);
            $this->getJson("{$url}/attendance-stats?days=-1")->assertUnprocessable();
            $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('team');
        }
        $this->assertSame(3, $team->events()->count());
        $this->assertSame(1, $team->users()->count());
    }
}
