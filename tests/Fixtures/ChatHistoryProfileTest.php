<?php

namespace Tests\Fixtures;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Optional local benchmark. Times include Laravel and serialization, excluding network and setup. */
class ChatHistoryProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_history_first_middle_last_and_incremental_reads(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        [$viewer, $owner, $reactor] = User::factory()->count(3)->create()->all();
        $chat = Conversation::create(['type' => 'group', 'owner_id' => $owner->id, 'name' => 'QA Austausch']);
        $chat->users()->attach([$viewer->id, $owner->id, $reactor->id]);
        $time = now()->startOfSecond();
        $firstId = ((int) DB::table('messages')->max('id')) + 1;
        for ($offset = 0; $offset < 10000; $offset += 100) {
            $messages = $reactions = [];
            for ($n = $offset; $n < $offset + 100; $n++) {
                $at = $time->copy()->subSeconds(10000 - $n);
                $messages[] = [
                    'id' => $firstId + $n, 'conversation_id' => $chat->id,
                    'sender_id' => $owner->id, 'message' => 'Training Nr. '.($n + 1).' · Rückmeldung zur letzten Einheit',
                    'status' => 'sent', 'created_at' => $at, 'updated_at' => $at,
                ];
                $reactions[] = [
                    'message_id' => $firstId + $n, 'user_id' => $reactor->id, 'reaction' => 'ok',
                    'created_at' => $at, 'updated_at' => $at,
                ];
            }
            DB::table('messages')->insert($messages);
            DB::table('message_reactions')->insert($reactions);
        }

        Sanctum::actingAs($viewer);
        $url = "/api/v1/chat/conversations/$chat->id/messages?";
        foreach ([
            'first' => ['per_page=50&page=1', 9999, 9950],
            'middle' => ['per_page=50&page=100', 5049, 5000],
            'last' => ['per_page=50&page=200', 49, 0],
            'recent' => ['after_id='.($firstId + 9949), 9950, 9999],
        ] as $label => [$query, $start, $end]) {
            $samples = $counts = $bytes = [];
            $this->getJson($url.$query)->assertOk();
            for ($i = 0; $i < 20; $i++) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $begin = hrtime(true);
                try {
                    $response = $this->getJson($url.$query);
                    $samples[] = (hrtime(true) - $begin) / 1e6;
                    $counts[] = count(DB::getQueryLog());
                    $bytes[] = strlen($response->getContent());
                } finally {
                    DB::disableQueryLog();
                }
                $rows = $response->assertOk()->json('data');
                $this->assertSame(range($firstId + $start, $firstId + $end), array_column($rows, 'id'));
                $this->assertSame(array_fill(0, 50, 'ok'), array_map(fn ($row) => $row['reactions'][0]['reaction'], $rows));
            }
            sort($samples);
            fprintf(STDERR, "sample %s p50=%.2f p95=%.2f max=%.2f ms queries<=%d bytes<=%d\n",
                $label, $samples[9], $samples[18], $samples[19], max($counts), max($bytes));
        }
    }
}
