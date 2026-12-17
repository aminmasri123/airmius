<?php

namespace App\Support;

use Illuminate\Validation\Rule;

final class PlannedExerciseSupport
{
    public static function rules(string $key, bool $requireMetadata = true): array
    {
        $metaRule = $requireMetadata ? 'required' : 'nullable';

        return [
            $key => [
                'nullable',
                'array',
                'max:20',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $setCount = collect(is_array($value) ? $value : [])
                        ->sum(fn ($exercise) => count(is_array($exercise['sets'] ?? null) ? $exercise['sets'] : []));

                    if ($setCount > 40) {
                        $fail(__('validation.max.array', ['attribute' => $attribute, 'max' => 40]));
                    }
                },
            ],
            "$key.*.exercise_key" => [$metaRule, 'string', 'max:64'],
            "$key.*.title" => ['required', 'string', 'max:160'],
            "$key.*.tracking_mode" => [$metaRule, Rule::in(['reps', 'time', 'distance', 'rounds'])],
            "$key.*.notes" => ['nullable', 'string', 'max:2000'],
            "$key.*.sets" => ['required', 'array', 'min:1', 'max:20'],
            "$key.*.sets.*.*" => ['nullable'],
            "$key.*.sets.*.set_index" => ['nullable', 'integer', 'min:1', 'max:20'],
            "$key.*.sets.*.reps" => ['nullable', 'integer', 'min:0', 'max:10000'],
            "$key.*.sets.*.weight_kg" => ['nullable', 'numeric', 'min:0', 'max:2000'],
            "$key.*.sets.*.duration_minutes" => ['nullable', 'numeric', 'min:0', 'max:14400'],
            "$key.*.sets.*.distance_km" => ['nullable', 'numeric', 'min:0', 'max:10000'],
            "$key.*.sets.*.rounds" => ['nullable', 'integer', 'min:0', 'max:10000'],
            "$key.*.sets.*.rest_seconds" => ['nullable', 'integer', 'min:0', 'max:3600'],
        ];
    }

    public static function normalize(array $exercises): array
    {
        return collect($exercises)->values()->map(function (array $exercise, int $index): array {
            $mode = $exercise['tracking_mode'] ?? 'reps';
            $key = trim((string) ($exercise['exercise_key'] ?? ''));

            return [
                'exercise_key' => $key !== '' ? $key : 'exercise-'.($index + 1),
                'title' => trim((string) ($exercise['title'] ?? '')),
                'tracking_mode' => $mode,
                'notes' => filled($exercise['notes'] ?? null) ? trim((string) $exercise['notes']) : null,
                'sets' => collect($exercise['sets'] ?? [])->values()->map(function (array $set, int $setIndex) use ($mode): array {
                    return array_filter([
                        'set_index' => isset($set['set_index']) ? (int) $set['set_index'] : $setIndex + 1,
                        'reps' => $mode === 'reps' && isset($set['reps']) && $set['reps'] !== '' ? (int) $set['reps'] : null,
                        'weight_kg' => $mode === 'reps' && isset($set['weight_kg']) && $set['weight_kg'] !== '' ? (float) $set['weight_kg'] : null,
                        'duration_minutes' => in_array($mode, ['time', 'distance', 'rounds'], true) && isset($set['duration_minutes']) && $set['duration_minutes'] !== ''
                            ? (float) $set['duration_minutes']
                            : null,
                        'distance_km' => $mode === 'distance' && isset($set['distance_km']) && $set['distance_km'] !== '' ? (float) $set['distance_km'] : null,
                        'rounds' => $mode === 'rounds' && isset($set['rounds']) && $set['rounds'] !== '' ? (int) $set['rounds'] : null,
                        'rest_seconds' => isset($set['rest_seconds']) && $set['rest_seconds'] !== '' ? (int) $set['rest_seconds'] : null,
                    ], fn ($value) => $value !== null && $value !== '');
                })->all(),
            ];
        })->values()->all();
    }
}
