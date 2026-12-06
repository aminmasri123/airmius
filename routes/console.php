<?php

use App\Services\ChatService;
use App\Support\ClubAnnouncementPublisher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('airmius:publish-club-announcements', function (ClubAnnouncementPublisher $publisher) {
    $this->info($publisher->publishDue().' Mitteilungen geprüft.');
})->purpose('Veröffentlicht fällige Vereinsmitteilungen und benachrichtigt Mitglieder');

Artisan::command('airmius:send-scheduled-chat-messages {--limit=200}', function (ChatService $chatService) {
    $this->info($chatService->publishScheduledMessages((int) $this->option('limit')).' geplante Chatnachrichten gesendet.');
})->purpose('Sendet fällige geplante Chatnachrichten');

Schedule::command('airmius:publish-club-announcements')->everyMinute()->withoutOverlapping();

Artisan::command('airmius:process-member-removals', function (\App\Services\ClubMemberRemovalService $service) {
    $this->info($service->expire().' Entfernungen abgeschlossen.');
});
Schedule::command('airmius:process-member-removals')->everyMinute()->withoutOverlapping();

Schedule::command('airmius:dispatch-work-automation-jobs')->everyMinute()->withoutOverlapping();
Schedule::command('queue:work database --queue=work-automation --once --sleep=0 --tries=1 --timeout=60')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:process-club-deletions')->hourly()->withoutOverlapping();

Schedule::command('airmius:send-membership-billing-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::command('airmius:process-membership-terminations')
    ->dailyAt('08:05')
    ->withoutOverlapping();

Schedule::command('airmius:generate-recurring-contribution-invoices')
    ->dailyAt('07:30')
    ->withoutOverlapping();

Schedule::command('airmius:process-scheduled-membership-transitions')
    ->dailyAt('07:20')
    ->withoutOverlapping();

Schedule::command('airmius:process-club-dunning')
    ->dailyAt('08:10')
    ->withoutOverlapping();

Schedule::command('airmius:send-subscription-invoice-emails')
    ->dailyAt('08:15')
    ->withoutOverlapping();

Schedule::command('airmius:send-notification-digests')
    ->dailyAt('18:00')
    ->withoutOverlapping();

Schedule::command('airmius:send-scheduled-communications --limit=250')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:send-scheduled-chat-messages --limit=250')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:mail-delivery-dispatch --limit=500')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:process-subscription-lifecycle')
    ->dailyAt('08:45')
    ->withoutOverlapping();

Schedule::command('airmius:sync-sport-integrations')
    ->twiceDaily(6, 18)
    ->withoutOverlapping();

Schedule::command('airmius:prepare-outfit-deliveries')
    ->dailyAt('08:30')
    ->withoutOverlapping();

Schedule::command('airmius:process-outfit-subscription-lifecycle')
    ->dailyAt('08:40')
    ->withoutOverlapping();

Schedule::command('airmius:send-outfit-payment-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping();

Schedule::command('airmius:send-event-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('airmius:send-sport-matching-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('airmius:send-water-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('airmius:mobile-push-dispatch --limit=500')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:send-learning-drip-notifications')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('airmius:monitor-learning-health')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('airmius:monitor-operations')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('airmius:check-ai-provider-tokens')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::command('airmius:process-inactive-accounts')
    ->dailyAt('03:30')
    ->withoutOverlapping();

Schedule::command('airmius:backup-database')
    ->dailyAt('02:30')
    ->withoutOverlapping();

Schedule::command('airmius:prune-database-backups')
    ->dailyAt('03:00')
    ->withoutOverlapping();

Schedule::command('airmius:prune-ad-events --limit=1000')
    ->dailyAt('03:45')
    ->withoutOverlapping();

Schedule::command('airmius:prune-club-audit-logs --limit=5000')
    ->dailyAt('03:46')
    ->withoutOverlapping();

Schedule::command('airmius:prune-website-requests --limit=1000')
    ->dailyAt('03:48')
    ->withoutOverlapping();

Schedule::command('airmius:prune-recruiting-interests --limit=1000')
    ->dailyAt('03:50')
    ->withoutOverlapping();

Schedule::command('airmius:prune-expired-stories --limit=500')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('airmius:dispatch-domain-outbox --limit=500')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('airmius:prune-platform-delivery --outbox-days=30 --failed-outbox-days=90 --limit=1000')
    ->dailyAt('03:55')
    ->withoutOverlapping();
// Shared hosting can run separate background slots from its existing scheduler cron.
if (config('queue.connections.training_ai.scheduler_workers')) {
    $splitAiQueues = config('queue.connections.training_ai.split_queues');
    $aiWorkerQueues = $splitAiQueues
        ? ['short-1' => 'training-ai-short', 'short-2' => 'training-ai-short', 'long' => 'training-ai-long,training-ai']
        : ['shared-1' => 'training-ai', 'shared-2' => 'training-ai', 'shared-3' => 'training-ai'];

    foreach ($aiWorkerQueues as $slot => $queue) {
        Schedule::command("queue:work training_ai --queue={$queue} --name=training-ai-{$slot} --once --sleep=0 --tries=1 --timeout=600")
            ->everyMinute()
            ->withoutOverlapping(15)
            ->runInBackground()
            ->appendOutputTo(storage_path('logs/training-ai-worker.log'));
    }
}

Schedule::call(function () {
    \App\Models\TrainingAiGeneration::where('created_at', '<', now()->subDay())->delete();
})->daily()->name('prune-training-ai-generations')->withoutOverlapping();

