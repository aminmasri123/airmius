<?php

namespace App\Jobs;

use App\Models\TrainingAiGeneration;
use App\Models\User;
use App\Services\Training\TrainingAiPreviewGenerator;
use App\Services\Training\TrainingResourceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Throwable;

class GenerateTrainingAiPreview implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public string $generationId, public bool $continuation = false, int $items = 0)
    {
        $this->onConnection('training_ai');
        if (config('queue.connections.training_ai.split_queues')) {
            $this->onQueue(! $continuation && $items > 0 && $items <= 12
                ? 'training-ai-short'
                : 'training-ai-long');
        }
    }

    public function handle(TrainingAiPreviewGenerator $generator): void
    {
        // An expired/replayed queue delivery must never spend another AI request.
        if (! TrainingAiGeneration::whereKey($this->generationId)->where('status', 'queued')
            ->where('updated_at', '>=', now()->subMinutes($this->continuation ? 30 : 3))->update(['status' => 'running', 'updated_at' => now()])) {
            return;
        }
        $generation = TrainingAiGeneration::findOrFail($this->generationId);
        Log::info('AI training preview started.', [
            'generation_id' => $generation->id,
            'queue_wait_ms' => max(0, $generation->updated_at->getTimestampMs() - $generation->created_at->getTimestampMs()),
        ]);
        $started = microtime(true);
        try {
            $user = User::findOrFail($generation->user_id);
            if (! app(TrainingResourceService::class)->canManageTrainingPlans($user)) {
                throw new \RuntimeException('Training permission revoked.');
            }
            $context = $generation->context;
            $result = $generator->generate($user, $context['data'], $context['readiness'], function (int $completed, int $total) use ($generation) {
                Cache::put('training-ai:progress:'.$generation->id, compact('completed', 'total'), now()->addHour());
            }, $generation);
            // Preserve a terminal failure if the status endpoint expired this job.
            $generation->refresh();
            if ($generation->status !== 'running') {
                return;
            }
            $generation->update(['status' => 'completed', 'result' => $result, 'context' => []]);
            Log::info('AI training preview completed.', ['generation_id' => $generation->id, 'duration_ms' => round((microtime(true) - $started) * 1000)]);
        } catch (Throwable $error) {
            $checkpoint = $generation->fresh()?->context['checkpoint'] ?? [];
            if (! $this->continuation && ! empty($checkpoint['items'])
                && preg_match('/Zeitlimit|keine Antwort geliefert|timed? out|timeout/iu', $error->getMessage())
                && TrainingAiGeneration::whereKey($generation->id)->where('status', 'running')->update(['status' => 'queued'])) {
                self::dispatch($generation->id, true);
                Log::info('AI training preview continuation queued.', [
                    'generation_id' => $generation->id, 'completed_items' => count($checkpoint['items']),
                ]);
                return;
            }

            $this->failed($error);
        }
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('AI training preview job failed.', ['generation_id' => $this->generationId, 'exception' => $error?->getMessage()]);
        $message = 'Die Vorschau konnte nicht vollständig erstellt werden. Bitte versuche es später erneut.';
        if (str_contains($error?->getMessage() ?? '', 'Für KI-Trainingspläne brauchst du Trainer Pro')) {
            $message = $error->getMessage();
        }
        if (preg_match('/in (\d+) Sekunden/u', $error?->getMessage() ?? '', $match)) {
            $message = 'Das KI-Limit wurde erreicht. Bitte warte '.(int) ceil(((int) $match[1]) / 60).' Minuten, bevor du eine neue Vorschau anforderst.';
        }
        TrainingAiGeneration::whereKey($this->generationId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'error' => $message,
        ]);
    }
}
