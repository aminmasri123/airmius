<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainerAuthorizationFollowupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_former_author_cannot_take_a_team_draft_into_a_personal_plan(): void
    {
        $club = Club::factory()->create();
        $coach = User::factory()->create();
        $team = Team::factory()->create(['club_id' => $club->id]);
        $second = Team::factory()->create(['club_id' => $club->id]);
        foreach ([$team, $second] as $current) {
            $current->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        }
        Sanctum::actingAs($coach);
        $create = fn (Team $target) => $this->postJson('/api/v1/training/plans', [
            'title' => 'Staffel', 'cadence' => 'weekly', 'share_permission' => 'read',
            'team_id' => $target->id, 'team_mode' => 'all', 'target_type' => 'team', 'status' => 'published',
        ])->assertCreated()->json('data.id');
        $plan = $create($team);
        $other = $create($second);
        $url = "/api/v1/training/plans/$plan";
        $draft = $this->postJson($url.'/template', ['title' => 'Entwurf intern'])->assertCreated()->json('data.id');
        $this->getJson("/api/v1/training/plans/$draft")->assertOk()->assertJsonPath('data.can_write', true);

        $team->users()->updateExistingPivot($coach->id, ['role' => TeamRoles::PLAYER]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_write', false)->assertJsonMissingPath('data.history');
        foreach (['duplicate', 'template', 'handover'] as $action) {
            $this->postJson($url.'/'.$action)->assertForbidden();
        }
        $this->postJson("/api/v1/training/templates/$draft/instantiate")->assertNotFound();
        $this->getJson("/api/v1/training/plans/$draft")->assertNotFound();
        $this->getJson('/api/v1/training/templates')->assertOk()->assertJsonMissing(['title' => 'Entwurf intern']);
        $this->assertSame(3, TrainingPlan::count());
        $this->postJson("/api/v1/training/plans/$other/template")->assertCreated();
        $team->users()->detach($coach->id);
        $this->getJson($url)->assertNotFound();
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $this->getJson("/api/v1/training/plans/$draft")->assertOk()->assertJsonPath('data.can_write', true);
    }
}
