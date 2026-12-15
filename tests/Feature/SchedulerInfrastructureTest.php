<?php

namespace Tests\Feature;

use App\Jobs\GenerateTrainingAiPreview;
use App\Models\TrainingAiGeneration;
use App\Models\User;
use App\Services\Training\TrainingAiPreviewGenerator;
use App\Services\Training\TrainingResourceService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class SchedulerInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-03-10 00:00:00'));
    }

    public function test_all_fixed_events_match_the_local_minute_before_and_their_scheduled_minute(): void
    {
        $byWindow = [
            'minute' => [
                'publish-club-announcements', 'process-member-removals', 'dispatch-work-automation-jobs', 'queue:work',
                'send-scheduled-communications', 'send-scheduled-chat-messages', 'mail-delivery-dispatch',
                'mobile-push-dispatch', 'dispatch-domain-outbox',
            ],
            'five' => ['send-event-reminders', 'send-sport-matching-reminders', 'send-water-reminders'],
            'hour' => ['process-club-deletions', 'send-learning-drip-notifications', 'monitor-learning-health',
                'monitor-operations', 'prune-expired-stories'],
            '02:30' => ['backup-database'],
            '03:00' => ['prune-database-backups'],
            '03:30' => ['process-inactive-accounts'],
            '03:45' => ['prune-ad-events'],
            '03:46' => ['prune-club-audit-logs'],
            '03:48' => ['prune-website-requests'],
            '03:50' => ['prune-recruiting-interests'],
            '03:55' => ['prune-platform-delivery'],
            '07:20' => ['process-scheduled-membership-transitions'],
            '07:30' => ['generate-recurring-contribution-invoices'],
            '08:00' => ['send-membership-billing-reminders', 'check-ai-provider-tokens'],
            '08:05' => ['process-membership-terminations'],
            '08:10' => ['process-club-dunning'],
            '08:15' => ['send-subscription-invoice-emails'],
            '08:30' => ['prepare-outfit-deliveries'],
            '08:40' => ['process-outfit-subscription-lifecycle'],
            '08:45' => ['process-subscription-lifecycle'],
            '09:00' => ['send-outfit-payment-reminders'],
            '18:00' => ['send-notification-digests'],
            'twice' => ['sync-sport-integrations'],
        ];
        $events = collect(app(Schedule::class)->events());
        $checked = [];
        foreach ($byWindow as $cadence => $names) {
            $times = match ($cadence) {
                'minute' => ['11:14', '11:15'],
                'five' => ['11:15', '11:20'],
                'hour' => ['11:00', '12:00'],
                'twice' => ['06:00', '18:00'],
                default => [$cadence],
            };
            foreach ($names as $name) {
                $key = $name === 'queue:work' ? $name : 'airmius:'.$name;
                $event = $events->sole(fn ($entry) => str_contains($entry->command.' ', ' '.$key.' '));
                $checked[] = $key;
                foreach ($times as $time) {
                    $at = Carbon::parse('2026-03-10 '.$time);
                    $this->travelTo($at->copy()->subMinute());
                    $this->assertSame($cadence === 'minute', $event->isDue($this->app), $key);
                    $this->travelTo($at);
                    $this->assertTrue($event->isDue($this->app), $key);
                    $this->travel(1)->minute();
                    $this->assertSame($cadence === 'minute', $event->isDue($this->app), $key);
                }
            }
        }
        $this->assertCount(38, array_unique($checked));
    }

    public function test_worker_slots_respect_locks_and_handle_a_duplicate_without_regeneration(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(
            fn ($event) => str_contains((string) $event->command, 'airmius:training-ai-worker ')
        );
        if (! config('queue.connections.training_ai.scheduler_workers')) {
            $this->assertCount(0, $events);

            return;
        }
        $this->assertCount(3, $events);
        $disk = Storage::fake('scheduler-worker');
        $disk->makeDirectory('framework');
        $this->app->useStoragePath($disk->path(''));
        config(['queue.connections.training_ai.after_commit' => false]);
        $this->mock(TrainingResourceService::class)->shouldReceive('canManageTrainingPlans')->times(3)->andReturnTrue();
        $this->mock(TrainingAiPreviewGenerator::class)->shouldReceive('generate')->times(3)->andReturn(['title' => 'QA']);
        $user = User::factory()->create();

        // Grant each real queue:work invocation one iteration, even if a queue is unexpectedly empty.
        $worker = app('queue.worker');
        Queue::looping(function () use ($worker) {
            $worker->shouldQuit = true;
        });
        foreach ($events as $event) {
            $this->assertTrue($event->isDue($this->app));
            $this->assertMatchesRegularExpression('/airmius:training-ai-worker (\S+) --queue=(\S+)$/', $event->command);
            preg_match('/airmius:training-ai-worker (\S+) --queue=(\S+)$/', $event->command, $parts);
            [$command, $slot, $queues] = $parts;
            $queue = explode(',', $queues)[0];
            $row = TrainingAiGeneration::create([
                'user_id' => $user->id, 'context' => ['data' => [], 'readiness' => []],
            ]);
            $job = new GenerateTrainingAiPreview($row->id, false, str_starts_with($slot, 'short-') ? 3 : 24);
            $this->assertSame($queue, $job->queue ?? config('queue.connections.training_ai.queue'));
            Queue::connection('training_ai')->laterOn($queue, now()->addMinute(), $job);
            $worker->shouldQuit = false;
            $this->artisan($command)->assertSuccessful();
            $this->assertSame('queued', $row->refresh()->status);
            $this->assertDatabaseCount('jobs', 1);
            $this->travel(1)->minute();
            $lock = fopen(storage_path("framework/training-ai-{$slot}.lock"), 'c');
            $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
            try {
                $this->artisan($command)->assertSuccessful();
                $this->assertSame('queued', $row->refresh()->status);
                $this->assertDatabaseCount('jobs', 1);
            } finally {
                fclose($lock);
            }
            foreach ([1, 2] as $pass) {
                if ($pass === 2) {
                    Queue::connection('training_ai')->pushOn($queue, $job);
                }
                $worker->shouldQuit = false;
                $this->artisan($command)->assertSuccessful();
                $this->assertSame('completed', $row->refresh()->status);
                $this->assertSame('QA', $row->result['title']);
                $this->assertDatabaseCount('jobs', 0);
                $this->assertDatabaseCount('failed_jobs', 0);
            }
            $this->travel(1)->minute();
        }
        Http::assertNothingSent();
    }

    public function test_midnight_callback_keeps_unfinished_work_and_exactly_one_day_old_results(): void
    {
        $callback = collect(app(Schedule::class)->events())->sole(
            fn ($event) => $event->description === 'prune-training-ai-generations'
        );
        $midnight = now();
        $user = User::factory()->create();
        foreach (['completed', 'failed', 'queued', 'running'] as $status) {
            TrainingAiGeneration::create([
                'user_id' => $user->id, 'status' => $status, 'context' => [],
                'updated_at' => $midnight->copy()->subDay()->subSecond(),
            ]);
        }
        $edge = TrainingAiGeneration::create([
            'user_id' => $user->id, 'status' => 'completed', 'context' => [],
            'updated_at' => $midnight->copy()->subDay(),
        ]);
        $this->travelTo($midnight->copy()->subMinute());
        $this->assertFalse($callback->isDue($this->app));
        $this->assertDatabaseCount('training_ai_generations', 5);
        $this->travelTo($midnight);
        $this->assertTrue($callback->isDue($this->app));
        foreach ([1, 2] as $run) {
            $callback->run($this->app);
            $this->assertDatabaseCount('training_ai_generations', 3);
            $this->assertSame(2, TrainingAiGeneration::whereIn('status', ['queued', 'running'])->count());
            $this->assertModelExists($edge);
        }
    }

    public function test_daily_backup_and_retention_use_only_dedicated_synthetic_snapshots(): void
    {
        $disk = Storage::fake('scheduler-backups');
        $source = new PDO('sqlite:'.$disk->path('synthetic.sqlite'));
        $source->exec('CREATE TABLE probe (id INTEGER PRIMARY KEY)');
        $source->exec('INSERT INTO probe VALUES (42)');
        config([
            'database.connections.scheduler_probe' => ['driver' => 'sqlite', 'database' => $disk->path('synthetic.sqlite')],
            'airmius_backup.disk' => 'scheduler-backups',
            'airmius_backup.path' => 'snapshots',
            'airmius_backup.retention_days' => 30,
            'airmius_backup.encryption_enabled' => false,
            'airmius_backup.encryption_key' => null,
        ]);
        $this->travelTo(now()->setTime(2, 30));
        foreach ([1, 2] as $run) {
            $default = config('database.default');
            try {
                config(['database.default' => 'scheduler_probe']);
                $this->artisan('airmius:backup-database')->assertSuccessful();
            } finally {
                // RefreshDatabase must roll back its own in-memory connection.
                config(['database.default' => $default]);
            }
            $this->assertCount(2, $disk->allFiles('snapshots'));
            $path = 'snapshots/airmius-scheduler_probe-20260310-023000.sqlite';
            $manifest = json_decode($disk->get($path.'.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(hash('sha256', $disk->get($path)), $manifest['backup']['sha256']);
            $copy = new PDO('sqlite:'.$disk->path($path));
            $this->assertEquals(42, $copy->query('SELECT id FROM probe')->fetchColumn());
            unset($copy);
        }
        $this->travelTo(now()->setTime(3, 0));
        $cutoff = now()->subDays(30)->timestamp;
        touch($disk->path($path), $cutoff);
        touch($disk->path($path.'.json'), $cutoff);
        $this->artisan('airmius:prune-database-backups')->assertSuccessful();
        $this->assertCount(2, $disk->allFiles('snapshots'));
        $this->travel(1)->day();
        foreach ([1, 2] as $run) {
            $this->artisan('airmius:prune-database-backups')->assertSuccessful();
            $this->assertEmpty($disk->allFiles('snapshots'));
            $this->assertEquals(42, $source->query('SELECT id FROM probe')->fetchColumn());
        }
    }
}
