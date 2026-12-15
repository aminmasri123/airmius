<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Resources\Api\V1\NutritionMealResource;
use App\Models\NutritionGoal;
use App\Models\NutritionMeal;
use App\Models\User;
use App\Services\NutritionDiary;
use App\Services\NutritionPremiumFeatureService;
use App\Services\NutritionWaterTarget;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ManagesNutritionPayloads
{
    private function nutritionDayData(Request $request, NutritionPremiumFeatureService $premium): array
    {
        $user = $request->user();
        $validated = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $today = NutritionDiary::day($user);
        $day = isset($validated['date']) ? NutritionDiary::day($user, $validated['date']) : $today;
        $goal = NutritionGoal::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'goal_type' => 'maintain',
                'diet_style' => 'balanced',
                'daily_calories_target' => 2200,
                'protein_target_g' => 120,
                'carbs_target_g' => 260,
                'fat_target_g' => 75,
                'water_target_ml' => 2500,
                'water_target_mode' => 'auto',
            ],
        );

        $meals = NutritionDiary::meals($user, $day)->latest('created_at')->latest('id')->get();
        $access = $premium->capabilities($user);
        $week = array_map(fn (array $row) => Arr::except($row, 'entries'), NutritionDiary::week($user, $day));

        return [
            'today' => $today->toDateString(),
            'date' => $day->toDateString(),
            'goal' => $goal,
            'meals' => NutritionMealResource::forDay($meals, $access),
            'summary' => Arr::except($week[6], 'label'),
            'week' => $week,
            'water' => app(NutritionWaterTarget::class)->forDay($user, $goal, $day),
            'access' => $access,
        ];
    }

    private function nutritionCatalog(): array
    {
        return [
            'meal_types' => config('nutrition.meal_types', []),
            'goal_types' => config('nutrition.goal_types', []),
            'diet_styles' => config('nutrition.diet_styles', []),
            'source_types' => config('nutrition.source_types', []),
        ];
    }

    private function nutritionRecipes(?string $goalType = null, ?string $dietStyle = null): array
    {
        $recipes = collect(config('nutrition.recipes', []));

        if ($goalType) {
            $preferred = $recipes->where('goal_type', $goalType);
            $fallback = $recipes->where('goal_type', '!=', $goalType);

            $recipes = $preferred->merge($fallback)->values();
        }

        if ($dietStyle) {
            $matchingStyle = $recipes->filter(fn (array $recipe) => in_array($dietStyle, $recipe['diet_styles'] ?? [], true));
            $fallback = $recipes->reject(fn (array $recipe) => in_array($dietStyle, $recipe['diet_styles'] ?? [], true));
            $recipes = $matchingStyle->merge($fallback)->values();
        }

        return $recipes->take(8)->values()->all();
    }

    private function nutritionTips(?string $goalType = null): array
    {
        $goal = $goalType ?: 'maintain';
        $tips = config("nutrition.tips.{$goal}", []);

        return $tips !== [] ? $tips : config('nutrition.tips.maintain', []);
    }

    private function validateGoalData(Request $request): array
    {
        $goalTypes = collect(config('nutrition.goal_types', []))->pluck('key')->all();
        $dietStyles = collect(config('nutrition.diet_styles', []))->pluck('key')->all();

        return $request->validate([
            'goal_type' => ['required', Rule::in($goalTypes)],
            'daily_calories_target' => ['nullable', 'integer', 'min:800', 'max:8000'],
            'protein_target_g' => ['nullable', 'integer', 'min:0', 'max:500'],
            'carbs_target_g' => ['nullable', 'integer', 'min:0', 'max:900'],
            'fat_target_g' => ['nullable', 'integer', 'min:0', 'max:400'],
            'water_target_ml' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'body_weight_kg' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'water_target_mode' => ['nullable', Rule::in(['manual', 'auto'])],
            'water_reminders_per_day' => ['sometimes', 'integer', 'between:0,3'],
            'water_reminder_start_hour' => ['sometimes', 'integer', 'between:6,20'],
            'water_reminder_end_hour' => ['sometimes', 'integer', 'between:7,22', 'gt:water_reminder_start_hour'],
            'diet_style' => ['required', Rule::in($dietStyles)],
            'allergies' => ['nullable', 'array', 'max:12'],
            'allergies.*' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function validatedWaterReminderTimezone(Request $request): ?string
    {
        $timezone = $request->input('water_reminder_timezone');
        if ($timezone === null || (int) $request->input('water_reminders_per_day', 0) === 0) {
            return null;
        }

        if (! is_string($timezone) || strlen($timezone) > 80) {
            throw ValidationException::withMessages(['water_reminder_timezone' => 'Invalid timezone.']);
        }

        try {
            new DateTimeZone($timezone);
        } catch (Throwable) {
            throw ValidationException::withMessages(['water_reminder_timezone' => 'Invalid timezone.']);
        }

        return $timezone;
    }

    private function validateMealData(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $mealTypes = collect(config('nutrition.meal_types', []))->pluck('key')->all();
        $sourceTypes = collect(config('nutrition.source_types', []))->pluck('key')->all();

        return $request->validate([
            'eaten_on' => [$required, 'date_format:Y-m-d'],
            'submission_id' => ['nullable', 'regex:/^[a-f0-9]{32}$/D'],
            'meal_type' => [$required, Rule::in($mealTypes)],
            'title' => [$required, 'string', 'max:160'],
            'calories' => [$required, 'integer', 'min:0', 'max:20000'],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:1500'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fiber_g' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'sugar_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'water_ml' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'source' => ['nullable', Rule::in($sourceTypes)],
            'training_context' => ['nullable', 'string', 'max:80'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*.name' => ['nullable', 'string', 'max:120'],
            'items.*.amount' => ['nullable', 'string', 'max:80'],
            'items.*.micronutrients' => ['nullable', 'array', 'max:40'],
            'items.*.micronutrients.*.key' => ['nullable', 'string', 'max:80'],
            'items.*.micronutrients.*.label' => ['nullable', 'string', 'max:120'],
            'items.*.micronutrients.*.amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.micronutrients.*.unit' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1200'],
        ]);
    }

    private function validateWaterData(Request $request): array
    {
        return $request->validate([
            'submission_id' => ['nullable', 'regex:/^[a-f0-9]{32}$/D'],
            'eaten_on' => ['required', 'date_format:Y-m-d'],
            'amount_ml' => ['required', 'integer', 'min:1', 'max:5000'],
            'title' => ['nullable', 'string', 'max:80'],
        ]);
    }

    private function storeSubmittedMeal(Request $request): NutritionMeal
    {
        $data = $this->validateMealData($request);

        return $this->storeDiaryEntry($this->mealPayload($request->user(), $data), $data['submission_id'] ?? null);
    }

    private function storeSubmittedWater(Request $request): NutritionMeal
    {
        $data = $this->validateWaterData($request);

        return $this->storeDiaryEntry($this->waterPayload($request->user(), $data), $data['submission_id'] ?? null, 'water:');
    }

    private function storeDiaryEntry(array $payload, ?string $submissionId, string $prefix = ''): NutritionMeal
    {
        if ($submissionId === null) {
            return NutritionMeal::query()->create($payload);
        }

        // Keep existing meal fingerprints compatible and distinguish water requests.
        $hash = hash('sha256', $prefix.json_encode($payload, JSON_THROW_ON_ERROR));
        $meal = NutritionMeal::withTrashed()->firstOrCreate([
            'user_id' => $payload['user_id'],
            'submission_id' => $submissionId,
        ], $payload + ['submission_hash' => $hash]);

        if ($meal->trashed() || $meal->submission_hash !== $hash) {
            throw ValidationException::withMessages(['submission_id' => __('validation.unique', ['attribute' => 'submission_id'])]);
        }

        return $meal;
    }

    private function mealPayload(User $user, array $data, ?NutritionMeal $meal = null): array
    {
        $items = $this->cleanNutritionItems($data['items'] ?? []);
        if ($meal && $items) {
            $items = app(NutritionPremiumFeatureService::class)
                ->restoreHiddenNutrients($items, $meal->items ?? [], $user);
        }

        $payload = [
            'user_id' => $user->id,
            'eaten_on' => $data['eaten_on'] ?? NutritionDiary::day($user)->toDateString(),
            'meal_type' => $data['meal_type'] ?? 'snack',
            'title' => $data['title'] ?? null,
            'calories' => (int) ($data['calories'] ?? 0),
            'protein_g' => (float) ($data['protein_g'] ?? 0),
            'carbs_g' => (float) ($data['carbs_g'] ?? 0),
            'fat_g' => (float) ($data['fat_g'] ?? 0),
            'fiber_g' => $data['fiber_g'] ?? null,
            'sugar_g' => $data['sugar_g'] ?? null,
            'water_ml' => $data['water_ml'] ?? null,
            'source' => $data['source'] ?? $meal?->source ?? 'manual',
            'training_context' => $data['training_context'] ?? null,
            'items' => $items,
            'notes' => $data['notes'] ?? null,
        ];

        // PATCH distinguishes a deliberately cleared field from an omitted one.
        return $meal ? array_intersect_key($payload, $data) : $payload;
    }

    private function waterPayload(User $user, array $data): array
    {
        $amount = (int) $data['amount_ml'];
        $title = trim((string) ($data['title'] ?? '')) ?: 'Wasser';

        return [
            'user_id' => $user->id,
            'eaten_on' => $data['eaten_on'],
            'meal_type' => 'drink',
            'title' => $title,
            'calories' => 0,
            'protein_g' => 0,
            'carbs_g' => 0,
            'fat_g' => 0,
            'fiber_g' => null,
            'sugar_g' => null,
            'water_ml' => $amount,
            'source' => 'manual',
            'training_context' => null,
            'items' => [
                ['name' => $title, 'amount' => $amount.' ml'],
            ],
            'notes' => null,
        ];
    }

    private function cleanNutritionItems(array $items): array
    {
        return collect($items)
            ->map(fn ($item) => [
                'name' => trim((string) ($item['name'] ?? '')),
                'amount' => trim((string) ($item['amount'] ?? '')),
                'micronutrients' => $this->cleanNutritionMicronutrients((array) ($item['micronutrients'] ?? [])),
            ])
            ->filter(fn ($item) => $item['name'] !== '' || $item['amount'] !== '' || $item['micronutrients'] !== [])
            ->values()
            ->all();
    }

    private function cleanNutritionMicronutrients(array $items): array
    {
        return collect($items)
            ->map(fn ($item) => [
                'key' => trim((string) ($item['key'] ?? '')),
                'label' => trim((string) ($item['label'] ?? '')),
                'amount' => is_numeric($item['amount'] ?? null) ? round((float) $item['amount'], 2) : null,
                'unit' => trim((string) ($item['unit'] ?? '')),
            ])
            ->filter(fn ($item) => $item['label'] !== '' && $item['amount'] !== null && $item['amount'] > 0)
            ->values()
            ->all();
    }

    private function trainingNutritionSuggestions(iterable $logs, ?string $goalType): array
    {
        $suggestions = collect($logs)
            ->take(3)
            ->map(function ($log) {
                $sportType = strtolower((string) ($log->sport_type ?? ''));
                $title = (string) ($log->title ?? 'Training');

                if (str_contains($sportType, 'gym') || str_contains($sportType, 'kraft')) {
                    return [
                        'title' => __('nutrition.suggestions.strength.title'),
                        'body' => __('nutrition.suggestions.strength.body', ['training' => $title]),
                        'meal_type' => 'lunch',
                        'training_context' => 'post_workout',
                    ];
                }

                if (str_contains($sportType, 'lauf') || str_contains($sportType, 'run') || str_contains($sportType, 'cycling') || str_contains($sportType, 'rad')) {
                    return [
                        'title' => __('nutrition.suggestions.endurance.title'),
                        'body' => __('nutrition.suggestions.endurance.body', ['training' => $title]),
                        'meal_type' => 'snack',
                        'training_context' => 'pre_workout',
                    ];
                }

                return [
                    'title' => __('nutrition.suggestions.recovery.title'),
                    'body' => __('nutrition.suggestions.recovery.body', ['training' => $title]),
                    'meal_type' => 'dinner',
                    'training_context' => 'post_workout',
                ];
            });

        if ($suggestions->isEmpty()) {
            $fallback = match ($goalType) {
                'build_muscle' => __('nutrition.suggestions.daily_anchor.build_muscle'),
                'fat_loss' => __('nutrition.suggestions.daily_anchor.fat_loss'),
                'performance' => __('nutrition.suggestions.daily_anchor.performance'),
                default => __('nutrition.suggestions.daily_anchor.default'),
            };

            return [[
                'title' => __('nutrition.suggestions.daily_anchor.title'),
                'body' => $fallback,
                'meal_type' => 'snack',
                'training_context' => '',
            ]];
        }

        return $suggestions->values()->all();
    }
}
