<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\ClubTrainingGroup;
use App\Models\MobileDeviceToken;
use App\Models\Notification;
use App\Models\Team;
use App\Models\TrainingPlan;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\TeamRoles;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingPlanApiCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_user_can_create_update_and_delete_training_plan(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();

        Sanctum::actingAs($coach);

        $response = $this->postJson('/api/v1/training/plans', [
            'title' => '10k Aufbau',
            'description' => 'Progressiver Laufplan',
            'cadence' => 'weekly',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addWeeks(4)->toDateString(),
            'goal' => '10 km stabil laufen',
            'phase' => 'build',
            'level' => 'intermediate',
            'weeks' => 4,
            'weekly_sessions' => 3,
            'macrocycle' => 'Herbstaufbau',
            'mesocycle' => 'Grundlagenausdauer',
            'deload_week' => 4,
            'competition_date' => now()->addWeeks(8)->toDateString(),
            'status' => 'draft',
            'share_permission' => 'write',
            'team_id' => $team->id,
            'user_ids' => [$athlete->id],
            'item_title' => 'Grundlagenlauf',
            'item_scheduled_at' => now()->toDateString(),
            'item_sport_type' => 'laufen',
            'item_duration_minutes' => 45,
            'item_distance_km' => 7.5,
            'item_load' => 'medium',
            'item_focus' => 'Zone 2',
            'item_metrics' => [
                'Abschnitt' => 'Ausdauer',
                'Trainingsziel' => 'Ausdauer',
                'Niveau' => 'intermediate',
                'Equipment' => 'Laufschuhe',
            ],
            'item_exercises' => [[
                'exercise_key' => 'zone-2-run',
                'title' => 'Zone-2-Lauf',
                'tracking_mode' => 'time',
                'notes' => 'Ruhiges, gleichmaessiges Tempo.',
                'sets' => [[
                    'set_index' => 1,
                    'duration_minutes' => 45,
                    'rest_seconds' => 0,
                ]],
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', '10k Aufbau')
            ->assertJsonPath('data.team_id', $team->id)
            ->assertJsonPath('data.can_write', true)
            ->assertJsonPath('data.can_delete', true)
            ->assertJsonPath('data.assignments_count', 1)
            ->assertJsonPath('data.settings.goal', '10 km stabil laufen')
            ->assertJsonPath('data.settings.macrocycle', 'Herbstaufbau')
            ->assertJsonPath('data.settings.deload_week', 4)
            ->assertJsonPath('data.items.0.title', 'Grundlagenlauf')
            ->assertJsonPath('data.items.0.sport_type', 'laufen')
            ->assertJsonPath('data.items.0.metrics.Abschnitt', 'Ausdauer')
            ->assertJsonPath('data.items.0.metrics.Trainingsziel', 'Ausdauer')
            ->assertJsonPath('data.items.0.metrics.Niveau', 'intermediate')
            ->assertJsonPath('data.items.0.metrics.Equipment', 'Laufschuhe')
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.exercise_key', 'zone-2-run')
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.sets.0.duration_minutes', 45);

        $planId = $response->json('data.id');
        $this->assertSame(
            now()->toDateString(),
            Carbon::parse($response->json('data.items.0.scheduled_at'))->toDateString()
        );

        $this->assertDatabaseHas('training_plans', [
            'id' => $planId,
            'created_by' => $coach->id,
            'team_id' => $team->id,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('training_plan_assignments', [
            'training_plan_id' => $planId,
            'team_id' => $team->id,
        ]);
        $this->assertDatabaseHas('training_plan_assignments', [
            'training_plan_id' => $planId,
            'user_id' => $athlete->id,
            'permission' => 'write',
        ]);

        $this->putJson("/api/v1/training/plans/{$planId}", [
            'title' => '10k Aufbau final',
            'description' => 'Angepasster Laufplan',
            'cadence' => 'weekly',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addWeeks(6)->toDateString(),
            'goal' => '10 km Wettkampf',
            'phase' => 'peak',
            'level' => 'advanced',
            'weeks' => 6,
            'weekly_sessions' => 4,
            'macrocycle' => 'Wettkampfvorbereitung',
            'mesocycle' => 'Tempo',
            'deload_week' => 5,
            'competition_date' => now()->addWeeks(6)->toDateString(),
            'status' => 'published',
            'share_permission' => 'read',
            'team_id' => $team->id,
            'user_ids' => [],
        ])
            ->assertOk()
            ->assertJsonPath('data.title', '10k Aufbau final')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.share_permission', 'read')
            ->assertJsonPath('data.settings.phase', 'peak')
            ->assertJsonPath('data.settings.mesocycle', 'Tempo')
            ->assertJsonPath('data.settings.deload_week', 5)
            ->assertJsonPath('data.assignments_count', 1);

        $this->deleteJson("/api/v1/training/plans/{$planId}")
            ->assertOk()
            ->assertJsonPath('message', 'Trainingsplan wurde gelöscht.');

        $this->assertDatabaseMissing('training_plans', ['id' => $planId]);
    }

    public function test_mobile_plan_publication_notifies_the_assigned_athlete_in_app_and_by_push(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $athlete->forceFill([
            'language' => 'en',
            'notification_channels' => ['push' => true, 'club' => true],
            'notification_quiet_time' => 'none',
        ])->save();

        MobileDeviceToken::query()->create([
            'personal_access_token_id' => $athlete->createToken('test-device')->accessToken->id,
            'user_id' => $athlete->id,
            'device_id' => 'athlete-android',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'athlete-fcm-token',
            'token_hash' => hash('sha256', 'athlete-fcm-token'),
            'channels' => ['training_updates'],
            'permissions' => ['notifications' => true],
            'timezone' => 'Europe/Berlin',
        ]);

        $plan = TrainingPlan::query()->create([
            'created_by' => $coach->id,
            'team_id' => $team->id,
            'title' => 'Individual strength plan',
            'cadence' => 'weekly',
            'status' => 'draft',
            'share_permission' => 'read',
            'settings' => [
                'target_type' => 'team',
                'team_mode' => 'individual',
            ],
        ]);
        $plan->assignments()->create([
            'user_id' => $athlete->id,
            'permission' => 'read',
        ]);

        Sanctum::actingAs($coach);

        $this->putJson("/api/v1/training/plans/{$plan->id}", [
            'title' => $plan->title,
            'cadence' => 'weekly',
            'status' => 'published',
            'share_permission' => 'read',
            'target_type' => 'team',
            'team_mode' => 'individual',
            'team_id' => $team->id,
            'user_ids' => [$athlete->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $notification = Notification::query()
            ->where('user_id', $athlete->id)
            ->where('type', 'training.plan.changed')
            ->firstOrFail();

        $this->assertSame('en', $notification->data['locale']);
        $this->assertSame('Training plan published', $notification->data['title']);
        $this->assertSame(
            'server.training.notifications.plan_published_title',
            $notification->data['i18n']['title_key'],
        );
        $this->assertSame($plan->id, $notification->data['training_plan_id']);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $coach->id,
            'type' => 'training.plan.changed',
        ]);
        $this->assertDatabaseHas('mobile_push_deliveries', [
            'notification_id' => $notification->id,
            'user_id' => $athlete->id,
            'channel' => 'training_updates',
            'provider' => 'fcm',
            'status' => 'queued',
        ]);
    }

    public function test_api_plan_items_can_be_created_updated_and_deleted(): void
    {
        [$coach, , $team] = $this->trainingFixture();
        $plan = $this->createPlan($coach, $team);

        Sanctum::actingAs($coach);

        $response = $this->postJson("/api/v1/training/plans/{$plan->id}/items", [
            'title' => 'Tempo Run',
            'sport_type' => 'laufen',
            'description' => 'Kontrolliertes Tempo.',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i:sP'),
            'duration_minutes' => 45,
            'distance_km' => 5.5,
            'calories' => 420,
            'intensity' => 'mittel',
            'load' => 'medium',
            'focus' => 'Schwelle',
            'todos' => ['Einlaufen', 'Hauptteil', 'Auslaufen'],
            'metrics' => ['pace' => '5:00'],
            'exercises' => [[
                'exercise_key' => 'run-intervals',
                'title' => '400-m-Intervall',
                'tracking_mode' => 'distance',
                'notes' => 'Kontrolliert anlaufen.',
                'sets' => [
                    [
                        'set_index' => 1,
                        'distance_km' => 0.4,
                        'duration_minutes' => 2,
                        'rest_seconds' => 90,
                    ],
                    [
                        'set_index' => 2,
                        'distance_km' => 0.4,
                        'duration_minutes' => 2,
                        'rest_seconds' => 90,
                    ],
                ],
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.title', 'Tempo Run')
            ->assertJsonPath('data.items.0.distance_meters', 5500)
            ->assertJsonPath('data.items.0.metrics.Fokus', 'Schwelle')
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.tracking_mode', 'distance')
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.sets.1.rest_seconds', 90)
            ->assertJsonPath('data.items.0.todos.0', 'Einlaufen');

        $itemId = $response->json('data.items.0.id');

        $this->putJson("/api/v1/training/plans/{$plan->id}/items/{$itemId}", [
            'title' => 'Tempo Run angepasst',
            'sport_type' => 'laufen',
            'description' => 'Mehr Umfang.',
            'duration_minutes' => 50,
            'distance_meters' => 6000,
            'calories' => 450,
            'intensity' => 'hart',
            'load' => 'high',
            'focus' => 'Tempohaerte',
            'todos_text' => "Einlaufen\nIntervalle\nCooldown",
            'metrics' => ['pace' => '4:45'],
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.title', 'Tempo Run angepasst')
            ->assertJsonPath('data.items.0.distance_meters', 6000)
            ->assertJsonPath('data.items.0.metrics.Belastung', 'high')
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.title', '400-m-Intervall')
            ->assertJsonPath('data.items.0.todos.1', 'Intervalle');

        $logResponse = $this->postJson('/api/v1/training/logs', [
            'training_plan_item_id' => $itemId,
            'title' => 'Tempo Run durchgeführt',
            'sport_type' => 'laufen',
            'status' => 'completed',
            'entries' => [[
                'title' => '400-m-Intervall',
                'exercise_key' => 'run-intervals',
                'set_index' => 1,
                'tracking_mode' => 'distance',
                'distance_km' => 0.4,
                'duration_minutes' => 1.9,
                'rest_seconds' => 90,
                'completed' => true,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.plan_item.id', $itemId)
            ->assertJsonPath('data.plan_item.metrics.planned_exercises.0.exercise_key', 'run-intervals')
            ->assertJsonPath('data.metrics.plan_snapshot.metrics.planned_exercises.0.exercise_key', 'run-intervals');

        $logId = $logResponse->json('data.id');

        $this->putJson("/api/v1/training/plans/{$plan->id}/items/{$itemId}", [
            'title' => 'Tempo Run neue Version',
            'sport_type' => 'laufen',
            'exercises' => [[
                'exercise_key' => 'hill-sprints',
                'title' => 'Bergsprints',
                'tracking_mode' => 'time',
                'sets' => [[
                    'set_index' => 1,
                    'duration_minutes' => 1,
                    'rest_seconds' => 120,
                ]],
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.metrics.planned_exercises.0.exercise_key', 'hill-sprints');

        $this->getJson("/api/v1/training/logs/{$logId}")
            ->assertOk()
            ->assertJsonPath('data.plan_item.metrics.planned_exercises.0.exercise_key', 'hill-sprints')
            ->assertJsonPath('data.metrics.plan_snapshot.metrics.planned_exercises.0.exercise_key', 'run-intervals');

        $this->deleteJson("/api/v1/training/plans/{$plan->id}/items/{$itemId}")
            ->assertOk()
            ->assertJsonPath('data.items', []);

        $this->assertDatabaseMissing('training_plan_items', ['id' => $itemId]);
    }

    public function test_api_plan_item_image_can_be_uploaded_and_replaced(): void
    {
        Storage::fake('public');
        [$coach, , $team] = $this->trainingFixture();
        $plan = $this->createPlan($coach, $team);

        Sanctum::actingAs($coach);

        $created = $this->post("/api/v1/training/plans/{$plan->id}/items", [
            'title' => 'Technikeinheit',
            'sport_type' => 'laufen',
            'todos_text' => "Mobilisieren\nLauf-ABC",
            'week' => 2,
            'calories' => 280,
            'load' => 'medium',
            'focus' => 'Lauftechnik',
            'metrics' => ['Kadenz' => '170 spm'],
            'image' => UploadedFile::fake()->image('technik.jpg', 900, 600),
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.title', 'Technikeinheit')
            ->assertJsonPath('data.items.0.todos.1', 'Lauf-ABC')
            ->assertJsonPath('data.items.0.metrics.Woche', 2)
            ->assertJsonPath('data.items.0.metrics.Kadenz', '170 spm');

        $itemId = $created->json('data.items.0.id');
        $firstPath = $plan->items()->findOrFail($itemId)->image_path;
        Storage::disk('public')->assertExists($firstPath);
        $this->assertNotEmpty($created->json('data.items.0.image_url'));

        $updated = $this->post("/api/v1/training/plans/{$plan->id}/items/{$itemId}", [
            '_method' => 'PUT',
            'title' => 'Technikeinheit aktualisiert',
            'sport_type' => 'laufen',
            'image' => UploadedFile::fake()->image('technik-neu.png', 800, 800),
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.title', 'Technikeinheit aktualisiert');

        $secondPath = $plan->items()->findOrFail($itemId)->image_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        $this->assertNotEmpty($updated->json('data.items.0.image_url'));
    }

    public function test_read_only_assigned_user_cannot_modify_training_plan_or_items(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $plan = $this->createPlan($coach, $team, 'read');
        $item = $plan->items()->create([
            'title' => 'Long Run',
            'sport_type' => 'laufen',
        ]);

        $plan->assignments()->create([
            'user_id' => $athlete->id,
            'permission' => 'read',
        ]);

        Sanctum::actingAs($athlete);

        $this->putJson("/api/v1/training/plans/{$plan->id}", [
            'title' => 'Nicht erlaubt',
            'cadence' => 'weekly',
            'status' => 'published',
            'share_permission' => 'read',
        ])->assertForbidden();

        $this->putJson("/api/v1/training/plans/{$plan->id}/items/{$item->id}", [
            'title' => 'Nicht erlaubt',
        ])->assertForbidden();

        $this->deleteJson("/api/v1/training/plans/{$plan->id}")
            ->assertForbidden();
    }

    public function test_mobile_api_supports_publish_duplicate_and_missed_training_workflow(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $plan = $this->createPlan($coach, $team);
        $plan->update(['status' => 'draft']);
        $item = $plan->items()->create([
            'title' => 'Tempolauf',
            'sport_type' => 'laufen',
            'duration_minutes' => 45,
            'sort_order' => 1,
        ]);

        Sanctum::actingAs($coach);

        $this->postJson("/api/v1/training/plans/{$plan->id}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $copy = $this->postJson("/api/v1/training/plans/{$plan->id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.items.0.title', 'Tempolauf');
        $this->assertNotSame($plan->id, $copy->json('data.id'));

        $this->postJson("/api/v1/training/plans/{$plan->id}/items/{$item->id}/duplicate")
            ->assertCreated()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.1.title', 'Tempolauf Kopie');

        Sanctum::actingAs($athlete);
        $missed = $this->postJson("/api/v1/training/plans/{$plan->id}/items/{$item->id}/missed", [
            'reason' => 'krank',
            'notes' => 'Heute ist Erholung sicherer.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'missed')
            ->assertJsonPath('data.user_id', $athlete->id)
            ->assertJsonPath('data.metrics.missed_reason', 'krank');

        $this->getJson('/api/v1/training/logs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $missed->json('data.id'))
            ->assertJsonPath('data.0.status', 'missed');

        $this->getJson('/api/v1/training/logs/'.$missed->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.metrics.missed_reason', 'krank');

        $teammate = User::factory()->create();
        $team->users()->attach($teammate->id, ['role' => TeamRoles::PLAYER]);
        $coach->update(['language' => 'de']);

        $missedUrl = "/api/v1/training/plans/{$plan->id}/items/{$item->id}/missed";
        $this->postJson($missedUrl, ['reason' => 'krank', 'notify_trainer' => false])
            ->assertCreated();
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $coach->id,
            'type' => 'training.plan.changed',
        ]);

        $this->postJson($missedUrl, [
            'reason' => 'krank',
            'notes' => 'Heute ist Erholung sicherer.',
            'notify_trainer' => true,
        ])->assertCreated();

        $notification = Notification::query()
            ->where('user_id', $coach->id)
            ->where('type', 'training.plan.changed')
            ->sole();
        $this->assertSame(
            "{$athlete->name} hat „Tempolauf“ im Plan „Grundlagenplan“ als nicht gemacht markiert. Grund: Krank. Notiz: Heute ist Erholung sicherer.",
            $notification->data['body'],
        );
        $this->assertSame(route('auth.training.logs.show', $missed->json('data.id')), $notification->data['url']);
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $teammate->id,
            'type' => 'training.plan.changed',
        ]);
    }

    public function test_mobile_api_notifies_only_the_authorized_coach_when_athlete_opts_in_at_completion(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $coach->update(['language' => 'de']);
        $teammate = User::factory()->create();
        $team->users()->attach($teammate->id, ['role' => TeamRoles::PLAYER]);
        $plan = $this->createPlan($coach, $team);
        $item = $plan->items()->create(['title' => 'Tempolauf', 'sport_type' => 'laufen']);
        $payload = [
            'title' => $item->title,
            'training_plan_item_id' => $item->id,
            'status' => 'completed',
            'duration_minutes' => 30,
        ];

        Sanctum::actingAs($athlete);
        $this->postJson('/api/v1/training/logs', $payload + ['notify_trainer' => false])->assertCreated();
        $this->postJson('/api/v1/training/logs', $payload + [
            'notify_trainer' => true,
            'privacy_scope' => 'private',
        ])->assertCreated();
        $this->assertDatabaseMissing('notifications', ['type' => 'training.log.saved']);

        $saved = $this->postJson('/api/v1/training/logs', $payload + [
            'notify_trainer' => true,
            'privacy_scope' => 'trainer',
        ])->assertCreated();

        $notice = Notification::query()->where('type', 'training.log.saved')->sole();
        $this->assertEquals($coach->id, $notice->user_id);
        $this->assertSame($saved->json('data.id'), $notice->data['training_log_id']);
        $this->assertSame(
            "{$athlete->name} hat die Einheit „Tempolauf“ aus dem Plan „Grundlagenplan“ dokumentiert.",
            $notice->data['body'],
        );
    }

    public function test_athlete_can_opt_in_to_notify_coach_again_after_correcting_log(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $coach->update(['language' => 'de']);
        $plan = $this->createPlan($coach, $team);
        $item = $plan->items()->create(['title' => 'Tempolauf', 'sport_type' => 'laufen']);

        Sanctum::actingAs($athlete);
        $logId = $this->postJson('/api/v1/training/logs', [
            'title' => 'Tempolauf', 'training_plan_item_id' => $item->id,
            'status' => 'completed', 'duration_minutes' => 30,
            'privacy_scope' => 'trainer', 'notify_trainer' => false,
            'wellness' => ['rpe' => 7, 'pain' => 2],
        ])->assertCreated()->json('data.id');

        $payload = [
            'title' => 'Tempolauf korrigiert', 'training_plan_item_id' => $item->id,
            'status' => 'completed', 'duration_minutes' => 35,
            'privacy_scope' => 'trainer', 'wellness' => ['rpe' => 8, 'pain' => 3],
        ];
        $this->putJson("/api/v1/training/logs/{$logId}", $payload + ['notify_trainer' => false])
            ->assertOk()->assertJsonPath('data.metrics.wellness.pain', 3);
        $this->assertDatabaseMissing('notifications', ['type' => 'training.log.updated']);

        $this->putJson("/api/v1/training/logs/{$logId}", [
            ...$payload, 'privacy_scope' => 'private', 'notify_trainer' => true,
        ])->assertOk();
        $this->assertDatabaseMissing('notifications', ['type' => 'training.log.updated']);

        $this->putJson("/api/v1/training/logs/{$logId}", [
            ...$payload, 'notify_trainer' => true,
        ])->assertOk();
        $notice = Notification::query()->where('type', 'training.log.updated')->sole();
        $this->assertEquals($coach->id, $notice->user_id);
        $this->assertSame($logId, $notice->data['training_log_id']);
        $this->assertStringContainsString($athlete->name, $notice->data['body']);
    }

    public function test_mobile_api_can_save_and_instantiate_scoped_training_templates(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $plan = $this->createPlan($coach, $team);
        $plan->items()->create([
            'title' => 'Grundlageneinheit',
            'scheduled_at' => now()->addDay(),
            'sort_order' => 1,
        ]);

        Sanctum::actingAs($coach);

        $template = $this->postJson("/api/v1/training/plans/{$plan->id}/template", [
            'title' => 'Grundlagen Vorlage',
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Grundlagen Vorlage')
            ->assertJsonPath('data.is_template', true)
            ->assertJsonPath('data.is_template_copy', false)
            ->assertJsonPath('data.assignments_count', 0)
            ->assertJsonPath('data.items.0.title', 'Grundlageneinheit');

        $templateId = $template->json('data.id');

        $this->getJson('/api/v1/training/templates')
            ->assertOk()
            ->assertJsonPath('data.0.id', $templateId)
            ->assertJsonPath('data.0.is_template', true);

        Sanctum::actingAs($athlete);

        // A template copy starts as a private draft, even when a team is retained.
        $this->postJson("/api/v1/training/templates/{$templateId}/instantiate", [])->assertNotFound();
        Sanctum::actingAs($coach);
        $this->postJson("/api/v1/training/plans/{$templateId}/publish")->assertOk();
        Sanctum::actingAs($athlete);

        $this->postJson("/api/v1/training/templates/{$templateId}/instantiate", [
            'title' => 'Neue Grundlagenwoche',
            'starts_on' => now()->addWeek()->toDateString(),
            'ends_on' => now()->addWeeks(2)->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.target_type', 'self')
            ->assertJsonPath('data.assignments_count', 0)
            ->assertJsonPath('data.can_manage_audience', false);

        Sanctum::actingAs($coach);

        $copy = $this->postJson("/api/v1/training/templates/{$templateId}/instantiate", [
            'title' => 'Neue Grundlagenwoche',
            'starts_on' => now()->addWeek()->toDateString(),
            'ends_on' => now()->addWeeks(2)->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Neue Grundlagenwoche')
            ->assertJsonPath('data.is_template', false)
            ->assertJsonPath('data.is_template_copy', true)
            ->assertJsonPath('data.team_id', null)
            ->assertJsonPath('data.target_type', 'self')
            ->assertJsonPath('data.assignments_count', 0)
            ->assertJsonPath('data.items.0.scheduled_at', null);

        $copyId = $copy->json('data.id');
        $this->assertNotSame($templateId, $copyId);
        $this->assertDatabaseHas('training_plans', [
            'id' => $copyId,
            'created_by' => $coach->id,
            'team_id' => null,
            'status' => 'draft',
        ]);
        $this->assertDatabaseMissing('training_plan_assignments', [
            'training_plan_id' => $copyId,
        ]);

        $this->putJson("/api/v1/training/plans/{$copyId}", [
            'title' => 'Individuelle Grundlagenwoche',
            'description' => 'An die aktuelle Belastbarkeit angepasst.',
            'cadence' => 'weekly',
            'starts_on' => now()->addWeek()->toDateString(),
            'ends_on' => now()->addWeeks(2)->toDateString(),
            'status' => 'published',
            'share_permission' => 'read',
            'target_type' => 'team',
            'team_mode' => 'individual',
            'team_id' => $team->id,
            'user_ids' => [$athlete->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.assignments_count', 1)
            ->assertJsonPath('data.assignments.0.user.id', $athlete->id);

        $this->assertDatabaseHas('training_plan_assignments', [
            'training_plan_id' => $copyId,
            'user_id' => $athlete->id,
            'permission' => 'read',
        ]);

        $otherAthlete = User::factory()->create();
        $team->users()->attach($otherAthlete->id, ['role' => TeamRoles::PLAYER]);

        Sanctum::actingAs($otherAthlete);
        $this->getJson("/api/v1/training/plans/{$copyId}")->assertNotFound();

        Sanctum::actingAs($athlete);
        $this->getJson("/api/v1/training/plans/{$copyId}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Individuelle Grundlagenwoche');
    }

    public function test_foreign_sessions_cannot_be_linked_to_plans_or_exposed_through_an_existing_reference(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        [$other, , $foreign] = $this->trainingFixture();
        $session = TrainingSession::create([
            'created_by' => $other->id, 'club_id' => $foreign->club_id, 'team_id' => $foreign->id,
            'title' => 'Fremder Trainingsinhalt', 'duration_minutes' => 28, 'status' => 'ready', 'is_active' => true,
        ]);
        $plan = $this->createPlan($coach, $team, 'read');
        $item = $plan->items()->create(['title' => 'Alte Referenz', 'training_session_id' => $session->id, 'sort_order' => 1]);
        $path = '/api/v1/training/plans/'.$plan->id;
        Sanctum::actingAs($athlete);
        $this->getJson($path)->assertOk()->assertJsonPath('data.items.0.training_session_id', null)
            ->assertJsonPath('data.items.0.training_session', null);
        Sanctum::actingAs($coach);
        $this->getJson('/api/v1/training/sessions/'.$session->id)->assertNotFound();
        $input = ['title' => 'Neuer Versuch', 'training_session_id' => $session->id];
        $this->postJson($path.'/items', $input)->assertUnprocessable()->assertJsonValidationErrors('training_session_id');
        $this->putJson($path.'/items/'.$item->id, $input)->assertUnprocessable()->assertJsonValidationErrors('training_session_id');
        $this->postJson('/api/v1/training/plans', [
            'title' => 'Neuer Plan', 'cadence' => 'weekly', 'status' => 'draft', 'share_permission' => 'read',
            'item_title' => 'Einheit', 'item_training_session_id' => $session->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('item_training_session_id');
        $this->assertSame(1, $plan->items()->count());
    }

    public function test_handover_requires_a_trainer_of_the_target_team_and_keeps_staff_notes_private(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        [$outsider] = $this->trainingFixture();
        $backup = User::factory()->create();
        $team->users()->attach($backup->id, ['role' => TeamRoles::COACH]);
        $plan = $this->createPlan($coach, $team, 'read');
        $url = "/api/v1/training/plans/{$plan->id}";
        Sanctum::actingAs($coach);
        foreach ([$outsider, $athlete, $coach] as $invalid) {
            $this->postJson($url.'/handover', ['to_user_id' => $invalid->id])->assertUnprocessable();
        }
        $this->postJson($url.'/handover', [
            'to_user_id' => $backup->id, 'from_user_id' => $outsider->id,
        ])->assertUnprocessable();
        $this->assertSame(0, $plan->handovers()->count());
        $this->assertSame(0, $plan->assignments()->whereNotNull('user_id')->count());
        $this->postJson($url.'/handover', [
            'to_user_id' => $backup->id, 'handover_note' => 'Interne Absprache',
        ])->assertCreated();
        Sanctum::actingAs($athlete);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_write', false)
            ->assertJsonMissingPath('data.handovers')->assertJsonMissingPath('data.history');
        Sanctum::actingAs($backup);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_write', true)
            ->assertJsonPath('data.handovers.0.handover_note', 'Interne Absprache');
        Sanctum::actingAs($outsider);
        $this->getJson($url)->assertNotFound();
    }

    public function test_web_template_copy_requires_a_visible_plan_and_current_team_management(): void
    {
        [$coach, , $team] = $this->trainingFixture();
        [$foreign] = $this->trainingFixture();
        $template = $this->createPlan($coach, $team, 'read');
        $template->update(['settings' => ['is_template' => true]]);
        $path = "/training/plans/{$template->id}/duplicate";

        $this->actingAs($foreign)->postJson($path)->assertForbidden();
        $team->users()->attach($foreign->id, ['role' => TeamRoles::PLAYER]);
        $this->actingAs($foreign)->postJson($path)->assertForbidden();
        $this->assertDatabaseCount('training_plans', 1);
        $this->actingAs($coach)->postJson($path)->assertRedirect();
        $this->assertDatabaseCount('training_plans', 2);
    }

    public function test_former_trainer_keeps_player_read_access_but_not_plan_management_for_that_team(): void
    {
        [$coach, , $team] = $this->trainingFixture();
        $former = User::factory()->create();
        $second = Team::factory()->create(['club_id' => $team->club_id]);
        $team->users()->attach($former->id, ['role' => TeamRoles::COACH]);
        $second->users()->attach($former->id, ['role' => TeamRoles::COACH]);
        $plan = $this->createPlan($former, $team, 'write');
        $other = $this->createPlan($former, $second, 'write');
        $url = "/api/v1/training/plans/{$plan->id}";
        Sanctum::actingAs($former);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_write', true);
        $team->users()->updateExistingPivot($former->id, ['role' => TeamRoles::PLAYER]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_write', false)->assertJsonPath('data.can_delete', false);
        $this->postJson($url.'/items', ['title' => 'Nicht erlaubt'])->assertForbidden();
        $this->postJson($url.'/publish')->assertForbidden();
        $this->postJson($url.'/duplicate')->assertForbidden();
        $this->postJson($url.'/handover', ['to_user_id' => $coach->id])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->postJson('/api/v1/training/plans', [
            'title' => 'Neuer Plan', 'team_id' => $team->id, 'target_type' => 'team',
            'cadence' => 'weekly', 'share_permission' => 'read', 'status' => 'draft',
        ])->assertUnprocessable()->assertJsonValidationErrors('team_id');
        $this->getJson("/api/v1/training/plans/{$other->id}")->assertOk()->assertJsonPath('data.can_write', true);
    }

    public function test_api_supports_week_month_and_season_plans_from_sessions_with_handover_and_history(): void
    {
        [$coach, $athlete, $team] = $this->trainingFixture();
        $substitute = User::factory()->create();
        $team->users()->attach($substitute->id, ['role' => TeamRoles::COACH]);
        $trainingGroup = ClubTrainingGroup::query()->create([
            'club_id' => $team->club_id,
            'name' => 'U16 Leistungsgruppe',
            'sport_type' => 'football',
        ]);
        $team->forceFill(['club_training_group_id' => $trainingGroup->id])->save();
        $session = TrainingSession::query()->create([
            'created_by' => $coach->id,
            'club_id' => $team->club_id,
            'team_id' => $team->id,
            'title' => 'Pressing Session',
            'goals' => ['Pressing sauber ausloesen'],
            'phases' => [['title' => 'Hauptteil', 'duration_minutes' => 50]],
            'exercises' => [],
            'materials' => ['Baelle'],
            'duration_minutes' => 75,
            'status' => 'ready',
            'revision' => 1,
            'is_active' => true,
        ]);

        Sanctum::actingAs($coach);

        $created = $this->postJson('/api/v1/training/plans', [
            'title' => 'Saisonplan Hinrunde',
            'description' => 'Aus integrierten Sessions aufgebaut.',
            'cadence' => 'seasonal',
            'period_type' => 'season',
            'period_index' => 1,
            'season_label' => '2026/27 Hinrunde',
            'starts_on' => '2026-08-01',
            'ends_on' => '2026-12-15',
            'status' => 'published',
            'share_permission' => 'write',
            'target_type' => 'team',
            'team_mode' => 'individual',
            'team_id' => $team->id,
            'club_training_group_id' => $trainingGroup->id,
            'user_ids' => [$athlete->id],
            'change_note' => 'Saisonplanung erstellt',
            'item_title' => 'Pressing Woche 1',
            'item_scheduled_at' => '2026-08-04 18:00:00',
            'item_period_week' => 1,
            'item_period_month' => 8,
            'item_training_session_id' => $session->id,
            'item_sport_type' => 'football',
            'item_duration_minutes' => 75,
        ])
            ->assertCreated()
            ->assertJsonPath('data.period_type', 'season')
            ->assertJsonPath('data.period_index', 1)
            ->assertJsonPath('data.season_label', '2026/27 Hinrunde')
            ->assertJsonPath('data.training_group.id', $trainingGroup->id)
            ->assertJsonPath('data.assignments_count', 2)
            ->assertJsonPath('data.items.0.period_week', 1)
            ->assertJsonPath('data.items.0.period_month', 8)
            ->assertJsonPath('data.items.0.training_session.id', $session->id)
            ->assertJsonPath('data.history.0.event', 'plan.created')
            ->assertJsonPath('data.history.0.note', 'Saisonplanung erstellt');

        $planId = $created->json('data.id');

        $this->postJson("/api/v1/training/plans/{$planId}/items", [
            'title' => 'Monatsblock September',
            'sport_type' => 'football',
            'scheduled_at' => '2026-09-01 18:00:00',
            'period_week' => 5,
            'period_month' => 9,
            'training_session_id' => $session->id,
            'duration_minutes' => 80,
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.1.period_week', 5)
            ->assertJsonPath('data.items.1.period_month', 9);

        $handover = $this->postJson("/api/v1/training/plans/{$planId}/handover", [
            'to_user_id' => $substitute->id,
            'starts_at' => '2026-09-12 08:00:00',
            'ends_at' => '2026-09-19 20:00:00',
            'handover_note' => 'Urlaubsvertretung fuer Septemberblock',
            'responsibilities' => ['Einheit leiten', 'Anwesenheit pruefen'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.handovers.0.to_user.id', $substitute->id)
            ->assertJsonPath('data.handovers.0.responsibilities.1', 'Anwesenheit pruefen')
            ->assertJsonPath('data.history.0.event', 'handover.created');

        $this->assertDatabaseHas('training_plan_assignments', [
            'training_plan_id' => $planId,
            'user_id' => $substitute->id,
            'permission' => 'write',
        ]);
        $this->assertDatabaseHas('training_plan_assignments', [
            'training_plan_id' => $planId,
            'club_training_group_id' => $trainingGroup->id,
            'permission' => 'write',
        ]);
        $this->assertDatabaseHas('training_plan_history_entries', [
            'training_plan_id' => $planId,
            'event' => 'handover.created',
            'note' => 'Urlaubsvertretung fuer Septemberblock',
        ]);

        Sanctum::actingAs($substitute);
        $this->getJson("/api/v1/training/plans/{$planId}")
            ->assertOk()
            ->assertJsonPath('data.can_write', true)
            ->assertJsonPath('data.handovers.0.handover_note', $handover->json('data.handovers.0.handover_note'));
    }

    public function test_athletes_can_create_personal_plans_but_only_staff_can_manage_shared_plans(): void
    {
        $owner = User::factory()->create();
        $coach = User::factory()->create();
        $president = User::factory()->create();
        $captain = User::factory()->create();
        $player = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);

        $team->users()->attach([
            $coach->id => ['role' => TeamRoles::COACH],
            $president->id => ['role' => TeamRoles::CLUB_PRESIDENT],
            $captain->id => ['role' => TeamRoles::CAPTAIN],
            $player->id => ['role' => TeamRoles::PLAYER],
        ]);

        $payload = [
            'title' => 'Sommerplan',
            'cadence' => 'weekly',
            'status' => 'draft',
            'share_permission' => 'write',
            'team_id' => $team->id,
            'item_title' => 'Grundlageneinheit',
        ];

        foreach ([$coach, $owner, $president] as $manager) {
            Sanctum::actingAs($manager);

            $this->postJson('/api/v1/training/plans', $payload)
                ->assertCreated()
                ->assertJsonPath('data.can_write', true)
                ->assertJsonPath('data.can_manage_audience', true);
        }

        foreach ([$captain, $player] as $restrictedUser) {
            Sanctum::actingAs($restrictedUser);

            $this->getJson('/api/v1/training/plans')
                ->assertOk()
                ->assertJsonPath('capabilities.can_manage_training_plans', false)
                ->assertJsonPath('capabilities.can_create_personal_training_plans', true);

            $this->postJson('/api/v1/training/plans', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('target_type');

            $personalPayload = $payload;
            $personalPayload['title'] = 'Mein persönlicher Plan';
            $personalPayload['target_type'] = 'self';
            $personalPayload['team_id'] = null;
            $personalPayload['user_ids'] = [];

            $personal = $this->postJson('/api/v1/training/plans', $personalPayload)
                ->assertCreated()
                ->assertJsonPath('data.can_write', true)
                ->assertJsonPath('data.can_manage_audience', false)
                ->assertJsonPath('data.target_type', 'self')
                ->assertJsonPath('data.team_id', null);

            $template = $this->postJson("/api/v1/training/plans/{$personal->json('data.id')}/template")
                ->assertCreated();
            $this->postJson("/api/v1/training/templates/{$template->json('data.id')}/instantiate")
                ->assertCreated()
                ->assertJsonPath('data.target_type', 'self')
                ->assertJsonPath('data.can_manage_audience', false);
        }

        $plan = TrainingPlan::query()->where('created_by', $coach->id)->firstOrFail();

        foreach ([$captain, $player] as $restrictedUser) {
            Sanctum::actingAs($restrictedUser);

            $this->putJson("/api/v1/training/plans/{$plan->id}", [])
                ->assertForbidden();

            $this->postJson("/api/v1/training/plans/{$plan->id}/items", [])
                ->assertForbidden();
        }
    }

    public function test_scoped_training_plan_right_limits_team_targets_and_respects_explicit_denial(): void
    {
        $owner = User::factory()->create();
        $specialist = User::factory()->create();
        $deniedTrainer = User::factory()->create();
        $deniedDirectCoach = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $assignedTeam = Team::factory()->create(['club_id' => $club->id]);
        $hiddenTeam = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($specialist->id, ['role' => 'member', 'membership_status' => 'active']);
        $club->users()->attach($deniedTrainer->id, [
            'role' => 'trainer',
            'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::TRAINING_PLANS_EDIT => false],
        ]);
        $club->users()->attach($deniedDirectCoach->id, [
            'role' => 'member',
            'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::TRAINING_PLANS_EDIT => false],
        ]);
        $assignedTeam->users()->attach($deniedDirectCoach->id, ['role' => TeamRoles::COACH]);
        $role = ClubRoleDefinition::query()->create([
            'club_id' => $club->id,
            'key' => 'team_plan_editor',
            'name' => 'Team plan editor',
            'permissions' => [ClubPermissions::TRAINING_PLANS_EDIT],
            'is_active' => true,
        ]);
        ClubRoleAssignment::query()->create([
            'club_id' => $club->id,
            'club_role_definition_id' => $role->id,
            'user_id' => $specialist->id,
            'scope_type' => 'team',
            'scope_id' => $assignedTeam->id,
            'scope_key' => 'team:'.$assignedTeam->id,
            'assigned_by' => $owner->id,
        ]);
        $payload = [
            'title' => 'Scoped team plan',
            'cadence' => 'weekly',
            'status' => 'draft',
            'share_permission' => 'write',
            'target_type' => 'team',
        ];

        Sanctum::actingAs($specialist);
        $this->getJson('/api/v1/training/plans')
            ->assertOk()
            ->assertJsonPath('capabilities.can_manage_training_plans', true);
        $this->postJson('/api/v1/training/plans', $payload + ['team_id' => $assignedTeam->id])
            ->assertCreated()
            ->assertJsonPath('data.team_id', $assignedTeam->id);
        $this->postJson('/api/v1/training/plans', $payload + ['team_id' => $hiddenTeam->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team_id');

        Sanctum::actingAs($deniedTrainer);
        $this->getJson('/api/v1/training/plans')
            ->assertOk()
            ->assertJsonPath('capabilities.can_manage_training_plans', false);
        $this->postJson('/api/v1/training/plans', $payload + ['team_id' => $assignedTeam->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team_id');

        Sanctum::actingAs($deniedDirectCoach);
        $this->getJson('/api/v1/training/plans')
            ->assertOk()
            ->assertJsonPath('capabilities.can_manage_training_plans', false);
        $this->postJson('/api/v1/training/plans', $payload + ['team_id' => $assignedTeam->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('team_id');
    }

    private function trainingFixture(): array
    {
        $coach = User::factory()->create();
        $athlete = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $coach->id]);
        $team = Team::factory()->create([
            'club_id' => $club->id,
            'sport_type' => 'laufen',
        ]);

        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach($athlete->id, ['role' => TeamRoles::PLAYER]);

        return [$coach, $athlete, $team];
    }

    private function createPlan(User $coach, Team $team, string $permission = 'write'): TrainingPlan
    {
        $plan = TrainingPlan::query()->create([
            'created_by' => $coach->id,
            'team_id' => $team->id,
            'title' => 'Grundlagenplan',
            'cadence' => 'weekly',
            'status' => 'published',
            'share_permission' => $permission,
            'settings' => ['goal' => 'Grundlage'],
        ]);

        $plan->assignments()->create([
            'team_id' => $team->id,
            'permission' => $permission,
        ]);

        return $plan;
    }
}
