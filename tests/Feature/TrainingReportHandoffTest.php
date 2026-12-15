<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Support\TeamRoles;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingReportHandoffTest extends TestCase
{
    use RefreshDatabase;

    private function team(): array
    {
        [$owner, $coach, $player, $peer] = User::factory()->count(4)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        foreach ([$coach, $player, $peer] as $user) {
            $club->users()->attach($user->id, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($user->id, ['role' => $user->is($coach) ? TeamRoles::COACH : TeamRoles::PLAYER]);
        }

        return [$team, $coach, $player, $peer];
    }

    private function report(Team $team, User $player, array $fields = []): TrainingLog
    {
        return $player->trainingLogs()->create([
            'created_by' => $player->id, 'team_id' => $team->id, 'title' => 'Staffel', 'status' => 'completed',
            'performed_at' => now(), 'notes' => 'Private Notiz', 'trainer_feedback' => 'Vertraulicher Hinweis',
            'metrics' => ['privacy_scope' => 'team', 'wellness' => ['pain' => 8, 'sleep_hours' => 4]],
            ...$fields,
        ]);
    }

    public function test_team_visibility_excludes_wellness_and_trainer_conversation_from_web_and_mobile(): void
    {
        [$team, $coach, $player, $peer] = $this->team();
        $log = $this->report($team, $player);
        $api = "/api/v1/training/logs/{$log->id}";
        $this->actingAs($coach)->postJson($api.'/feedback', ['body' => 'Fallakte'])->assertCreated();
        $this->getJson($api)->assertOk()->assertJsonPath('data.metrics.wellness.pain', 8)
            ->assertJsonPath('data.can_feedback', true)->assertJsonCount(1, 'data.feedbacks');
        $this->actingAs($peer)->getJson($api)->assertOk()->assertJsonPath('data.can_feedback', false)
            ->assertJsonMissingPath('data.metrics.wellness')->assertJsonPath('data.notes', null)
            ->assertJsonMissingPath('data.athlete.email')->assertJsonMissingPath('data.athlete.birth_date')
            ->assertJsonMissingPath('data.athlete.guardian_email')
            ->assertJsonPath('data.trainer_feedback', null)->assertJsonCount(0, 'data.feedbacks');
        $this->getJson('/api/v1/training/logs')->assertOk()->assertJsonMissingPath('data.0.metrics.wellness');
        $this->get(route('auth.training.logs.show', $log))->assertInertia(fn (Assert $page) => $page
            ->where('log.can_feedback', false)->missing('log.metrics.wellness')->missing('log.athlete.email')->where('log.notes', null)
            ->where('log.trainer_feedback', null)->has('log.feedbacks', 0));
        $this->postJson($api.'/feedback', ['body' => 'Versuch'])->assertForbidden();
    }

    public function test_web_list_and_shared_plan_do_not_disclose_a_private_report_or_missed_reason(): void
    {
        [$team, $coach, $player, $peer] = $this->team();
        $plan = TrainingPlan::create([
            'created_by' => $coach->id, 'team_id' => $team->id,
            'status' => 'published', 'title' => 'Abendrunde', 'cadence' => 'weekly',
        ]);
        $plan->assignments()->create(['team_id' => $team->id, 'permission' => 'read']);
        $item = $plan->items()->create(['title' => 'Abendtraining', 'scheduled_at' => now()]);
        $link = ['training_plan_id' => $plan->id, 'training_plan_item_id' => $item->id];
        $private = $this->report($team, $player, [
            ...$link, 'title' => 'Privater Eintrag', 'status' => 'missed', 'sport_type' => 'gym',
            'metrics' => ['privacy_scope' => 'private', 'missed_reason' => 'Gesundheitsgrund'],
        ]);
        $private->entries()->create(['title' => 'Geschützte Übung', 'notes' => 'Privater Satz']);
        $teamLog = $this->report($team, $player, $link);
        foreach ([$coach, $peer] as $user) {
            $this->actingAs($user)->get(route('auth.training.logs.create'))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->missing('recentExercises.'.$player->id)
                    ->missing('recentSports.'.$player->id));
            $this->actingAs($user)->get(route('auth.training.index', ['tab' => 'logs']))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->has('logs', 1)->where('logs.0.id', $teamLog->id)
                    ->has('plans.0.items.0.log_statuses', 1)->where('plans.0.progress.missed', 0));
            $this->get(route('auth.training.plans.items.show', [$plan, $item]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->has('item.logs', 1)->where('item.logs.0.id', $teamLog->id)
                    ->where('item.stats.missed', 0)->has('plan.items.0.log_statuses', 1));
        }
        $this->actingAs($player)->get(route('auth.training.plans.items.show', [$plan, $item]))
            ->assertInertia(fn (Assert $page) => $page->has('item.logs', 2)->where('item.stats.missed', 1));
    }

    public function test_former_trainer_gets_no_new_feedback_notifications_and_loses_protected_access(): void
    {
        [$team, $coach, $player] = $this->team();
        $log = $this->report($team, $player, ['trainer_id' => $coach->id]);
        $api = "/api/v1/training/logs/{$log->id}";
        $this->actingAs($coach)->postJson($api.'/feedback', ['body' => 'Technik'])->assertCreated();
        $this->actingAs($player)->postJson($api.'/feedback', ['body' => 'Danke'])->assertCreated();
        $notices = fn () => DB::table('notifications')->where(['user_id' => $coach->id, 'type' => 'training.feedback'])->count();
        $this->assertSame(1, $notices());
        $team->users()->updateExistingPivot($coach->id, ['role' => TeamRoles::PLAYER]);
        $this->postJson($api.'/feedback', ['body' => 'Kein Zugriff mehr'])->assertCreated();
        $this->assertSame(1, $notices());
        $this->actingAs($coach)->getJson($api)->assertOk()->assertJsonCount(0, 'data.feedbacks');
        $this->postJson($api.'/feedback', ['body' => 'Versuch'])->assertForbidden();
        $this->postJson(route('auth.training.logs.feedback.store', $log), ['body' => 'Versuch'])->assertForbidden();
    }

    public function test_a_report_created_for_an_athlete_cannot_be_taken_over_or_changed_after_demotion(): void
    {
        [$team, $coach, $player] = $this->team();
        $log = $this->report($team, $player, [
            'trainer_id' => $coach->id, 'created_by' => $coach->id, 'metrics' => ['privacy_scope' => 'trainer'],
        ]);
        $api = "/api/v1/training/logs/{$log->id}";
        $this->actingAs($coach)->getJson($api)->assertOk();
        $this->putJson($api, ['title' => 'Übernahme', 'status' => 'completed'])->assertForbidden();
        $team->users()->updateExistingPivot($coach->id, ['role' => TeamRoles::PLAYER]);
        $this->getJson($api)->assertNotFound();
        $this->get(route('auth.training.logs.show', $log))->assertForbidden();
        $this->patchJson(route('auth.training.logs.update', $log), ['title' => 'Versuch'])->assertForbidden();
        $this->deleteJson($api)->assertForbidden();
        $this->actingAs($player)->getJson($api)->assertOk()->assertJsonPath('data.user_id', $player->id);
    }

    public function test_incomplete_team_shares_and_drafts_never_fall_back_to_all_coaches(): void
    {
        [$team, $coach, $player] = $this->team();
        $unfinished = $this->report($team, $player, ['status' => 'draft']);
        $unspecified = $this->report($team, $player, ['team_id' => null]);
        $this->actingAs($coach)->getJson('/api/v1/training/logs')->assertJsonCount(0, 'data');
        foreach ([$unfinished, $unspecified] as $log) {
            $this->getJson("/api/v1/training/logs/{$log->id}")->assertNotFound();
            $this->get(route('auth.training.logs.show', $log))->assertForbidden();
        }
        $this->actingAs($player)->postJson('/api/v1/training/logs', [
            'title' => 'Team ohne Team', 'status' => 'completed', 'privacy_scope' => 'team',
        ])->assertUnprocessable()->assertJsonValidationErrors('team_id');
    }

    public function test_mobile_correction_retains_team_and_privacy_when_old_client_omits_them(): void
    {
        [$team, $coach, $player] = $this->team();
        $log = $this->report($team, $player, ['metrics' => ['privacy_scope' => 'private']]);
        $api = "/api/v1/training/logs/{$log->id}";
        $this->actingAs($player)->putJson($api, ['title' => 'Korrektur', 'status' => 'completed'])
            ->assertOk()->assertJsonPath('data.team_id', $team->id)->assertJsonPath('data.metrics.privacy_scope', 'private');
        $this->actingAs($coach)->getJson($api)->assertNotFound();
    }

    public function test_athlete_team_options_are_scoped_and_coach_cannot_move_a_report_to_an_unrelated_team(): void
    {
        [$first, $coach, $player] = $this->team();
        [$second] = $this->team();
        $second->users()->attach($coach->id, ['role' => TeamRoles::PLAYER]);
        $this->actingAs($player)->getJson('/api/v1/training/route-options')
            ->assertOk()->assertJsonCount(1, 'data.teams')->assertJsonPath('data.teams.0.id', $first->id)
            ->assertJsonPath('data.teams.0.club_name', $first->club->name);
        $this->get(route('auth.training.logs.create'))->assertInertia(fn (Assert $page) => $page
            ->has('teams', 1)->where('teams.0.id', $first->id)->where('teams.0.club_name', $first->club->name));
        $data = ['title' => 'Fremdes Team', 'status' => 'completed', 'privacy_scope' => 'team', 'team_id' => $second->id];
        $this->postJson('/api/v1/training/logs', $data)->assertUnprocessable();
        $this->actingAs($coach)->postJson(route('auth.training.logs.store'), [
            ...$data, 'user_id' => $player->id,
        ])->assertForbidden();
        $this->assertDatabaseMissing('training_logs', ['title' => 'Fremdes Team']);
        $this->post(route('auth.training.logs.store'), [
            ...$data, 'team_id' => $first->id, 'user_id' => $player->id, 'title' => 'Eigenes Team',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('training_logs', ['title' => 'Eigenes Team', 'user_id' => $player->id, 'team_id' => $first->id]);
    }

    public function test_trainer_approval_and_rejection_are_visible_to_the_correct_player_only(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->givePermissionTo('system.manage');
        $admin->forceFill(['two_factor_secret' => 'synthetic-only', 'two_factor_confirmed_at' => now()])->save();
        foreach (['approve' => 'approved', 'reject' => 'rejected'] as $action => $expected) {
            $player = User::factory()->create();
            $player->assignRole('player');
            $id = $this->actingAs($player)->postJson('/api/v1/role-applications', ['type' => 'trainer'])
                ->assertCreated()->assertJsonPath('data.application.status', 'pending')->json('data.application.id');
            $this->assertFalse($player->fresh()->hasRole('coach'));
            $this->getJson('/api/v1/trainer-cockpit')->assertForbidden();
            $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
                ->putJson("/api/v1/admin/trainer-applications/{$id}/{$action}", ['review_notes' => 'Prüfung '.$action])
                ->assertOk();
            $this->actingAs($player->fresh())->getJson('/api/v1/role-applications')->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', $expected)
                ->assertJsonPath('data.0.review_notes', 'Prüfung '.$action);
            $this->assertSame($action === 'approve', $player->fresh()->hasRole('coach'));
        }
    }
}
