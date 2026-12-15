<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\NutritionGoal;
use App\Models\NutritionMeal;
use App\Models\SubscriptionPlan;
use App\Models\TrainingLog;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Ai\AirmiusAiService;
use App\Services\NutritionFoodLookupService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class NutritionDiaryContinuityTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private const DAY = '2026-03-30';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // Monday in Paris, still Sunday in UTC, following the DST change.
        $this->travelTo(CarbonImmutable::parse('2026-03-29 22:30:00', 'UTC'));
        $this->user = User::factory()->create(['timezone' => 'Europe/Paris', 'language' => 'fr']);
        $this->actingAs($this->user);
    }

    private function meal(array $overrides = []): NutritionMeal
    {
        return NutritionMeal::create($overrides + [
            'user_id' => $this->user->id, 'eaten_on' => self::DAY,
            'meal_type' => 'lunch', 'title' => 'Café 🥗', 'calories' => 100,
            'protein_g' => 1.1, 'carbs_g' => 2.3, 'fat_g' => 4.5, 'water_ml' => 50,
            'items' => [[
                'name' => 'Orange', 'amount' => '100 g',
                'micronutrients' => [['key' => 'c', 'label' => 'Vitamine C', 'amount' => 33, 'unit' => 'mg']],
            ]],
        ]);
    }

    private function log(string $instant, string $status = 'completed'): TrainingLog
    {
        return TrainingLog::create([
            'user_id' => $this->user->id, 'created_by' => $this->user->id,
            'title' => $status.' '.$instant, 'status' => $status,
            'performed_at' => $instant, 'duration_minutes' => 60, 'sport_type' => 'running',
        ]);
    }

    private function web(string $page, array $params = []): array
    {
        return $this->withHeader('X-App-Locale', 'fr')->get(route('auth.'.$page, $params))
            ->assertOk()->viewData('page')['props'];
    }

    public function test_week_ends_with_the_selected_day_and_counts_all_entries_without_loading_other_days_details(): void
    {
        $end = CarbonImmutable::parse(self::DAY);
        for ($offset = 0; $offset < 7; $offset++) {
            for ($n = 0; $n < 13; $n++) {
                $this->meal(['eaten_on' => $end->subDays($offset)->toDateString()]);
            }
        }
        $this->meal(['eaten_on' => '2026-03-31']);
        $this->meal(['eaten_on' => '2026-03-23']);
        $this->meal(['user_id' => User::factory()->create()->id]);
        $this->meal()->delete();
        $props = $this->web('nutrition.index');
        $this->assertSame(self::DAY, $props['selectedDate']);
        $this->assertCount(13, $props['meals']);
        $this->assertSame(1300, $props['todaySummary']['calories']);
        $this->assertSame(array_fill(0, 7, 1300), array_column($props['weeklySummaries'], 'calories'));
        $this->assertSame('lu', mb_substr($props['weeklySummaries'][6]['label'], 0, 2));
        $dashboard = $this->web('dashboard')['dashboard'];
        $this->assertSame(9100, $dashboard['nutrition']['week_calories']);
        $this->assertSame(1300, $dashboard['nutrition']['today_calories']);
        $this->assertSame(650, $dashboard['nutrition']['today_water_ml']);
        $this->assertSame(13, $dashboard['nutrition']['meals_today']);
        $this->assertSame(self::DAY, $dashboard['nutrition']['chart'][6]['date']);

        Sanctum::actingAs($this->user);
        $api = $this->getJson('/api/v1/nutrition')->assertOk()->json('data');
        $this->assertSame($props['weeklySummaries'], $api['weekly_summaries']);
        $this->assertSame($api['summary']['water_ml'], $api['weekly_summaries'][6]['water_ml']);
        $this->getJson('/api/v1/dashboard/daily-flow')->assertOk()
            ->assertJsonPath('data.steps.2.progress', $dashboard['daily_flow']['steps'][2]['progress'])
            ->assertJsonPath('data.steps.3.progress', 26);
    }

    public function test_dashboard_and_daily_flow_use_all_seven_local_days_even_with_more_than_eighty_entries(): void
    {
        $this->meal(['eaten_on' => '2026-03-24', 'calories' => 333]);
        for ($n = 0; $n < 81; $n++) {
            $this->meal(['calories' => 10, 'water_ml' => 5]);
        }
        $this->meal(['eaten_on' => '2026-03-31', 'calories' => 1111]);
        $dashboard = $this->web('dashboard')['dashboard'];
        $this->assertSame(1143, $dashboard['nutrition']['week_calories']);
        $this->assertSame(810, $dashboard['nutrition']['today_calories']);
        $this->assertSame(405, $dashboard['nutrition']['today_water_ml']);
        $this->assertSame(81, $dashboard['nutrition']['meals_today']);
        $this->assertSame(333, $dashboard['nutrition']['chart'][0]['calories']);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/dashboard/daily-flow')->assertOk()
            ->assertJsonPath('data.steps.2.progress', 37)
            ->assertJsonPath('data.steps.3.progress', 16);
    }

    public function test_local_training_changes_the_same_day_in_the_diary_and_dashboard_and_never_uses_drafts(): void
    {
        $before = $this->log('2026-03-29 21:59:59');
        $after = $this->log('2026-03-29 22:00:00');
        $this->log('2026-03-29 22:10:00', 'draft');
        $props = $this->web('nutrition.index');
        $this->assertSame([$after->id], array_column($props['waterRecommendation']['details'], 'id'));
        $this->assertSame([$after->id, $before->id], array_column($props['recentTraining'], 'id'));
        $this->assertSame(3150, $props['waterRecommendation']['target_ml']);
        $this->assertSame(3150, $this->web('dashboard')['dashboard']['daily_flow']['goals']['water_ml']);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/dashboard/daily-flow')->assertOk()->assertJsonPath('data.goals.water_ml', 3150);
        $this->getJson('/api/v1/nutrition?date=2026-03-29')->assertOk()
            ->assertJsonCount(1, 'data.water_recommendation.details')
            ->assertJsonPath('data.water_recommendation.details.0.id', $before->id);
    }

    public function test_repeated_hour_and_day_end_are_resolved_by_local_midnight_not_a_fixed_duration(): void
    {
        $this->log('2026-10-24 21:59:59');
        $start = $this->log('2026-10-24 22:00:00');
        $first = $this->log('2026-10-25 00:30:00');
        $second = $this->log('2026-10-25 01:30:00');
        $last = $this->log('2026-10-25 22:59:59');
        $this->log('2026-10-25 23:00:00');
        $details = $this->web('nutrition.index', ['date' => '2026-10-25'])['waterRecommendation']['details'];
        $this->assertEqualsCanonicalizing([$start->id, $first->id, $second->id, $last->id], array_column($details, 'id'));
    }

    public function test_spring_clock_change_does_not_skip_the_due_local_reminder(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-29 08:04:00', 'UTC'));
        NutritionGoal::create([
            'user_id' => $this->user->id, 'water_target_mode' => 'auto', 'water_reminders_per_day' => 2,
            'water_reminder_start_hour' => 10, 'water_reminder_end_hour' => 18,
        ]);
        $this->log('2026-03-28 23:55:00');
        $this->meal(['eaten_on' => '2026-03-29', 'water_ml' => 2500])
            ->forceFill(['created_at' => now()->subHours(4)])->save();
        $this->artisan('airmius:send-water-reminders')->assertSuccessful();
        $this->artisan('airmius:send-water-reminders')->assertSuccessful();
        $this->assertSame(1, Notification::where('type', 'nutrition.water.reminder')->count());
    }

    public function test_explicit_clears_are_distinct_from_omitted_fields_and_items_keep_unexposed_data(): void
    {
        $meal = $this->meal(['training_context' => 'before', 'notes' => 'keep']);
        $this->patch(route('auth.nutrition.meals.update', $meal), [
            'training_context' => null, 'protein_g' => null,
        ])->assertSessionHasNoErrors();
        $this->assertNull($meal->refresh()->training_context);
        $this->assertEquals(0, $meal->protein_g);
        $this->assertEquals(2.3, $meal->carbs_g);
        Sanctum::actingAs($this->user);
        $this->patchJson('/api/v1/nutrition/meals/'.$meal->id, [
            'carbs_g' => null, 'fat_g' => null, 'items' => [[
                'name' => 'Orange', 'amount' => '150 g', 'micronutrients' => [],
            ]],
        ])->assertOk()->assertJsonPath('data.notes', 'keep')->assertJsonMissingPath('data.items.0.micronutrients');
        $this->assertEquals(0, $meal->refresh()->carbs_g);
        $this->assertEquals(0, $meal->fat_g);
        $this->assertEquals(49.5, $meal->items[0]['micronutrients'][0]['amount']);
        $this->patchJson('/api/v1/nutrition/meals/'.$meal->id, ['items' => [[
            'name' => 'Banane', 'amount' => '150 g',
        ]]])->assertOk();
        $this->assertSame([], $meal->refresh()->items[0]['micronutrients']);
    }

    public function test_provider_errors_never_return_or_log_provider_details(): void
    {
        $this->mock(AirmiusAiService::class)->shouldReceive('analyzeNutritionImage')->twice()
            ->andThrow(new \RuntimeException('private-provider-marker'));
        $warnings = [];
        Log::listen(function ($event) use (&$warnings) {
            if ($event->level === 'warning') {
                $warnings[] = [$event->message, $event->context];
            }
        });
        foreach ([route('auth.nutrition.ai.meal-image'), '/api/v1/nutrition/ai/meal-image'] as $i => $url) {
            if ($i) {
                Sanctum::actingAs($this->user);
            }
            $this->post($url, ['image' => UploadedFile::fake()->image('meal.png'), 'ai_consent' => 1],
                ['Accept' => 'application/json'])->assertUnprocessable()
                ->assertDontSee('private-provider-marker')->assertJsonPath('code', 'nutrition_ai_unavailable');
        }
        $this->assertNotEmpty($warnings);
        $this->assertStringNotContainsString('private-provider-marker', json_encode($warnings));
    }

    public function test_a_drink_contributes_to_totals_but_does_not_count_as_a_meal(): void
    {
        $this->meal(['meal_type' => 'drink', 'water_ml' => 300, 'calories' => 51]);
        $dashboard = $this->web('dashboard')['dashboard'];
        $this->assertSame(0, $dashboard['nutrition']['meals_today']);
        $this->assertSame(51, $dashboard['nutrition']['today_calories']);
        $this->assertSame(300, $dashboard['nutrition']['today_water_ml']);
        $this->assertSame('meal', $dashboard['daily_flow']['primary_action']['key']);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/dashboard/daily-flow')->assertOk()
            ->assertJsonPath('data.primary_action.key', 'meal');
    }

    public function test_dashboard_goal_is_independent_of_opening_the_diary_and_ignores_sessions_not_performed(): void
    {
        $this->log('2026-03-29 22:10:00');
        $this->log('2026-03-29 22:11:00', 'planned');
        $this->log('2026-03-29 22:12:00', 'missed');
        $before = $this->web('dashboard')['dashboard']['daily_flow']['goals'];
        $this->assertDatabaseMissing('nutrition_goals', ['user_id' => $this->user->id]);
        $diary = $this->web('nutrition.index');
        $this->assertSame(3150, $diary['waterRecommendation']['target_ml']);
        $this->assertSame(3150, $before['water_ml']);
        $this->assertSame('auto', $before['water_mode']);
        $this->assertSame($before, $this->web('dashboard')['dashboard']['daily_flow']['goals']);
        $this->assertCount(1, $diary['recentTraining']);
        $this->assertSame('Calculé selon le poids et l’entraînement', $diary['waterRecommendation']['source_label']);

        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/nutrition?date=2026-03-02')->assertOk()
            ->assertJsonPath('data.today', self::DAY)
            ->assertJsonPath('data.selected_date', '2026-03-02');
    }

    public function test_the_dashboard_uses_all_rows_even_when_the_utc_date_matches_the_profile(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-30 12:00:00', 'UTC'));
        $this->meal(['eaten_on' => '2026-03-24', 'calories' => 333]);
        for ($i = 0; $i < 80; $i++) {
            $this->meal(['calories' => 10]);
        }
        $this->assertSame(1133, $this->web('dashboard')['dashboard']['nutrition']['week_calories']);
    }

    private function measured(string $surface, int $rows, callable $fetch): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = hrtime(true);
        try {
            $data = $fetch();
            $ms = (hrtime(true) - $start) / 1e6;
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount($rows, $data);
        $this->assertStringNotContainsString('Vitamine C', json_encode($data));
        if (getenv('QA_DIARY_METRICS')) {
            fwrite(STDERR, sprintf("%s rows=%d queries=%d bytes=%d elapsed_ms=%.2f\n",
                $surface, $rows, count($queries), strlen(json_encode($data)), $ms));
        }

        return count($queries);
    }

    public function test_query_count_is_independent_of_meal_count_and_search_result_count(): void
    {
        $this->web('nutrition.index');
        $this->meal();
        $web = fn () => $this->web('nutrition.index')['meals'];
        $api = fn () => $this->getJson('/api/v1/nutrition')->assertOk()->json('data.meals');
        $search = fn () => $this->getJson('/api/v1/nutrition/foods/search?q=orange')->assertOk()->json('data');
        $product = ['title' => 'Orange', 'micronutrients' => [['label' => 'Vitamine C']]];
        $this->mock(NutritionFoodLookupService::class)->shouldReceive('search')->twice()
            ->andReturn([$product], array_fill(0, 12, $product));
        $smallWeb = $this->measured('web', 1, $web);
        $smallApi = $this->measured('app', 1, $api);
        $smallLookup = $this->measured('lookup', 1, $search);
        for ($i = 1; $i < 60; $i++) {
            $this->meal();
        }
        $bigWeb = $this->measured('web', 60, $web);
        $bigApi = $this->measured('app', 60, $api);
        $bigLookup = $this->measured('lookup', 12, $search);
        $this->assertLessThanOrEqual($smallWeb, $bigWeb);
        $this->assertLessThanOrEqual($smallApi, $bigApi);
        $this->assertLessThanOrEqual($smallLookup, $bigLookup);
    }

    public function test_access_is_rechecked_after_plan_change_for_the_same_signed_in_account(): void
    {
        $this->meal();
        $plan = SubscriptionPlan::create([
            'slug' => 'diary-test', 'name' => 'Pro', 'monthly_price_cents' => 1000, 'target_actor' => 'athlete',
        ]);
        $subscription = UserSubscription::create([
            'user_id' => $this->user->id, 'subscription_plan_id' => $plan->id, 'status' => 'active',
            'current_period_ends_at' => now()->addMonth(),
        ]);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/nutrition')->assertOk()->assertJsonPath('data.meals.0.items.0.micronutrients.0.amount', 33);
        $subscription->update(['status' => 'cancelled', 'current_period_ends_at' => now()->subDay()]);
        $this->getJson('/api/v1/nutrition')->assertOk()->assertJsonMissingPath('data.meals.0.items.0.micronutrients');
        $this->assertEquals(33, NutritionMeal::first()->items[0]['micronutrients'][0]['amount']);
    }
}
