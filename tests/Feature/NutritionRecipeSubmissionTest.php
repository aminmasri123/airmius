<?php

namespace Tests\Feature;

use App\Models\NutritionMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NutritionRecipeSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_water_replays_count_once_across_clients_and_a_new_glass_counts_again(): void
    {
        $user = User::factory()->create();
        $payload = ['submission_id' => str_repeat('c', 32), 'eaten_on' => '2026-03-29', 'amount_ml' => 250];
        $url = route('auth.nutrition.water.store');
        $this->actingAs($user)->post($url, $payload)->assertSessionHasNoErrors();
        $first = NutritionMeal::sole();
        Sanctum::actingAs($user);
        $api = '/api/v1/nutrition/water';
        $this->postJson($api, ['title' => 'Wasser'] + $payload)->assertCreated()
            ->assertJsonPath('data.id', $first->id)->assertJsonPath('data.water_total_ml', 250)
            ->assertJsonMissingPath('data.submission_id')->assertJsonMissingPath('data.submission_hash');
        foreach ([
            ['amount_ml' => 500], ['eaten_on' => '2026-03-30'], ['title' => 'Tee'], ['submission_id' => 'bad'],
        ] as $change) {
            $this->postJson($api, $change + $payload)->assertJsonValidationErrors('submission_id');
        }
        $this->postJson('/api/v1/nutrition/meals', [
            'eaten_on' => '2026-03-29', 'submission_id' => $payload['submission_id'], 'meal_type' => 'drink',
            'title' => 'Wasser', 'calories' => 0, 'water_ml' => 250, 'source' => 'manual',
            'items' => [['name' => 'Wasser', 'amount' => '250 ml']],
        ])->assertJsonValidationErrors('submission_id');
        $this->postJson($api, ['submission_id' => str_repeat('d', 32)] + $payload)
            ->assertCreated()->assertJsonPath('data.water_total_ml', 500);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->get(route('auth.nutrition.index', ['date' => $payload['eaten_on']]))
            ->assertInertia(fn (Assert $page) => $page->where('todaySummary.water_ml', 500));
        $this->deleteJson('/api/v1/nutrition/meals/'.$first->id)->assertOk();
        $this->postJson($api, $payload)->assertJsonValidationErrors('submission_id');
        $this->assertSame(1, NutritionMeal::count());
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($api, $payload)->assertCreated()->assertJsonPath('data.water_total_ml', 250);
        $this->assertSame(2, NutritionMeal::count());
    }

    public function test_retry_across_new_year_keeps_one_serving_on_the_original_day(): void
    {
        $user = User::factory()->create(['timezone' => 'Europe/Paris']);
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(22, 59));
        $recipe = config('nutrition.recipes.0');
        $payload = [
            'submission_id' => str_repeat('a', 32),
            'eaten_on' => '2026-12-31',
            'meal_type' => 'lunch',
            'source' => 'recipe',
            'title' => $recipe['title'],
            'calories' => $recipe['calories'],
            'protein_g' => 42.5,
            'items' => array_map(fn ($name) => ['name' => $name], $recipe['ingredients']),
        ];
        $url = route('auth.nutrition.meals.store');
        $this->actingAs($user)->post($url, $payload)->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        $this->from(route('auth.nutrition.index'))->post($url, $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('auth.nutrition.index', ['date' => '2026-12-31']));
        $this->get(route('auth.nutrition.index'))
            ->assertInertia(fn (Assert $page) => $page->where('selectedDate', '2027-01-01')
                ->where('todaySummary.calories', 0));
        Sanctum::actingAs($user);
        $api = '/api/v1/nutrition/meals';
        $id = $this->postJson($api, $payload)->assertCreated()->json('data.id');
        $this->getJson('/api/v1/nutrition?date=2026-12-31')->assertJsonCount(1, 'data.meals')
            ->assertJsonPath('data.summary.calories', $recipe['calories'])
            ->assertJsonPath('data.summary.protein_g', 42.5)
            ->assertJsonPath('data.summary.water_ml', 0)
            ->assertJsonPath('data.meals.0.source', 'recipe')
            ->assertJsonPath('data.meals.0.items.0.name', $recipe['ingredients'][0])
            ->assertJsonMissingPath('data.meals.0.submission_hash');
        $this->postJson($api, ['eaten_on' => '2027-01-01'] + $payload)->assertUnprocessable();
        $this->postJson($api, ['eaten_on' => '2026-02-29'] + $payload)->assertJsonValidationErrors('eaten_on');
        $this->postJson($api, ['submission_id' => 'bad'] + $payload)->assertJsonValidationErrors('submission_id');
        $this->patchJson("$api/$id", ['calories' => 321])->assertOk();
        $this->postJson($api, $payload)->assertJsonPath('data.calories', 321);
        $this->postJson($api, ['submission_id' => str_repeat('b', 32)] + $payload)->assertCreated();
        $this->get(route('auth.nutrition.index', ['date' => $payload['eaten_on']]))
            ->assertInertia(fn (Assert $page) => $page->where('todaySummary.calories', 321 + $recipe['calories']));
        $this->deleteJson("$api/$id")->assertOk();
        $this->postJson($api, $payload)->assertUnprocessable();
        $this->assertSame(1, NutritionMeal::count());
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($api, $payload)->assertCreated();
        $this->assertSame(2, NutritionMeal::count());
    }
}
