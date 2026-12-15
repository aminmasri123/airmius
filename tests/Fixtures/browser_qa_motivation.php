<?php

use App\Events\DomainEventPublished;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\DomainOutboxEvent;
use App\Models\GamificationXpEvent;
use App\Models\Notification;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Models\UserBadge;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || DB::getDriverName() !== 'sqlite') {
    throw new RuntimeException('Only the isolated browser fixture is allowed.');
}

$result = DB::transaction(function () use ($argv) {
    $seed = $argv[1] === 'seed-motivation';
    $suffix = $seed ? bin2hex(random_bytes(5)) : ($argv[2] ?? '');
    if (! preg_match('/^[a-f0-9]{10}$/D', $suffix)) {
        throw new RuntimeException('Invalid fixture key.');
    }
    $email = 'qa-motivation-'.$suffix.'@airmius.test';
    $title = 'QA Schritte '.$suffix;
    $trainer = User::where('email', 'trainer@airmius.test')->sole();
    if ($seed) {
        $athlete = User::factory()->create([
            'email' => $email, 'name' => 'Laufgast '.$suffix, 'language' => 'de',
            'birth_date' => '1990-01-02', 'trust_score' => 100,
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $athlete->assignRole('player');
        $challenge = Challenge::create([
            'creator_id' => $trainer->id, 'title' => $title, 'visibility' => 'invite_only',
            'metric' => 'steps', 'target_value' => 10000, 'unit' => 'Schritte',
            'frequency' => 'daily', 'verification' => 'manual', 'starts_on' => today()->subDay(),
            'ends_on' => today()->addDays(3), 'status' => 'published',
        ]);
        foreach ([$trainer, $athlete] as $user) {
            $challenge->participants()->create([
                'user_id' => $user->id, 'invited_by' => $trainer->id,
                'status' => $user->is($trainer) ? 'accepted' : 'pending',
            ]);
        }
        $public = Challenge::create([
            'creator_id' => User::where('email', 'admin@airmius.test')->sole()->id,
            'title' => 'QA Offen '.$suffix, 'visibility' => 'public',
            'metric' => 'steps', 'target_value' => 10000, 'unit' => 'Schritte',
            'frequency' => 'daily', 'verification' => 'manual', 'starts_on' => today()->subWeek(),
            'ends_on' => today()->addDays(3), 'status' => 'published',
        ]);
        $public->participants()->create(['user_id' => $public->creator_id, 'status' => 'accepted']);
        Badge::firstOrCreate(['key' => 'qa_training_finished'], [
            'name' => 'QA Trainingsstart', 'actor_type' => 'sportler', 'trigger' => 'reason',
            'description' => 'Erste Einheit aus einem Trainingsplan abgeschlossen.',
            'threshold' => 1, 'meta' => ['reason' => 'training_completed'],
        ]);
        $plan = TrainingPlan::create([
            'created_by' => $trainer->id, 'title' => 'QA Plan '.$suffix, 'cadence' => 'single',
            'status' => 'published', 'share_permission' => 'read',
        ]);
        $item = $plan->items()->create([
            'title' => 'Planlauf '.$suffix, 'scheduled_at' => now()->subHour(), 'sort_order' => 1,
            'sport_type' => 'laufen', 'duration_minutes' => 30,
        ]);
        $plan->assignments()->create(['user_id' => $athlete->id, 'permission' => 'read']);

        return [
            'key' => $suffix, 'email' => $email, 'title' => $title, 'challenge' => $challenge->id,
            'public' => $public->id, 'item' => $item->id, 'yesterday' => today()->subDay()->toDateString(),
            'tomorrow' => today()->addDay()->toDateString(), 'name' => $athlete->name,
        ];
    }

    $athlete = User::where('email', $email)->sole();
    if ($argv[1] === 'finish-challenge') {
        // Simulate the passing deadline only for the challenge created above.
        $challenge = Challenge::where('creator_id', $trainer->id)->where('title', $title)
            ->where('visibility', 'invite_only')->where('status', 'published')->sole();
        $checkin = $challenge->checkins()->where('user_id', $athlete->id)->sole();
        $challenge->update(['ends_on' => $checkin->checkin_date]);

        return [
            'participants' => $challenge->participants()->where('status', 'accepted')->count(),
            'completed' => (bool) $checkin->completed, 'value' => (int) $checkin->value,
        ];
    }

    $log = TrainingLog::where('user_id', $athlete->id)->where('title', 'Privater Lauf '.$suffix)
        ->whereNotNull('training_plan_item_id')->where('status', 'completed')->sole();
    $outbox = DomainOutboxEvent::where('event_name', 'training.log.completed.v1')
        ->where('aggregate_id', (string) $log->id)->where('aggregate_type', $log->getMorphClass())->sole();
    $summary = static fn () => [
        'events' => GamificationXpEvent::where('user_id', $athlete->id)->where('reason', 'training_completed')->count(),
        'xp' => GamificationXpEvent::where('user_id', $athlete->id)->sum('amount'),
        'notifications' => Notification::where('user_id', $athlete->id)->where('type', 'training.gamification.completed')->count(),
        'awards' => UserBadge::where('user_id', $athlete->id)->whereHas('badge', fn ($query) => $query->where('key', 'qa_training_finished'))->count(),
    ];
    $before = $summary();
    event(new DomainEventPublished($outbox->envelope()));

    return ['before' => $before, 'after' => $summary()];
});
echo 'BROWSER_QA_MOTIVATION='.json_encode($result, JSON_THROW_ON_ERROR)."\n";
