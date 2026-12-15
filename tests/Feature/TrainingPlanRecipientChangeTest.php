<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification;
use App\Models\Team;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingPlanRecipientChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_legacy_whole_team_row_is_ignored_before_the_first_edit_and_removed_on_replacement(): void
    {
        [$coach, $selected, $other] = User::factory()->count(3)->create();
        $club = Club::factory()->create(['owner_id' => $coach->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach([$selected->id, $other->id], ['role' => TeamRoles::PLAYER]);
        $plan = TrainingPlan::create([
            'title' => 'Einzelplan', 'created_by' => $coach->id, 'cadence' => 'weekly',
            'team_id' => $team->id, 'status' => 'published', 'share_permission' => 'read',
            'settings' => ['team_mode' => 'individual', 'target_type' => 'team'],
        ]);
        $plan->assignments()->create(['user_id' => $selected->id, 'permission' => 'read']);
        $stale = $plan->assignments()->create(['team_id' => $team->id, 'permission' => 'read']);
        $url = '/api/v1/training/plans/'.$plan->id;
        $this->actingAs($other)->getJson($url)->assertNotFound();
        $this->actingAs($selected)->getJson($url)->assertOk();
        $recipients = app(\App\Services\Training\TrainingPlanNotificationService::class);
        $this->assertSame([$selected->id], $recipients->recipientIds($plan->fresh(), $coach)->all());
        $this->assertDatabaseHas('training_plan_assignments', ['id' => $stale->id]);

        $this->actingAs($coach)->put(route('auth.training.plans.update', $plan), [
            'title' => 'Einzelplan', 'cadence' => 'weekly', 'share_permission' => 'read',
            'team_id' => $team->id, 'target_type' => 'team', 'status' => 'published',
            'team_mode' => 'individual', 'user_ids' => [$selected->id],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('training_plan_assignments', ['id' => $stale->id]);
        $this->assertSame($selected->id, $plan->fresh()->assignments()->sole()->user_id);
    }

    public function test_web_individual_assignment_and_recipient_change_do_not_release_the_plan_to_the_team(): void
    {
        [$coach, $first, $next, $control] = User::factory()->count(4)->create();
        $club = Club::factory()->create(['owner_id' => $coach->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach([$first->id, $next->id, $control->id], ['role' => TeamRoles::PLAYER]);
        $base = [
            'title' => 'Einsatz', 'cadence' => 'weekly', 'share_permission' => 'read',
            'team_id' => $team->id, 'target_type' => 'team', 'status' => 'published',
        ];
        $this->actingAs($coach)->post(route('auth.training.plans.store'), $base + [
            'item_title' => 'Übung', 'team_mode' => 'individual', 'user_ids' => [$first->id],
        ])->assertSessionHasNoErrors();
        $plan = TrainingPlan::sole();
        $item = $plan->items()->sole();
        $notified = fn () => Notification::where('type', 'training.plan.changed')->orderBy('id')->pluck('user_id')->all();
        $wholeTeam = ['training_plan_id' => $plan->id, 'team_id' => $team->id];
        $this->assertDatabaseMissing('training_plan_assignments', $wholeTeam);
        $this->assertSame([$first->id], $notified());
        $this->assertSame($first->id, $plan->assignments()->sole()->user_id);
        $url = '/api/v1/training/plans/'.$plan->id;
        $this->actingAs($first)->getJson($url)->assertOk();
        $this->actingAs($next)->getJson($url)->assertNotFound();
        $this->actingAs($coach)->put(route('auth.training.plans.update', $plan), $base + [
            'team_mode' => 'individual', 'user_ids' => [$next->id],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('training_plan_assignments', $wholeTeam);
        $this->assertSame([$first->id, $next->id], $notified());
        $this->assertSame($next->id, $plan->assignments()->sole()->user_id);
        $this->actingAs($first)->getJson($url)->assertNotFound();
        $this->actingAs($first)->get(route('auth.training.plans.items.show', [$plan, $item]))->assertForbidden();
        $this->actingAs($control)->getJson($url)->assertNotFound();
        $this->actingAs($next)->getJson($url)->assertOk()->assertJsonPath('data.items.0.id', $item->id);

        $this->actingAs($coach)->put(route('auth.training.plans.update', $plan), $base + [
            'team_mode' => 'all',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('training_plan_assignments', $wholeTeam);
        $this->assertSame($team->id, $plan->assignments()->sole()->team_id);
        $this->actingAs($control)->getJson($url)->assertOk();
    }
}
