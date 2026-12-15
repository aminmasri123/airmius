<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TrainingAiGeneration;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Services\Training\TrainingAiPlanService;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingAiSafetyProofTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_and_mobile_ai_plan_storage_require_an_accepted_untampered_preview(): void
    {
        $coach = $this->coach();
        $service = app(TrainingAiPlanService::class);
        $plan = $service->attachSafetyProof($coach, $this->safePlan());

        $this->actingAs($coach)
            ->postJson(route('auth.training.ai.plans.store'), $this->storePayload($plan, false))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accepted_ai_safety');

        $tampered = $plan;
        $tampered['title'] = 'Manipulierter Plan';

        $this->actingAs($coach)
            ->postJson(route('auth.training.ai.plans.store'), $this->storePayload($tampered))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('plan.safety_token');

        $this->actingAs($coach)
            ->postJson(route('auth.training.ai.plans.store'), $this->storePayload($plan))
            ->assertCreated()
            ->assertJsonPath('plan.title', 'Sicherer Laufplan')
            ->assertJsonPath('plan.settings.ai_generation.safety_gate.accepted_by_user', true);

        Sanctum::actingAs($coach);

        $this->postJson('/api/v1/training/ai/plans', $this->storePayload($plan))
            ->assertCreated()
            ->assertJsonPath('plan.title', 'Sicherer Laufplan');

        $this->assertSame(2, TrainingPlan::query()->where('title', 'Sicherer Laufplan')->count());
    }

    public function test_blocked_or_foreign_ai_preview_cannot_be_saved(): void
    {
        $coach = $this->coach();
        $service = app(TrainingAiPlanService::class);
        $blockedPlan = $this->safePlan();
        $blockedPlan['quality_check']['score'] = 20;
        $blocked = $service->attachSafetyProof($coach, $blockedPlan);

        $this->actingAs($coach)
            ->postJson(route('auth.training.ai.plans.store'), $this->storePayload($blocked))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('plan.safety_token');

        $otherCoach = $this->coach();
        $foreign = $service->attachSafetyProof($otherCoach, $this->safePlan());

        $this->actingAs($coach)
            ->postJson(route('auth.training.ai.plans.store'), $this->storePayload($foreign))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('plan.safety_token');
    }

    public function test_confirmed_generation_is_not_restored_or_duplicated_when_the_other_client_already_has_a_preview(): void
    {
        $coach = $this->coach();
        $generation = TrainingAiGeneration::create([
            'user_id' => $coach->id, 'status' => 'completed', 'context' => [], 'result' => $this->safePlan(),
        ]);
        $latest = route('auth.training.ai.generations.show');
        $web = $this->actingAs($coach)->getJson($latest)->assertOk()->json('plan');
        Sanctum::actingAs($coach);
        $mobile = $this->getJson('/api/v1/training/ai/generations/latest')->assertOk()->json('plan');

        $this->postJson(route('auth.training.ai.plans.store'), $this->storePayload($web, false))
            ->assertUnprocessable();
        $this->getJson($latest)->assertOk()->assertJsonPath('id', $generation->id);
        $this->postJson(route('auth.training.ai.plans.store'), $this->storePayload($web))->assertCreated();
        $this->getJson($latest)->assertOk()->assertJsonPath('status', 'none')->assertJsonMissingPath('plan');
        $this->getJson('/api/v1/training/ai/generations/latest')->assertOk()->assertJsonPath('status', 'none');
        $this->postJson('/api/v1/training/ai/plans', $this->storePayload($mobile))
            ->assertUnprocessable()->assertJsonValidationErrors('plan.safety_token');
        $this->assertSame(1, TrainingPlan::query()->where('created_by', $coach->id)->count());
    }

    private function coach(): User
    {
        $coach = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $coach->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);

        return $coach;
    }

    public function test_detailed_instructions_survive_signed_draft_storage(): void
    {
        $coach = $this->coach();
        $plan = $this->safePlan();
        $description = "Aufwärmen: Lockeres Laufen — 10 Minuten\nIntensität: Sprechtempo\n\nHauptteil: Skippings — 2 × 20 Meter\nAufrecht bleiben. Pause: Zurückgehen.\n\nAbschluss: Langsames Gehen — 5 Minuten\n\nAnpassung: Eine Wiederholung weniger.";
        $plan['items'][0]['description'] = $description;
        $signed = app(TrainingAiPlanService::class)->attachSafetyProof($coach, $plan);
        Sanctum::actingAs($coach);
        $payload = $this->storePayload($signed);
        $payload['status'] = 'draft';
        $this->postJson('/api/v1/training/ai/plans', $payload)->assertCreated();
        $this->assertSame($description, TrainingPlan::where('title', $plan['title'])->firstOrFail()->items()->firstOrFail()->description);
    }

    public function test_generated_whitespace_and_empty_fields_survive_draft_storage(): void
    {
        $coach = $this->coach();
        $plan = $this->safePlan();
        $plan['summary'] = "  Ein kontrollierter Aufbau.\n";
        $plan['items'][0]['description'] = '';
        $plan = app(TrainingAiPlanService::class)->attachSafetyProof($coach, $plan);
        $payload = $this->storePayload($plan);
        $payload['status'] = 'draft';
        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/training/ai/plans', $payload)->assertCreated();
    }

    private function safePlan(): array
    {
        return [
            'needs_user_confirmation' => true,
            'title' => 'Sicherer Laufplan',
            'summary' => 'Ein kontrollierter Aufbau.',
            'convincing_explanation' => 'Belastung und Erholung wechseln sich ab.',
            'progression_logic' => ['Umfang steigt schrittweise.'],
            'analysis_tips' => ['Belastung beobachten.'],
            'adjustment_tips' => [],
            'warnings' => [],
            'quality_check' => [
                'score' => 88,
                'risk' => 'niedrig',
                'checks' => [[
                    'key' => 'load',
                    'label' => 'Belastung',
                    'status' => 'ok',
                    'message' => 'Plausibel.',
                ]],
            ],
            'settings' => [
                'goal' => '10 km stabil laufen',
                'phase' => 'build',
                'level' => 'intermediate',
                'weeks' => 4,
                'weekly_sessions' => 2,
            ],
            'items' => [[
                'week' => 1,
                'title' => 'Lockerer Lauf',
                'sport_type' => 'laufen',
                'duration_minutes' => 35,
                'distance_km' => 5,
                'intensity' => 'locker',
                'load' => 'low',
                'todos' => [],
                'metrics' => [],
            ]],
        ];
    }

    private function storePayload(array $plan, bool $accepted = true): array
    {
        return [
            'plan' => $plan,
            'starts_on' => now()->addDay()->toDateString(),
            'status' => 'published',
            'share_permission' => 'read',
            'accepted_ai_safety' => $accepted,
        ];
    }
}
