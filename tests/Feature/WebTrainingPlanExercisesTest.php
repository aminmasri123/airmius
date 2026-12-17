<?php

namespace Tests\Feature;

use App\Models\TrainingPlan;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebTrainingPlanExercisesTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_trainer_can_create_plan_and_update_item_with_structured_exercises_sets_and_rest(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        $coach = User::factory()->create();
        $coach->assignRole('coach');

        $this->actingAs($coach)
            ->post(route('auth.training.plans.store'), [
                'title' => 'Kraftblock Oberkörper',
                'cadence' => 'weekly',
                'status' => 'draft',
                'share_permission' => 'read',
                'target_type' => 'self',
                'item_title' => 'Push Einheit',
                'item_sport_type' => 'gym',
                'item_exercises' => [
                    [
                        'exercise_key' => 'bench-press',
                        'title' => 'Bankdrücken',
                        'tracking_mode' => 'reps',
                        'notes' => 'Tempo 3-1-1',
                        'sets' => [
                            ['set_index' => 1, 'reps' => 8, 'weight_kg' => 65, 'rest_seconds' => 90],
                            ['set_index' => 2, 'reps' => 8, 'weight_kg' => 65, 'rest_seconds' => 90],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $plan = TrainingPlan::query()->where('created_by', $coach->id)->firstOrFail();
        $item = $plan->items()->sole();

        $this->assertSame('Bankdrücken', data_get($item->metrics, 'planned_exercises.0.title'));
        $this->assertSame('reps', data_get($item->metrics, 'planned_exercises.0.tracking_mode'));
        $this->assertSame(65, (int) data_get($item->metrics, 'planned_exercises.0.sets.0.weight_kg'));
        $this->assertSame(90, data_get($item->metrics, 'planned_exercises.0.sets.0.rest_seconds'));

        $this->actingAs($coach)
            ->put(route('auth.training.plans.items.update', [$plan, $item]), [
                'title' => 'Push Einheit Update',
                'sport_type' => 'gym',
                'planned_exercises' => [
                    [
                        'exercise_key' => 'bench-press',
                        'title' => 'Schrägbankdrücken',
                        'tracking_mode' => 'time',
                        'sets' => [
                            ['set_index' => 1, 'duration_minutes' => 12, 'rest_seconds' => 120],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('Schrägbankdrücken', data_get($item->metrics, 'planned_exercises.0.title'));
        $this->assertSame('time', data_get($item->metrics, 'planned_exercises.0.tracking_mode'));
        $this->assertSame(12, (int) data_get($item->metrics, 'planned_exercises.0.sets.0.duration_minutes'));
        $this->assertSame(120, data_get($item->metrics, 'planned_exercises.0.sets.0.rest_seconds'));
    }
}
