<?php

namespace App\Console\Commands;

use App\Models\NutritionGoal;
use App\Services\NutritionDiary;
use App\Services\NutritionWaterTarget;
use App\Support\AppNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendWaterReminders extends Command
{
    protected $signature = 'airmius:send-water-reminders';

    protected $description = 'Send opted-in drinking reminders during each user’s daytime window';

    public function handle(): int
    {
        $sent = 0;

        NutritionGoal::query()
            ->with('user:id,language,timezone,notification_channels,notification_quiet_time')
            ->where('water_reminders_per_day', '>', 0)
            ->chunkById(100, function ($goals) use (&$sent): void {
                foreach ($goals as $goal) {
                    $user = $goal->user;
                    if (! $user) {
                        continue;
                    }

                    $day = NutritionDiary::day($user);
                    $now = CarbonImmutable::now($day->getTimezone());
                    $count = min(3, max(0, (int) $goal->water_reminders_per_day));
                    $start = (int) $goal->water_reminder_start_hour;
                    $end = (int) $goal->water_reminder_end_hour;
                    if ($count === 0 || $start < 6 || $end > 22 || $end <= $start) {
                        continue;
                    }

                    $slots = $count === 1
                        ? [(int) round(($start + $end) / 2)]
                        : array_map(
                            fn (int $index) => (int) round($start + ($end - $start) * $index / ($count - 1)),
                            range(0, $count - 1),
                        );

                    foreach ($slots as $index => $hour) {
                        $due = $day->setTime($hour, 0);
                        if ($now->lt($due) || $now->gte($due->addMinutes(20))) {
                            continue;
                        }

                        $date = $now->toDateString();
                        $logged = NutritionDiary::meals($user, $day)
                            ->where('water_ml', '>', 0);
                        $recentlyLogged = (clone $logged)
                            ->where('created_at', '>=', $now->subHours(2)->utc())
                            ->exists();
                        if ($recentlyLogged) {
                            continue;
                        }

                        $target = app(NutritionWaterTarget::class)->forDay(
                            $user, $goal, $day, $goal->water_target_mode === 'auto' ? null : collect(),
                        )['target_ml'];
                        if ((clone $logged)->sum('water_ml') >= $target) {
                            continue;
                        }

                        $notification = AppNotification::sendLocalized(
                            $user,
                            'nutrition.water.reminder',
                            'nutrition.notifications.water_title',
                            'nutrition.notifications.water_body',
                            [],
                            ['url' => route('auth.nutrition.index'), 'mobile_url' => 'airmius://nutrition', 'date' => $date],
                            ['category' => 'system', 'priority' => 'low', 'dedupe_key' => "water:{$date}:{$index}"],
                        );
                        if ($notification?->wasRecentlyCreated) {
                            $sent++;
                        }
                    }
                }
            });

        $this->info("Water reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
