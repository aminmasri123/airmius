<?php

namespace Tests\Feature;

use App\Services\Ai\AirmiusAiService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use App\Models\TrainingAiGeneration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TrainingAiBatchTest extends TestCase
{
    use RefreshDatabase;

    private function response(int $count): array
    {
        $item = ['title' => 'Lockerer Lauf', 'duration_minutes' => 30, 'adaptation' => '5 Minuten kürzer laufen',
            'steps' => array_map(fn ($phase) => ['phase' => $phase, 'exercise' => 'Lockeres Laufen',
                'prescription' => '10 Minuten', 'minutes' => 10, 'instruction' => 'Entspannt laufen',
                'rest' => 'Keine Pause', 'intensity' => 'Sprechtempo'], ['warmup', 'main', 'cooldown'])];
        return ['choices' => [['message' => ['content' => json_encode(['title' => 'Plan', 'items' => array_fill(0, $count, $item)])]]],
            'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 50]];
    }

    private function generate(array $context, ?float $deadline = null, ?string $checkpointKey = null, ?TrainingAiGeneration $generation = null): array
    {
        config(['airmius_ai.providers.ionos.api_key' => 'test-token', 'airmius_ai.providers.ionos.base_url' => 'https://ionos.test/v1']);
        return (new ReflectionMethod(AirmiusAiService::class, 'generateTrainingPlanBatches'))
            ->invoke(app(AirmiusAiService::class), 'ionos', $context, [], $deadline ?? microtime(true) + 540, $checkpointKey, null, $generation);
    }

    public function test_complete_four_week_plan_is_assembled_from_four_small_requests(): void
    {
        Http::preventStrayRequests();
        Http::fake(['ionos.test/*' => Http::response($this->response(3))]);
        $result = $this->generate(['weeks' => 4, 'sessions_per_week' => 3]);
        Http::assertSentCount(4);
        $this->assertCount(12, $result['data']['items']);
        $this->assertSame([1,1,1,2,2,2,3,3,3,4,4,4], array_column($result['data']['items'], 'week'));
        $this->assertSame(4, $result['data']['settings']['weeks']);
        $this->assertSame(200, $result['usage']['output_tokens']);
        Http::assertSent(fn ($request) => $request['max_tokens'] === 4000 && str_contains($request['messages'][0]['content'], 'Woche 4'));
    }

    public function test_partial_last_batch_stays_in_the_correct_week(): void
    {
        Http::fake(['ionos.test/*' => Http::sequence()->push($this->response(3))->push($this->response(2))]);
        $result = $this->generate(['weeks' => 1, 'sessions_per_week' => 5]);
        $this->assertCount(5, $result['data']['items']);
        $this->assertSame([1,1,1,1,1], array_column($result['data']['items'], 'week'));
    }

    public function test_missing_sessions_reject_the_whole_plan(): void
    {
        Http::fake(['ionos.test/*' => Http::sequence()->push($this->response(3))->push($this->response(1))->push($this->response(1))]);
        $this->expectException(RuntimeException::class);
        $this->generate(['weeks' => 2, 'sessions_per_week' => 3]);
    }

    public function test_expired_budget_sends_no_request(): void
    {
        Http::fake();
        try {
            $this->generate(['weeks' => 4], microtime(true) - 1);
            $this->fail('Expired budget accepted');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Zeitlimit', $error->getMessage());
            Http::assertNothingSent();
        }
    }

    public function test_invalid_section_is_corrected_without_repeating_completed_sections(): void
    {
        $bad = $this->response(3);
        $data = json_decode($bad['choices'][0]['message']['content'], true);
        $data['items'][0]['steps'][0]['exercise'] = 'Aufwärmen';
        $data['items'][1]['duration_minutes'] = 45;
        unset($data['items'][2]['adaptation']);
        $data['items'][1]['title'] = 'Geprüfte Technikeinheit';
        $bad['choices'][0]['message']['content'] = json_encode($data);
        Http::fake(['ionos.test/*' => Http::sequence()->push($this->response(3))->push($bad)->push($this->response(2))]);
        $result = $this->generate(['weeks' => 2, 'sessions_per_week' => 3]);
        Http::assertSentCount(3);
        $this->assertCount(6, $result['data']['items']);
        $this->assertSame('Geprüfte Technikeinheit', $result['data']['items'][4]['title']);
        $this->assertSame(30, $result['data']['items'][4]['duration_minutes']);
        $this->assertSame(150, $result['usage']['output_tokens']);
        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'KORREKTUR:'));
        Http::assertSent(fn ($request) => str_contains($request['messages'][0]['content'], 'Einheit 1: Schritt 1')
            && str_contains($request['messages'][0]['content'], 'Einheit 3: adaptation fehlt'));
    }

    public function test_targeted_repair_handles_full_section_response_and_preserves_valid_units(): void
    {
        $bad = $this->response(3);
        $data = json_decode($bad['choices'][0]['message']['content'], true);
        $data['items'][0]['title'] = 'Geprüfte Einheit bleibt erhalten';
        $data['items'][2]['steps'][2]['exercise'] = 'Dehnen';
        $bad['choices'][0]['message']['content'] = json_encode($data);
        Http::fake(['ionos.test/*' => Http::sequence()->push($bad)->push($this->response(3))]);

        $result = $this->generate(['weeks' => 1, 'sessions_per_week' => 3]);

        Http::assertSentCount(2);
        $this->assertCount(3, $result['data']['items']);
        $this->assertSame('Geprüfte Einheit bleibt erhalten', $result['data']['items'][0]['title']);
        $this->assertSame('Lockeres Laufen', $result['data']['items'][2]['steps'][2]['exercise']);
    }

    public function test_invalid_targeted_repair_cannot_bypass_instruction_checks(): void
    {
        $badResponse = function (int $count) {
            $response = $this->response($count);
            $data = json_decode($response['choices'][0]['message']['content'], true);
            unset($data['items'][0]['adaptation']);
            $response['choices'][0]['message']['content'] = json_encode($data);

            return $response;
        };
        Http::fake(['ionos.test/*' => Http::sequence()->push($badResponse(3))->push($badResponse(1))]);
        $this->expectExceptionMessage('Einheit 1: adaptation fehlt');
        $this->generate(['weeks' => 1, 'sessions_per_week' => 3]);
    }

    public function test_duration_is_calculated_from_steps_without_another_ai_request(): void
    {
        $response = $this->response(3);
        $data = json_decode($response['choices'][0]['message']['content'], true);
        $data['items'][0]['duration_minutes'] = 45;
        $data['items'][0]['steps'][1]['minutes'] = 22.5;
        $response['choices'][0]['message']['content'] = json_encode($data);
        Http::fake(['ionos.test/*' => Http::response($response)]);
        $result = $this->generate(['weeks' => 1, 'sessions_per_week' => 3]);
        $this->assertSame(43, $result['data']['items'][0]['duration_minutes']);
        $this->assertSame(22.5, $result['data']['items'][0]['steps'][1]['minutes']);
        Http::assertSentCount(1);
    }

    public function test_failed_plan_resumes_encrypted_sections_without_regenerating_them(): void
    {
        config(['cache.default' => 'array', 'airmius_ai.features.training_plan_generation.concurrency' => 1]);
        Http::fake(['ionos.test/*' => Http::sequence()->push($this->response(3))->push([], 503)->push($this->response(3))]);
        try {
            $this->generate(['weeks' => 2, 'sessions_per_week' => 3], null, 'test-user-one');
            $this->fail('Provider failure expected');
        } catch (RuntimeException) {
            $this->assertIsString(Cache::get('test-user-one'));
            $this->assertStringNotContainsString('Lockerer Lauf', Cache::get('test-user-one'));
            $this->assertNull(Cache::get('test-user-two'));
        }
        $result = $this->generate(['weeks' => 2, 'sessions_per_week' => 3], null, 'test-user-one');
        Http::assertSentCount(3);
        $this->assertCount(6, $result['data']['items']);
        $this->assertNull(Cache::get('test-user-one'));
        $this->assertSame(50, $result['usage']['output_tokens']);
    }

    public function test_sixty_five_endurance_units_use_one_adjustment_and_have_complete_instructions(): void
    {
        config(['airmius_ai.providers.ionos.api_key' => 'test-token', 'airmius_ai.providers.ionos.base_url' => 'https://ionos.test/v1']);
        Http::preventStrayRequests();
        Http::fake(['ionos.test/*' => Http::response([
            'choices' => [['message' => ['content' => '{"compatible":true,"duration_percent":90,"weekly_blocks":["steady","short","short","short","steady"]}']]],
        ])]);

        $context = ['sport_type' => 'laufen', 'phase' => 'base', 'level' => 'intermediate',
            'weeks' => 13, 'sessions_per_week' => 5, 'duration_minutes' => 40];
        $service = app(AirmiusAiService::class);
        $result = (new ReflectionMethod(AirmiusAiService::class, 'generateFromEnduranceBlocks'))
            ->invoke($service, 'ionos', $context);
        $plan = (new ReflectionMethod(AirmiusAiService::class, 'normalizeTrainingPlanResult'))
            ->invoke($service, $result['data'], $context);

        Http::assertSentCount(1);
        $this->assertCount(65, $plan['items']);
        $this->assertSame('Kurze Lauf-Geh-Einheit', $plan['items'][2]['title']);
        $this->assertSame(28, $plan['items'][2]['duration_minutes']);
        $this->assertSame(36, $plan['items'][0]['duration_minutes']);
        $this->assertStringContainsString('Lockeres Laufen', $plan['items'][0]['description']);
        $this->assertSame(array_fill_keys(range(1, 13), 5), array_count_values(array_column($plan['items'], 'week')));
    }

    public function test_running_build_plan_uses_one_selection_for_sixty_units_and_reduces_recovery_week_volume(): void
    {
        config(['airmius_ai.providers.ionos.api_key' => 'test-token', 'airmius_ai.providers.ionos.base_url' => 'https://ionos.test/v1']);
        Http::preventStrayRequests();
        Http::fake(['ionos.test/*' => Http::response([
            'choices' => [['message' => ['content' => '{"compatible":true,"duration_percent":100,"weekly_blocks":["technique","short","steady","short","steady"]}']]],
        ])]);
        $context = ['sport_type' => 'laufen', 'phase' => 'build', 'level' => 'intermediate',
            'weeks' => 12, 'sessions_per_week' => 5, 'duration_minutes' => 35];
        $service = app(AirmiusAiService::class);
        $result = (new ReflectionMethod(AirmiusAiService::class, 'generateFromEnduranceBlocks'))->invoke($service, 'ionos', $context);
        $plan = (new ReflectionMethod(AirmiusAiService::class, 'normalizeTrainingPlanResult'))->invoke($service, $result['data'], $context);

        Http::assertSentCount(1);
        $this->assertCount(60, $plan['items']);
        $this->assertStringContainsString('kürzere Schritte', $plan['items'][0]['description']);
        $this->assertSame([29, 32, 35, 22], array_map(fn ($i) => $plan['items'][$i]['duration_minutes'], [0, 5, 10, 15]));
    }

    public function test_sixty_five_units_in_section_mode_require_twenty_six_requests(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            preg_match('/ausschließlich (\d+) Einheiten/u', $request['messages'][0]['content'], $match);

            return Http::response($this->response((int) $match[1]));
        });

        $result = $this->generate(['sport_type' => 'laufen', 'phase' => 'base', 'level' => 'intermediate',
            'weeks' => 13, 'sessions_per_week' => 5, 'duration_minutes' => 40]);

        $this->assertCount(65, $result['data']['items']);
        Http::assertSentCount(26);
    }

    public function test_sixty_units_resume_after_a_provider_timeout(): void
    {
        config(['cache.default' => 'array', 'airmius_ai.features.training_plan_generation.concurrency' => 2]);
        $generation = TrainingAiGeneration::create(['user_id' => User::factory()->create()->id, 'context' => [], 'status' => 'running']);
        $failed = false;
        Http::fake(function ($request) use (&$failed) {
            $prompt = $request['messages'][0]['content'];
            preg_match('/ausschließlich (\d+) Einheiten ab Einheit (\d+) in Woche (\d+)/u', $prompt, $match);
            if ((int) $match[3] === 4 && ! $failed) {
                $failed = true;

                return Http::failedConnection('Provider timed out');
            }

            return Http::response($this->response((int) $match[1]));
        });

        try {
            $this->generate(['weeks' => 12, 'sessions_per_week' => 5], null, 'sixty-unit-plan', $generation->fresh());
            $this->fail('Provider timeout expected');
        } catch (RuntimeException | \Illuminate\Http\Client\ConnectionException) {
            $this->assertTrue($failed);
            $this->assertGreaterThan(0, count($generation->fresh()->context['checkpoint']['items']));
            $this->assertStringNotContainsString('Lockerer Lauf', $generation->fresh()->getRawOriginal('context'));
            Cache::flush();
        }

        $result = $this->generate(['weeks' => 12, 'sessions_per_week' => 5], null, 'sixty-unit-plan', $generation->fresh());
        $this->assertCount(60, $result['data']['items']);
        $this->assertSame(array_fill_keys(range(1, 12), 5), array_count_values(array_column($result['data']['items'], 'week')));
        $firstWeek = Http::recorded()->filter(fn ($pair) => str_contains($pair[0]['messages'][0]['content'], 'ab Einheit 1 in Woche 1.'));
        $this->assertCount(1, $firstWeek);
    }

    public function test_following_weeks_use_compact_output_and_distinct_week_assignments(): void
    {
        config(['airmius_ai.features.training_plan_generation.concurrency' => 2]);
        Http::fake(['ionos.test/*' => Http::response($this->response(3))]);
        $result = $this->generate(['weeks' => 4, 'sessions_per_week' => 3]);
        $prompts = Http::recorded()->map(fn ($pair) => $pair[0]['messages'][0]['content']);
        $this->assertStringNotContainsString('FOLGEABSCHNITT:', $prompts[0]);
        foreach ([1 => 2, 2 => 3, 3 => 4] as $index => $week) {
            $this->assertStringContainsString('FOLGEABSCHNITT:', $prompts[$index]);
            $this->assertStringContainsString("ab Einheit 1 in Woche {$week}.", $prompts[$index]);
            $schema = explode('JSON-Schema:', $prompts[$index])[1];
            $this->assertStringNotContainsString('"convincing_explanation"', $schema);
            $this->assertStringContainsString('"steps"', $schema);
        }
        $this->assertSame([1,1,1,2,2,2,3,3,3,4,4,4], array_column($result['data']['items'], 'week'));
    }
}
