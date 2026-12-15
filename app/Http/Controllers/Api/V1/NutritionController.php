<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ManagesNutritionPayloads;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NutritionGoalResource;
use App\Http\Resources\Api\V1\NutritionMealResource;
use App\Models\NutritionGoal;
use App\Models\NutritionMeal;
use App\Services\Ai\AirmiusAiService;
use App\Services\NutritionDiary;
use App\Services\NutritionFoodLookupService;
use App\Services\NutritionPremiumFeatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class NutritionController extends Controller
{
    use ManagesNutritionPayloads;

    public function index(Request $request, AirmiusAiService $ai, NutritionPremiumFeatureService $premium)
    {
        $user = $request->user();
        $diary = $this->nutritionDayData($request, $premium);
        $goal = $diary['goal'];

        return response()->json([
            'data' => [
                'today' => $diary['today'],
                'selected_date' => $diary['date'],
                'goal' => (new NutritionGoalResource($goal))->resolve(),
                'meals' => $diary['meals'],
                'summary' => $diary['summary'],
                'weekly_summaries' => $diary['week'],
                'water_recommendation' => $diary['water'],
                'catalog' => $this->nutritionCatalog(),
                'recipes' => $this->nutritionRecipes($goal->goal_type, $goal->diet_style),
                'tips' => $this->nutritionTips($goal->goal_type),
                'ai_capabilities' => $ai->capabilities($user),
                'nutrition_access' => $diary['access'],
            ],
        ]);
    }

    public function searchFoods(Request $request, NutritionFoodLookupService $lookup, NutritionPremiumFeatureService $premium)
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        return response()->json([
            'data' => $premium->filterItems($lookup->search($data['q']), $request->user()),
        ]);
    }

    public function lookupBarcode(Request $request, NutritionFoodLookupService $lookup, NutritionPremiumFeatureService $premium)
    {
        $data = $request->validate([
            'barcode' => ['required', 'string', 'min:6', 'max:32', 'regex:/^[0-9\\s\\-]+$/'],
        ]);

        $product = $lookup->barcode($data['barcode']);

        if (! $product) {
            return response()->json(['message' => __('nutrition.responses.product_not_found')], 404);
        }

        return response()->json(['data' => $premium->filterProduct($product, $request->user())]);
    }

    public function analyzeMealImage(Request $request, AirmiusAiService $ai)
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('airmius_ai.privacy.max_image_kb', 5120)],
            'ai_consent' => ['accepted'],
            'meal_type' => ['nullable', 'string', 'max:40'],
            'diet_style' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $suggestion = $ai->analyzeNutritionImage($request->user(), $data['image'], [
                'meal_type' => $data['meal_type'] ?? null,
                'diet_style' => $data['diet_style'] ?? null,
            ]);
        } catch (RuntimeException $exception) {
            Log::warning('Nutrition image analysis failed.', ['exception' => $exception::class]);

            return response()->json([
                'message' => __('nutrition.responses.ai_unavailable'),
                'code' => 'nutrition_ai_unavailable',
            ], 422);
        }

        return response()->json([
            'data' => $suggestion,
            'message' => __('nutrition.responses.ai_suggestion_created'),
        ]);
    }

    public function updateGoal(Request $request)
    {
        $timezone = $this->validatedWaterReminderTimezone($request);
        $data = $this->validateGoalData($request);
        $goal = NutritionGoal::query()->updateOrCreate(
            ['user_id' => $request->user()->id],
            $data,
        );
        if ($timezone !== null) {
            $request->user()->forceFill(['timezone' => $timezone])->save();
        }

        return response()->json([
            'data' => (new NutritionGoalResource($goal))->resolve(),
            'message' => __('nutrition.responses.goal_saved'),
        ]);
    }

    public function storeMeal(Request $request)
    {
        $meal = $this->storeSubmittedMeal($request);

        return (new NutritionMealResource($meal))
            ->additional(['message' => __('nutrition.responses.meal_saved')])
            ->response()
            ->setStatusCode(201);
    }

    public function storeWater(Request $request)
    {
        $entry = $this->storeSubmittedWater($request);
        $day = NutritionDiary::day($request->user(), $entry->eaten_on->toDateString());
        $waterTotalMl = NutritionDiary::meals($request->user(), $day)->sum('water_ml');

        return response()->json([
            'data' => [
                ...(new NutritionMealResource($entry))->resolve(),
                'water_total_ml' => (int) $waterTotalMl,
            ],
            'message' => __('nutrition.responses.water_saved'),
        ], 201);
    }

    public function updateMeal(Request $request, NutritionMeal $nutritionMeal)
    {
        abort_unless((int) $nutritionMeal->user_id === (int) $request->user()->id, 403);

        $nutritionMeal->update(
            $this->mealPayload($request->user(), $this->validateMealData($request, true), $nutritionMeal)
        );

        return new NutritionMealResource($nutritionMeal->fresh());
    }

    public function destroyMeal(Request $request, NutritionMeal $nutritionMeal)
    {
        abort_unless((int) $nutritionMeal->user_id === (int) $request->user()->id, 403);

        $nutritionMeal->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
