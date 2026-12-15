<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatReadModelTest extends TestCase
{
    use RefreshDatabase;

    private function group(): array
    {
        [$owner, $viewer, $peer] = User::factory()->count(3)->create()->all();
        $chat = Conversation::create(['type' => 'group', 'name' => 'Laufgruppe', 'owner_id' => $owner->id]);
        foreach ([$owner, $viewer, $peer] as $user) {
            $chat->users()->attach($user->id, [
                'role' => $user === $owner ? 'owner' : 'member',
                'joined_at' => now()->subDay(),
                'muted_until' => now()->addHour(),
                'mute_sort_at' => now(),
            ]);
        }
        $message = $chat->messages()->create(['sender_id' => $owner->id, 'message' => 'Hallo', 'status' => 'sent']);
        $message->reactions()->create(['user_id' => $peer->id, 'reaction' => 'like']);

        return [$chat, $viewer, $owner, $peer, $message];
    }

    private function assertChatUser(array $user, User $expected): void
    {
        $this->assertSame($expected->id, $user['id']);
        $this->assertSame($expected->name, $user['name']);
        $this->assertSame([], array_diff(array_keys($user), [
            'id', 'name', 'profile_photo_url', 'profile_photo_thumb', 'conversation_role', 'team_role',
        ]));
    }

    public function test_app_inbox_detail_and_updates_share_only_chat_identity(): void
    {
        [$chat, $viewer, $owner, $peer, $message] = $this->group();
        Sanctum::actingAs($viewer);
        $url = '/api/v1/chat/conversations';
        $list = $this->getJson($url.'?inbox_filter=all')->assertOk()->json('data.0');
        $detail = $this->getJson("$url/$chat->id")->assertOk()->json('data');
        foreach ([$list, $detail] as $item) {
            $this->assertChatUser($item['owner'], $owner);
            $this->assertNotEmpty($item['muted_until']);
            $this->assertSame('member', $item['viewer_role']);
            $member = collect($item['users'])->firstWhere('id', $owner->id);
            $this->assertChatUser($member, $owner);
            $this->assertSame('owner', $member['conversation_role']);
        }
        foreach ([
            $list['latest_message'],
            $this->getJson("$url/$chat->id/messages")->assertOk()->json('data.0'),
            $this->getJson("$url/$chat->id/messages?after_id=0")->assertOk()->json('data.0'),
            $this->getJson("/api/v1/chat/messages/$message->id")->assertOk()->json('data'),
        ] as $item) {
            $this->assertChatUser($item['sender'], $owner);
            $this->assertChatUser($item['reactions'][0]['user'], $peer);
        }
    }

    public function test_reaction_responses_restrict_other_participants_on_both_clients(): void
    {
        [$chat, $viewer, $owner, $peer, $message] = $this->group();
        $this->actingAs($viewer);
        foreach (["/api/v1/chat/messages/$message->id/reactions", route('auth.messages.reactions.store', $message)] as $url) {
            $rows = $this->postJson($url, ['reaction' => 'heart'])->assertOk()->json('reactions');
            $this->assertChatUser(collect($rows)->firstWhere('user_id', $peer->id)['user'], $peer);
        }
    }

    public function test_web_chat_shares_roles_but_keeps_preferences_and_invitation_addresses_private(): void
    {
        [$chat, $viewer, $owner] = $this->group();
        $guest = User::factory()->create();
        ConversationInvitation::create([
            'conversation_id' => $chat->id, 'inviter_id' => $owner->id, 'recipient_id' => $guest->id, 'status' => 'pending',
        ]);
        $props = $this->actingAs($viewer)->get(route('auth.conversations.show', $chat->public_id))
            ->assertOk()->viewData('page')['props'];
        foreach ([$props['conversations'][0], $props['selectedConversation']] as $item) {
            $users = collect($item['users'])->keyBy('id');
            $this->assertNotEmpty($users[$viewer->id]['pivot']['muted_until']);
            $this->assertSame(['role' => 'owner'], $users[$owner->id]['pivot']);
        }
        $this->assertStringNotContainsString($guest->email, json_encode($props['selectedConversation']));
        $invite = $this->actingAs($guest)->get(route('auth.conversations.index'))
            ->assertOk()->viewData('page')['props']['groupInvitations'][0];
        $this->assertSame($chat->name, $invite['conversation']['name']);
        $this->assertArrayNotHasKey('users', $invite['conversation']);
        $this->getJson('/api/v1/chat/conversation-invitations')->assertOk()->assertJsonPath('data.0.conversation.members_count', 3);
    }

    public function test_inbox_reuses_identity_but_preserves_per_group_permissions(): void
    {
        [$chat, $viewer, $owner] = $this->group();
        $chat->update(['posting_policy' => Conversation::POSTING_MANAGEMENT]);
        $other = Conversation::create([
            'type' => 'group', 'owner_id' => $viewer->id, 'name' => 'Schwimmen',
            'posting_policy' => Conversation::POSTING_MANAGEMENT,
        ]);
        $other->users()->attach([
            $viewer->id => ['role' => 'owner'],
            $owner->id => ['role' => 'member'],
        ]);
        Sanctum::actingAs($viewer);
        $items = collect($this->getJson('/api/v1/chat/conversations')->assertOk()->json('data'))->keyBy('id');
        foreach ([$chat->id => false, $other->id => true] as $id => $allowed) {
            $this->assertSame($allowed, $items[$id]['can_send_messages']);
            $this->assertSame($allowed, $items[$id]['permissions']['can_send_messages']);
            $this->assertSame($allowed ? 'member' : 'owner', collect($items[$id]['users'])->firstWhere('id', $owner->id)['conversation_role']);
        }
    }

    public function test_typing_ignores_self_and_former_members_in_web_and_app(): void
    {
        [$chat, $viewer, $owner, $peer] = $this->group();
        foreach ([$viewer, $owner, $peer] as $user) {
            $this->actingAs($user)->postJson("/api/v1/chat/conversations/$chat->id/typing", ['typing' => true])->assertOk();
        }
        $chat->users()->detach($peer->id);
        $expected = [$owner->only(['id', 'name'])];
        $props = $this->actingAs($viewer)->get(route('auth.conversations.show', $chat->public_id))
            ->assertOk()->viewData('page')['props'];
        $this->assertSame($expected, $props['typingUsers']);
        $url = "/api/v1/chat/conversations/$chat->id/messages?after_id=0";
        $this->getJson($url)->assertOk()->assertJsonPath('chat.typing_users', $expected);
        $this->travel(9)->seconds();
        $this->getJson($url)->assertOk()->assertJsonPath('chat.typing_users', []);
    }

    public function test_message_paging_is_stable_and_query_count_does_not_scale_with_reactions(): void
    {
        [$chat, $viewer, $owner, $peer, $message] = $this->group();
        $this->travelTo($message->created_at);
        for ($i = 1; $i < 50; $i++) {
            $last = $chat->messages()->create(['sender_id' => $owner->id, 'message' => 'Test '.$i, 'status' => 'sent']);
            $last->reactions()->create(['user_id' => $peer->id, 'reaction' => 'ok']);
        }
        Sanctum::actingAs($viewer);
        $url = "/api/v1/chat/conversations/$chat->id/messages";
        $this->getJson($url.'?per_page=1')->assertOk();
        $counts = [];
        foreach ([1, 50] as $size) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            try {
                $response = $this->getJson($url.'?per_page='.$size)->assertOk();
                $counts[$size] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
            if (getenv('AIRMIUS_QA_CHAT_PROFILE')) {
                fprintf(STDERR, "sample %d rows, %d queries, %d bytes, %.2f ms\n",
                    count($response->json('data')), $counts[$size], strlen($response->getContent()), (hrtime(true) - $start) / 1e6);
            }
            $response->assertJsonCount($size, 'data');
        }
        $this->assertLessThanOrEqual($counts[1] + 1, $counts[50]);
        $response->assertJsonPath('data.0.id', $last->id)->assertJsonPath('data.49.id', $message->id);
        $page = $this->getJson($url.'?per_page=25&page=2')->assertOk()->json('data');
        $this->assertSame(array_slice(array_column($response->json('data'), 'id'), 25), array_column($page, 'id'));
    }
}
