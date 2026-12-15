<?php

namespace App\Jobs;

use App\Events\DomainEventPublished;
use App\Models\DomainOutboxEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishDomainOutboxEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly string $outboxEventId) {}

    public function backoff(): array
    {
        return [5, 30, 120, 300];
    }

    public function handle(): void
    {
        $claimed = DomainOutboxEvent::query()
            ->whereKey($this->outboxEventId)
            ->processable()
            ->update([
                'processing_at' => now(),
                'queued_at' => null,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return;
        }

        $event = DomainOutboxEvent::query()->findOrFail($this->outboxEventId);

        // A late worker must not clear the state of a newer attempt.
        $owned = DomainOutboxEvent::query()->whereKey($event->id)
            ->where('attempts', $event->attempts)
            ->whereNotNull('processing_at')
            ->whereNull('published_at');

        try {
            event(new DomainEventPublished($event->envelope()));

            $owned->update([
                'published_at' => now(),
                'queued_at' => null,
                'processing_at' => null,
                'last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $owned->update([
                'processing_at' => null,
                'queued_at' => null,
                'last_error' => mb_substr($exception->getMessage(), 0, 4000),
            ]);

            throw $exception;
        }
    }
}
