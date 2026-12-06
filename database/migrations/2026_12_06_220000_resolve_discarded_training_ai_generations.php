<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $queue = config('queue.connections.training_ai');
        $jobs = DB::connection($queue['connection'])->table($queue['table'])
            ->whereIn('queue', ['training-ai', 'training-ai-short', 'training-ai-long']);
        $cutoff = now()->subMinutes(3);

        // Older workers acknowledged stale deliveries without updating their generation.
        DB::table('training_ai_generations')->where('status', 'queued')
            ->where('updated_at', '<', $cutoff)->select('id')->chunkById(100, function ($records) use ($jobs, $cutoff) {
                foreach ($records as $record) {
                    if ((clone $jobs)->where('payload', 'like', '%'.$record->id.'%')->exists()) {
                        continue;
                    }

                    DB::table('training_ai_generations')->where('id', $record->id)
                        ->where('status', 'queued')->where('updated_at', '<', $cutoff)->update([
                            'status' => 'failed',
                            'error' => 'Dieser frühere Auftrag ist nicht mehr in der Warteschlange. Bitte starte die Erstellung erneut.',
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        // The discarded queue deliveries cannot be restored by a schema rollback.
    }
};
