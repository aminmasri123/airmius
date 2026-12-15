<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\NutritionMeal;
use App\Models\Team;
use App\Models\TrainingLog;
use App\Models\User;
use App\Services\NutritionFoodLookupService;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NutritionFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_diary_and_mobile_edits_share_the_local_calendar_day(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 3, 29)->setTime(22, 30));
        $user = User::factory()->create(['timezone' => 'Europe/Paris']);
        $day = '2026-03-29';
        $this->actingAs($user)->get(route('auth.nutrition.index', ['date' => $day]))
            ->assertInertia(fn (Assert $page) => $page->where('todayDate', '2026-03-30')->where('selectedDate', $day));
        $this->get(route('auth.nutrition.index', ['date' => '2026-02-30']))->assertSessionHasErrors('date');
        $this->post(route('auth.nutrition.meals.store'), [
            'eaten_on' => $day, 'meal_type' => 'lunch', 'title' => 'Reis',
            'calories' => 240, 'protein_g' => 6.5,
        ])->assertSessionHasNoErrors();
        $this->post(route('auth.nutrition.water.store'), [
            'eaten_on' => $day, 'amount_ml' => 350,
        ])->assertSessionHasNoErrors();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/nutrition')->assertJsonPath('data.selected_date', '2026-03-30')
            ->assertJsonCount(0, 'data.meals');
        $this->getJson("/api/v1/nutrition?date={$day}")->assertJsonPath('data.summary.protein_g', 6.5)
            ->assertJsonPath('data.summary.water_ml', 350);
        $id = NutritionMeal::where('user_id', $user->id)->where('title', 'Reis')->sole()->id;
        $this->patchJson("/api/v1/nutrition/meals/{$id}", ['calories' => 300])->assertOk();
        $this->get(route('auth.nutrition.index', ['date' => $day]))
            ->assertInertia(fn (Assert $page) => $page->where('todaySummary.calories', 300)
                ->where('todaySummary.protein_g', 6.5));
        $this->deleteJson("/api/v1/nutrition/meals/{$id}")->assertOk();
        $this->getJson("/api/v1/nutrition?date={$day}")->assertJsonPath('data.summary.calories', 0)
            ->assertJsonPath('data.summary.water_ml', 350);
    }

    public function test_training_suggestions_follow_the_request_locale(): void
    {
        $user = User::factory()->create(['language' => 'fr']);
        TrainingLog::query()->create([
            'user_id' => $user->id,
            'created_by' => $user->id,
            'title' => 'Force du matin',
            'sport_type' => 'gym',
            'status' => 'completed',
            'performed_at' => now(),
            'duration_minutes' => 45,
        ]);

        $this->actingAs($user)
            ->withHeader('X-App-Locale', 'fr')
            ->get(route('auth.nutrition.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('trainingSuggestions.0.title', __('nutrition.suggestions.strength.title', locale: 'fr'))
                ->where('trainingSuggestions.0.body', __('nutrition.suggestions.strength.body', ['training' => 'Force du matin'], 'fr'))
            );
    }

    public function test_user_can_open_nutrition_dashboard_and_manage_day(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('auth.nutrition.index', ['date' => '2026-05-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Nutrition/Index')
                ->where('selectedDate', '2026-05-19')
                ->where('goal.goal_type', 'maintain')
                ->where('todaySummary.calories', 0)
                ->has('catalog.meal_types')
                ->has('recipes')
            );

        $this->actingAs($user)
            ->patch(route('auth.nutrition.goal.update'), [
                'goal_type' => 'build_muscle',
                'daily_calories_target' => 2800,
                'protein_target_g' => 170,
                'carbs_target_g' => 330,
                'fat_target_g' => 90,
                'water_target_ml' => 3000,
                'diet_style' => 'high_protein',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('nutrition_goals', [
            'user_id' => $user->id,
            'goal_type' => 'build_muscle',
            'daily_calories_target' => 2800,
        ]);

        $this->actingAs($user)
            ->post(route('auth.nutrition.meals.store'), [
                'eaten_on' => '2026-05-19',
                'meal_type' => 'lunch',
                'title' => 'Reis mit Haehnchen',
                'calories' => 720,
                'protein_g' => 48,
                'carbs_g' => 86,
                'fat_g' => 18,
                'water_ml' => 500,
                'source' => 'manual',
                'items' => [
                    ['name' => 'Reis', 'amount' => '120 g'],
                    ['name' => 'Haehnchen', 'amount' => '180 g'],
                ],
            ])
            ->assertRedirect();

        $meal = NutritionMeal::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('auth.nutrition.index', ['date' => '2026-05-19']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('todaySummary.calories', 720)
                ->where('todaySummary.protein_g', 48)
                ->where('meals.0.title', 'Reis mit Haehnchen')
            );

        $this->actingAs($user)
            ->delete(route('auth.nutrition.meals.destroy', $meal))
            ->assertRedirect();

        $this->assertSoftDeleted('nutrition_meals', ['id' => $meal->id]);
    }

    public function test_mobile_nutrition_api_contract_can_log_and_summarize_meals(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/nutrition/goal', [
            'goal_type' => 'performance',
            'daily_calories_target' => 2600,
            'protein_target_g' => 140,
            'carbs_target_g' => 340,
            'fat_target_g' => 70,
            'water_target_ml' => 2800,
            'diet_style' => 'balanced',
        ])
            ->assertOk()
            ->assertJsonPath('data.goal_type', 'performance');

        $this->postJson('/api/v1/nutrition/meals', [
            'eaten_on' => '2026-05-19',
            'meal_type' => 'breakfast',
            'title' => 'Runner Oats',
            'calories' => 520,
            'protein_g' => 25,
            'carbs_g' => 72,
            'fat_g' => 12,
            'source' => 'recipe',
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Runner Oats');

        $water = $this->postJson('/api/v1/nutrition/water', [
            'eaten_on' => '2026-05-19',
            'amount_ml' => 250,
        ])
            ->assertCreated()
            ->assertJsonPath('data.water_ml', 250)
            ->assertJsonPath('data.water_total_ml', 250);

        $this->deleteJson('/api/v1/nutrition/meals/'.$water->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->getJson('/api/v1/nutrition?date=2026-05-19')
            ->assertOk()
            ->assertJsonPath('data.goal.goal_type', 'performance')
            ->assertJsonPath('data.summary.calories', 520)
            ->assertJsonPath('data.summary.water_ml', 0)
            ->assertJsonPath('data.meals.0.title', 'Runner Oats')
            ->assertJsonPath('data.catalog.meal_types.0.key', 'breakfast');
    }

    public function test_mobile_nutrition_rejects_invalid_date_and_water_without_creating_entries(): void
    {
        Sanctum::actingAs(User::factory()->create());
        foreach (['not-a-date', '2026-02-30', 'tomorrow'] as $date) {
            $this->getJson('/api/v1/nutrition?date='.$date)
                ->assertUnprocessable()->assertJsonValidationErrors('date');
        }
        foreach (['', -1, 0, 5001, 'invalid'] as $amount) {
            $this->postJson('/api/v1/nutrition/water', [
                'eaten_on' => '2026-09-07',
                'amount_ml' => $amount,
            ])->assertUnprocessable()->assertJsonValidationErrors('amount_ml');
        }
        $this->assertDatabaseCount('nutrition_meals', 0);
    }

    public function test_mobile_nutrition_keeps_entries_private_and_day_totals_separate(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $water = $this->postJson('/api/v1/nutrition/water', [
            'eaten_on' => '2026-09-07', 'amount_ml' => 250,
        ])->assertCreated();
        $id = $water->json('data.id');
        $this->getJson('/api/v1/nutrition?date=2026-09-08')
            ->assertOk()->assertJsonPath('data.summary.water_ml', 0)->assertJsonCount(0, 'data.meals');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/nutrition?date=2026-09-07')
            ->assertOk()->assertJsonPath('data.summary.water_ml', 0)->assertJsonCount(0, 'data.meals');
        $this->patchJson("/api/v1/nutrition/meals/{$id}", ['title' => 'Unauthorized'])
            ->assertForbidden();
        $this->deleteJson("/api/v1/nutrition/meals/{$id}")->assertForbidden();
        $this->assertDatabaseHas('nutrition_meals', ['id' => $id, 'user_id' => $owner->id, 'water_ml' => 250]);
    }

    public function test_teammate_cannot_read_or_change_a_private_meal_by_submitting_the_owners_id(): void
    {
        [$owner, $other, $admin] = User::factory()->count(3)->create();
        $club = Club::create(['name' => 'QA Verein', 'owner_id' => $admin->id]);
        $team = Team::create(['name' => 'QA Team', 'sport_type' => 'fussball', 'club_id' => $club->id]);
        foreach ([$owner, $other] as $user) {
            $club->users()->attach($user, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($user, ['role' => TeamRoles::PLAYER]);
        }
        $date = '2026-03-29';
        $id = $this->actingAs($owner)->postJson('/api/v1/nutrition/meals', [
            'eaten_on' => $date, 'meal_type' => 'breakfast', 'title' => 'Privat',
            'notes' => 'QA Notiz', 'calories' => 360, 'water_ml' => 250,
        ])->assertCreated()->json('data.id');
        $query = "?date={$date}&user_id={$owner->id}";
        $this->actingAs($other)->get('/nutrition'.$query)
            ->assertInertia(fn (Assert $page) => $page->has('meals', 0)
                ->where('todaySummary.calories', 0)->where('todaySummary.water_ml', 0));
        $this->getJson('/api/v1/nutrition'.$query)->assertOk()
            ->assertJsonCount(0, 'data.meals')->assertJsonPath('data.summary.calories', 0)
            ->assertJsonPath('data.summary.water_ml', 0);
        foreach (['/nutrition/meals/', '/api/v1/nutrition/meals/'] as $path) {
            $this->patchJson($path.$id, ['calories' => 5])->assertForbidden();
            $this->deleteJson($path.$id)->assertForbidden();
        }
        $this->actingAs($owner)->getJson('/api/v1/nutrition'.$query)
            ->assertOk()->assertJsonPath('data.meals.0.notes', 'QA Notiz')
            ->assertJsonPath('data.summary.calories', 360)->assertJsonPath('data.summary.water_ml', 250);
    }

    public function test_web_food_search_retries_and_distinguishes_outage_from_no_matches(): void
    {
        Http::fake([
            'https://world.openfoodfacts.org/cgi/search.pl*' => Http::sequence()
                ->pushStatus(503)
                ->push(['products' => [['product_name' => 'Protein Skyr']]])
                ->push(['products' => []])
                ->pushStatus(503)
                ->pushStatus(503),
        ]);
        $this->actingAs(User::factory()->create());
        $url = route('auth.nutrition.foods.search', ['q' => 'skyr']);

        $this->getJson($url)->assertOk()->assertJsonPath('data.0.title', 'Protein Skyr');
        $this->getJson($url)->assertOk()->assertExactJson(['data' => []]);
        $this->getJson($url)->assertStatus(503)->assertJsonStructure(['message'])->assertJsonMissingPath('data');
        Http::assertSentCount(5);
    }

    public function test_lookup_scales_values_to_the_measured_serving_and_never_uses_package_weight_as_serving(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['products' => [
            [
                'product_name' => 'Hafer', 'quantity' => '500 g',
                'nutriments' => ['energy-kcal_100g' => 360, 'proteins_100g' => 12],
            ],
            [
                'product_name' => 'Riegel', 'serving_size' => '1 Stück (50 g)',
                'nutriments' => ['energy-kcal_serving' => 180, 'proteins_100g' => 12, 'calcium_100g' => 0.1],
            ],
            [
                'product_name' => 'Saft', 'serving_size' => '0,25 l',
                'nutriments' => ['energy-kcal_100g' => 40, 'sugars_100g' => 7.6],
            ],
        ]])]);

        [$oats, $bar, $juice] = app(NutritionFoodLookupService::class)->search('QA');
        $this->assertSame('100 g', $oats['quantity_label']);
        $this->assertSame(360, $oats['calories']);
        $this->assertSame('50 g', $bar['quantity_label']);
        $this->assertSame(180, $bar['calories']);
        $this->assertEquals(6, $bar['protein_g']);
        $this->assertEquals(50, $bar['micronutrients'][0]['amount']);
        $this->assertSame('250 ml', $juice['quantity_label']);
        $this->assertSame(100, $juice['calories']);
        $this->assertEquals(19, $juice['sugar_g']);
    }

    public function test_web_and_mobile_barcode_reject_mismatch_and_distinguish_absence_from_outage(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*/123456.json*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Hafer', 'code' => '123456']]),
            '*/123457.json*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Falsch', 'code' => '123456']]),
            '*/123458.json*' => Http::response(['status' => 0], 404),
            '*/123459.json*' => Http::response([], 503),
            '*/123450.json*' => Http::failedConnection(),
        ]);
        $this->actingAs(User::factory()->create());
        foreach (['/nutrition/foods/barcode', '/api/v1/nutrition/foods/barcode'] as $path) {
            $this->getJson($path.'?barcode=1-----')->assertUnprocessable();
            $this->getJson($path.'?barcode=123-456')->assertOk()->assertJsonPath('data.title', 'Hafer');
            $this->getJson($path.'?barcode=123457')->assertNotFound()->assertJsonMissing(['title' => 'Falsch']);
            $this->getJson($path.'?barcode=123458')->assertNotFound();
            $this->getJson($path.'?barcode=123459')->assertStatus(503);
            $this->getJson($path.'?barcode=123450')->assertStatus(503);
        }
    }

    public function test_nutrition_food_lookup_uses_open_food_facts_without_api_key(): void
    {
        Http::fake([
            'https://world.openfoodfacts.org/cgi/search.pl*' => Http::response([
                'products' => [
                    [
                        'code' => '1234567890123',
                        'product_name' => 'Protein Skyr',
                        'brands' => 'Airmius Test',
                        'serving_size' => '150 g',
                        'nutriscore_grade' => 'b',
                        'nutriments' => [
                            'energy-kcal_serving' => 140,
                            'proteins_serving' => 18,
                            'carbohydrates_serving' => 9,
                            'fat_serving' => 2,
                            'fiber_serving' => 1,
                            'sugars_serving' => 7,
                        ],
                    ],
                ],
            ]),
            'https://world.openfoodfacts.org/api/v2/product/1234567890123.json*' => Http::response([
                'status' => 1,
                'product' => [
                    'code' => '1234567890123',
                    'product_name' => 'Protein Skyr',
                    'brands' => 'Airmius Test',
                    'serving_size' => '150 g',
                    'nutriments' => [
                        'energy-kcal_serving' => 140,
                        'proteins_serving' => 18,
                        'carbohydrates_serving' => 9,
                        'fat_serving' => 2,
                    ],
                ],
            ]),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(route('auth.nutrition.foods.search', ['q' => 'skyr']))
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Protein Skyr')
            ->assertJsonPath('data.0.calories', 140)
            ->assertJsonPath('data.0.protein_g', 18);

        $this->actingAs($user)
            ->getJson(route('auth.nutrition.foods.barcode', ['barcode' => '1234567890123']))
            ->assertOk()
            ->assertJsonPath('data.title', 'Protein Skyr')
            ->assertJsonPath('data.quantity_label', '150 g');
    }
}
