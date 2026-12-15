<?php

namespace App\Services;

use App\Models\NutritionMeal;
use App\Models\TrainingLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;

final class NutritionDiary
{
    public static function day(User $user, ?string $date = null): CarbonImmutable
    {
        try {
            $zone = new DateTimeZone($user->timezone ?: config('app.timezone'));
        } catch (\Exception) {
            $zone = new DateTimeZone(config('app.timezone'));
        }

        return ($date === null ? CarbonImmutable::now($zone) : CarbonImmutable::parse($date, $zone))->startOfDay();
    }

    // Diary dates are local calendar dates. The half-open range also includes
    // midnight timestamps written by the SQLite date cast on the final day.
    public static function meals(User $user, CarbonImmutable $day, int $previousDays = 0): Builder
    {
        return NutritionMeal::query()->forUser($user)
            ->where('eaten_on', '>=', $day->subDays($previousDays)->toDateString())
            ->where('eaten_on', '<', $day->addDay()->toDateString());
    }

    // Training timestamps, in contrast, are stored in UTC. Convert both local
    // midnights separately so days of 23 and 25 hours include the right logs.
    public static function training(User $user, CarbonImmutable $day): Builder
    {
        return TrainingLog::query()->where('user_id', $user->id)
            ->where('performed_at', '>=', $day->utc())
            ->where('performed_at', '<', $day->addDay()->utc())
            ->where(fn ($query) => $query->whereNull('status')
                ->orWhereNotIn('status', ['draft', 'planned', 'missed']));
    }

    public static function week(User $user, CarbonImmutable $day): array
    {
        $totals = self::meals($user, $day, 6)
            ->selectRaw('DATE(eaten_on) as diary_date, SUM(CASE WHEN meal_type = ? THEN 0 ELSE 1 END) as entries, SUM(calories) as calories,
                SUM(protein_g) as protein_g, SUM(carbs_g) as carbs_g, SUM(fat_g) as fat_g, SUM(water_ml) as water_ml', ['drink'])
            ->groupByRaw('DATE(eaten_on)')
            ->toBase()->get()->keyBy('diary_date');

        $week = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $day->subDays($offset);
            $total = $totals->get($date->toDateString());
            $week[] = [
                'date' => $date->toDateString(),
                'label' => $date->locale(app()->getLocale())->isoFormat('dd'),
                'calories' => (int) ($total->calories ?? 0),
                'protein_g' => round((float) ($total->protein_g ?? 0), 1),
                'carbs_g' => round((float) ($total->carbs_g ?? 0), 1),
                'fat_g' => round((float) ($total->fat_g ?? 0), 1),
                'water_ml' => (int) ($total->water_ml ?? 0),
                'entries' => (int) ($total->entries ?? 0),
            ];
        }

        return $week;
    }

    public static function dashboard(User $user, CarbonImmutable $day): array
    {
        $week = self::week($user, $day);
        $today = $week[6];

        return [
            'today_calories' => $today['calories'],
            'today_protein_g' => $today['protein_g'],
            'today_water_ml' => $today['water_ml'],
            'week_calories' => array_sum(array_column($week, 'calories')),
            'meals_today' => $today['entries'],
            'chart' => array_map(static fn (array $row) => [
                'date' => $row['date'],
                'label' => CarbonImmutable::parse($row['date'])->format('d.m.'),
                'calories' => $row['calories'],
            ], $week),
        ];
    }
}
