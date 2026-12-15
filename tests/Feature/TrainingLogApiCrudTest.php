<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingLogApiCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_training_log_and_exercise_names_survive_unicode_boundaries_on_create_and_edit(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $path = '/api/v1/training/logs';
        $name = str_repeat('Ä', 159).'🏃';
        $notes = str_repeat('Ü', 4999).'🏋';
        $body = [
            'title' => $name, 'notes' => $notes, 'status' => 'completed', 'sport_type' => 'gym',
            'entries' => [['title' => $name, 'reps' => 3, 'sets' => 1]],
        ];
        $invalid = [
            'title' => $name.'Z', 'notes' => $notes.'Z', 'entries' => [['title' => $name.'Z']],
        ];
        $this->postJson($path, $invalid + $body)->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'notes', 'entries.0.title']);
        $this->assertDatabaseCount('training_logs', 0);
        $id = $this->postJson($path, $body)->assertCreated()->assertJsonPath('data.title', $name)
            ->assertJsonPath('data.entries.0.title', $name)->assertJsonPath('data.notes', $notes)->json('data.id');
        $this->putJson("$path/$id", $invalid + $body)->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'notes', 'entries.0.title']);
        $this->putJson("$path/$id", ['title' => "\u{00a0}\u{200b}", 'entries' => [['title' => ' ']]] + $body)
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'entries.0.title']);
        $this->assertDatabaseHas('training_logs', ['id' => $id, 'title' => $name, 'notes' => $notes]);
        $this->putJson("$path/$id", ['title' => ' É '] + $body)->assertOk()
            ->assertJsonPath('data.title', 'É')->assertJsonPath('data.entries.0.title', $name);
    }

    public function test_gym_retries_store_one_private_log_and_reject_a_changed_account(): void
    {
        $user = User::factory()->create();
        $payload = [
            'gym_user_id' => $user->id,
            'title' => 'Airmius Gym',
            'sport_type' => 'gym',
            'status' => 'partial',
            'performed_at' => now()->toIso8601String(),
            'duration_minutes' => 15,
            'privacy_scope' => 'private',
            'entries' => [
                ['title' => 'Rudern', 'exercise_key' => 'row', 'set_index' => 1, 'sets' => 1,
                    'tracking_mode' => 'reps', 'weight_kg' => 42.5, 'reps' => 8, 'completed' => true],
                ['title' => 'Rudern', 'exercise_key' => 'row', 'set_index' => 2, 'sets' => 1,
                    'tracking_mode' => 'reps', 'completed' => false, 'skip_reason' => 'skipped'],
            ],
        ];
        $headers = ['Idempotency-Key' => 'gym-session-retry'];
        $this->actingAs($user, 'web');
        $first = $this->postJson('/api/v1/training/logs', $payload, $headers)
            ->assertCreated()->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.metrics.privacy_scope', 'private')
            ->assertJsonPath('data.entries.0.metrics.completed', true)
            ->assertJsonPath('data.entries.1.metrics.skip_reason', 'skipped');
        $this->postJson('/api/v1/training/logs', $payload, $headers)
            ->assertCreated()->assertHeader('X-Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/training/logs', $payload, $headers)->assertUnprocessable();
        $this->assertDatabaseCount('training_logs', 1);
    }

    public function test_mobile_user_can_create_update_and_delete_own_training_log(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/training/logs', [
            'title' => 'Lockerer Dauerlauf',
            'sport_type' => 'laufen',
            'status' => 'completed',
            'performed_at' => now()->toIso8601String(),
            'duration_minutes' => 42,
            'distance_km' => 6.2,
            'calories' => 430,
            'intensity' => 'locker',
            'privacy_scope' => 'trainer',
            'wellness' => [
                'rpe' => 5,
                'energy' => 7,
                'pain' => 0,
                'sleep_hours' => 7.5,
            ],
            'notes' => 'Gute, ruhige Einheit.',
            'entries' => [[
                'title' => 'Laufintervall',
                'duration_minutes' => 4,
                'distance_km' => 0.8,
                'intensity' => 'locker',
                'exercise_key' => 'run-intervals',
                'set_index' => 1,
                'tracking_mode' => 'distance',
                'rest_seconds' => 90,
                'completed' => true,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Lockerer Dauerlauf')
            ->assertJsonPath('data.distance_meters', 6200)
            ->assertJsonPath('data.entries.0.duration_seconds', 240)
            ->assertJsonPath('data.entries.0.metrics.exercise_key', 'run-intervals')
            ->assertJsonPath('data.entries.0.metrics.set_index', 1)
            ->assertJsonPath('data.entries.0.metrics.tracking_mode', 'distance')
            ->assertJsonPath('data.entries.0.metrics.rest_seconds', 90)
            ->assertJsonPath('data.entries.0.metrics.completed', true)
            ->assertJsonPath('data.metrics.privacy_scope', 'trainer')
            ->assertJsonPath('data.metrics.wellness.rpe', 5);

        $logId = $created->json('data.id');

        $this->putJson("/api/v1/training/logs/{$logId}", [
            'title' => 'Dauerlauf aktualisiert',
            'sport_type' => 'laufen',
            'status' => 'completed',
            'duration_minutes' => 45,
            'distance_km' => 6.5,
            'intensity' => 'mittel',
            'privacy_scope' => 'private',
            'notes' => 'Etwas schneller beendet.',
            'entries' => [[
                'title' => 'Mobilitätszirkel',
                'duration_minutes' => 12,
                'exercise_key' => 'mobility-circuit',
                'set_index' => 1,
                'tracking_mode' => 'rounds',
                'rounds' => 4,
                'rest_seconds' => 30,
                'completed' => false,
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Dauerlauf aktualisiert')
            ->assertJsonPath('data.distance_meters', 6500)
            ->assertJsonPath('data.metrics.privacy_scope', 'private')
            ->assertJsonPath('data.entries.0.metrics.tracking_mode', 'rounds')
            ->assertJsonPath('data.entries.0.metrics.rounds', 4)
            ->assertJsonPath('data.entries.0.metrics.completed', false);

        $this->deleteJson("/api/v1/training/logs/{$logId}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('training_logs', ['id' => $logId]);
    }

    public function test_mobile_user_cannot_change_another_users_training_log(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $log = $owner->trainingLogs()->create([
            'created_by' => $owner->id,
            'title' => 'Privater Log',
            'status' => 'completed',
            'performed_at' => now(),
        ]);

        Sanctum::actingAs($other);

        $this->putJson("/api/v1/training/logs/{$log->id}", [
            'title' => 'Nicht erlaubt',
            'status' => 'completed',
        ])->assertForbidden();

        $this->deleteJson("/api/v1/training/logs/{$log->id}")
            ->assertForbidden();
    }

    public function test_mobile_user_can_save_a_partially_completed_workout_with_a_skip_reason(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/training/logs', [
            'title' => 'Krafteinheit teilweise absolviert',
            'sport_type' => 'krafttraining',
            'status' => 'partial',
            'performed_at' => now()->toIso8601String(),
            'wellness' => [
                'rpe' => 7,
                'pain' => 4,
            ],
            'entries' => [
                [
                    'title' => 'Kniebeuge',
                    'exercise_key' => 'squat',
                    'substituted_for' => 'front-squat',
                    'set_index' => 1,
                    'tracking_mode' => 'reps',
                    'reps' => 8,
                    'weight_kg' => 60,
                    'completed' => true,
                ],
                [
                    'title' => 'Kniebeuge',
                    'exercise_key' => 'squat',
                    'set_index' => 2,
                    'tracking_mode' => 'reps',
                    'reps' => 8,
                    'weight_kg' => 60,
                    'completed' => false,
                    'skip_reason' => 'pain',
                ],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'partial')
            ->assertJsonPath('data.entries.0.metrics.completed', true)
            ->assertJsonPath('data.entries.0.metrics.substituted_for', 'front-squat')
            ->assertJsonPath('data.entries.1.metrics.completed', false)
            ->assertJsonPath('data.entries.1.metrics.skip_reason', 'pain')
            ->assertJsonPath('data.metrics.wellness.pain', 4);

        $this->assertDatabaseHas('training_logs', [
            'user_id' => $user->id,
            'status' => 'partial',
        ]);
    }
}
