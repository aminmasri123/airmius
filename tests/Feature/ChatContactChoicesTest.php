<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatContactChoicesTest extends TestCase
{
    use RefreshDatabase;

    private function contacts(User $viewer, int $count): array
    {
        $names = [];
        foreach (array_chunk(range(1, $count), 100) as $chunk) {
            $users = [];
            foreach ($chunk as $i) {
                $users[] = [
                    'name' => sprintf('Kontakt %05d', $i),
                    'email' => "contact-{$i}@example.test",
                    'password' => $viewer->password,
                ];
            }
            DB::table('users')->insert($users);
            $friends = DB::table('users')->whereIn('email', array_column($users, 'email'))->orderBy('id')->pluck('name', 'id');
            $rows = [];
            foreach ($friends as $id => $name) {
                $names[$id] = $name;
                $rows[] = ['user_id' => $viewer->id, 'friend_id' => $id];
                $rows[] = ['user_id' => $id, 'friend_id' => $viewer->id];
            }
            DB::table('friendships')->insert($rows);
        }

        return $names;
    }

    public function test_both_pickers_reach_all_contacts_without_disclosing_the_full_directory(): void
    {
        $viewer = User::factory()->create();
        $contacts = $this->contacts($viewer, 123);
        $ids = array_keys($contacts);
        $last = end($ids);
        User::query()->whereKey($last)->update(['name' => 'Zürich %_! 🏃']);
        User::query()->whereKey([$ids[24], $ids[25]])->update(['name' => 'Kontakt 00025']);
        User::factory()->create(['name' => 'Zürich %_! 🏃']);
        UserBlock::create(['user_id' => $viewer->id, 'blocked_user_id' => $ids[10]]);
        UserBlock::create(['user_id' => $ids[11], 'blocked_user_id' => $viewer->id]);
        $this->actingAs($viewer);
        foreach (['/friends', '/api/v1/friends'] as $path) {
            if (str_starts_with($path, '/api')) {
                Sanctum::actingAs($viewer);
            }
            $url = $path.'?choices=chat';
            $seen = [];
            for ($page = 1; $page <= 5; $page++) {
                $response = $this->getJson($url.'&page='.$page)->assertOk()
                    ->assertJsonPath('meta.total', 121)->assertJsonPath('meta.last_page', 5)
                    ->assertJsonPath('meta.current_page', $page)
                    ->assertJsonCount($page < 5 ? 25 : 21, 'data.friends');
                $this->assertSame(['friends'], array_keys($response->json('data')));
                $this->assertSame(['id', 'name'], array_keys($response->json('data.friends.0')));
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
                array_push($seen, ...array_column($response->json('data.friends'), 'id'));
            }
            $this->assertSame(array_values(array_diff($ids, [$ids[10], $ids[11]])), $seen);
            foreach (['%', '_', '!', 'Zürich', '🏃'] as $q) {
                $this->getJson($url.'&q='.rawurlencode($q))->assertOk()
                    ->assertJsonPath('meta.total', 1)->assertJsonPath('data.friends.0.id', $last);
            }
            $this->getJson($url.'&q='.str_repeat('x', 120))->assertOk()->assertJsonCount(0, 'data.friends');
            $this->getJson($url.'&q='.str_repeat('x', 121))->assertUnprocessable();
            $this->getJson($url.'&page=0')->assertUnprocessable();
            $this->getJson($path)->assertOk()->assertJsonStructure(['data' => ['receivedInvitations', 'sentInvitations', 'friends']]);
        }
    }

    public function test_only_group_managers_can_exclude_existing_members(): void
    {
        $viewer = User::factory()->create();
        [$member, $other] = array_keys($this->contacts($viewer, 2));
        $group = Conversation::create(['type' => 'group', 'owner_id' => $viewer->id, 'name' => 'Gruppe']);
        $group->users()->attach([$viewer->id, $member]);
        $query = '?choices=chat&conversation_id='.$group->id;
        $this->actingAs($viewer)->getJson('/friends'.$query)->assertOk()
            ->assertJsonCount(1, 'data.friends')->assertJsonPath('data.friends.0.id', $other);
        Sanctum::actingAs(User::findOrFail($member));
        $this->getJson('/api/v1/friends'.$query)->assertForbidden();
        $group->users()->updateExistingPivot($member, ['role' => Conversation::ROLE_MODERATOR]);
        $this->getJson('/api/v1/friends'.$query)->assertOk()->assertJsonCount(0, 'data.friends');
        Sanctum::actingAs(User::findOrFail($other));
        $this->getJson('/api/v1/friends'.$query)->assertForbidden();
    }

    public function test_large_directory_keeps_first_and_last_page_payload_and_query_count_bounded(): void
    {
        $viewer = User::factory()->create();
        $this->contacts($viewer, 1000);
        $this->actingAs($viewer);
        $iterations = getenv('QA_CHAT_METRICS') ? 21 : 3;
        foreach (['/friends', '/api/v1/friends'] as $path) {
            if (str_starts_with($path, '/api')) {
                Sanctum::actingAs($viewer);
            }
            $times = $counts = $bytes = $dbTimes = [];
            DB::enableQueryLog();
            for ($i = 0; $i < $iterations; $i++) {
                DB::flushQueryLog();
                $filter = ['&page=1', '&page=40', '&q=01000'][$i % 3];
                $start = hrtime(true);
                $response = $this->getJson($path.'?choices=chat'.$filter);
                $times[] = (hrtime(true) - $start) / 1e6;
                $counts[] = count(DB::getQueryLog());
                $dbTimes[] = array_sum(array_column(DB::getQueryLog(), 'time'));
                $bytes[] = strlen($response->getContent());
                $response->assertOk()->assertJsonCount($i % 3 === 2 ? 1 : 25, 'data.friends');
            }
            DB::disableQueryLog();
            $this->assertLessThanOrEqual(4096, max($bytes));
            $this->assertLessThanOrEqual(20, max($counts));
            if (getenv('QA_CHAT_METRICS')) {
                array_shift($times);
                sort($times);
                fprintf(STDERR, "\n%s %s p95 %.2f ms, DB max %.2f ms, %d queries, %d bytes\n",
                    $path === '/friends' ? 'web' : 'api', $path, $times[18], max($dbTimes), max($counts), max($bytes));
            }
        }
    }
}
