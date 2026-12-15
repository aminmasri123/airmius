<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationInvitation;
use App\Models\Message;
use App\Models\MessageHide;
use App\Models\MessageReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileChatMessageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_filter_counts_match_all_pages_and_count_chats_separately_from_messages(): void
    {
        [$viewer, $peer] = User::factory()->count(2)->create()->all();
        foreach (['event', 'direct', 'group', 'team', 'direct'] as $index => $type) {
            $chat = Conversation::create(['type' => $type]);
            $chat->users()->attach([$viewer->id, $peer->id]);
            if ($index === 0) {
                $event = $chat;
                foreach (['first', 'second'] as $body) {
                    $chat->messages()->create(['sender_id' => $peer->id, 'message' => $body, 'status' => 'sent'])
                        ->receipts()->create(['user_id' => $viewer->id]);
                }
            }
            if ($index === 4) {
                $chat->forceFill(['request_status' => 'pending', 'request_sender_id' => $peer->id])->save();
            }
        }
        $this->actingAs($viewer);
        $base = '/api/v1/chat/conversations?per_page=1&inbox_filter=';
        foreach (['all' => 4, 'requests' => 1, 'direct' => 1, 'group' => 1, 'team' => 1, 'event' => 1, 'unread' => 1] as $filter => $total) {
            $response = $this->getJson($base.$filter)->assertOk()
                ->assertJsonPath('meta.total', $total)
                ->assertJsonPath('meta.request_count', 1)
                ->assertJsonPath('meta.filter_counts.'.$filter, $total)
                ->assertJsonPath('meta.filter_counts.unread', 1)
                ->assertJsonPath('meta.filter_counts.all', 4)
                ->assertJsonPath('meta.unread_count', 2);
            if (in_array($filter, ['event', 'unread'], true)) {
                $response->assertJsonPath('data.0.id', $event->id);
            }
        }
        $this->getJson($base.'unknown')->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->getJson($base.'all')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.filter_counts.all', 0)->assertJsonPath('meta.filter_counts.requests', 0);
    }

    public function test_header_sidebar_and_mobile_only_count_visible_messages_even_before_the_chat_is_opened(): void
    {
        [$viewer, $peer] = User::factory()->count(2)->create()->all();
        $chat = Conversation::create(['type' => 'direct']);
        $chat->users()->attach([$viewer->id, $peer->id]);
        $chat->users()->updateExistingPivot($viewer->id, ['muted_until' => now()->addHour()]);
        $hiddenReceipts = [];
        foreach (['visible', 'hidden', 'removed', 'scheduled', 'deleted'] as $kind) {
            $message = $chat->messages()->create([
                'sender_id' => $peer->id,
                'message' => $kind,
                'status' => $kind === 'scheduled' ? 'scheduled' : 'sent',
            ]);
            $receipt = $message->receipts()->create(['user_id' => $viewer->id]);
            if ($kind === 'visible') {
                $visible = $message;
                continue;
            }
            $hiddenReceipts[] = $receipt;
            match ($kind) {
                'hidden' => MessageHide::create(['message_id' => $message->id, 'user_id' => $viewer->id]),
                'removed' => $message->update(['moderation_status' => 'removed']),
                'deleted' => $message->delete(),
                default => null,
            };
        }

        $this->actingAs($viewer);
        $this->get(route('auth.conversations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('unreadChatsCount', 1)
                ->where('conversations.0.unread_count', 1));
        $this->getJson('/api/v1/chat/conversations')->assertOk()
            ->assertJsonPath('data.0.latest_message.id', $visible->id)
            ->assertJsonPath('data.0.messages_count', 1)
            ->assertJsonPath('data.0.unread_messages_count', 1)
            ->assertJsonPath('meta.unread_count', 1);
        $this->getJson("/api/v1/chat/conversations/$chat->id")->assertOk()
            ->assertJsonPath('data.messages_count', 1);
        $this->postJson("/api/v1/chat/conversations/$chat->id/read", ['through_message_id' => $visible->id])
            ->assertOk()->assertJsonPath('data.read_count', 1);
        $this->get(route('auth.conversations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('unreadChatsCount', 0)
                ->where('conversations.0.unread_count', 0));
        foreach ($hiddenReceipts as $receipt) {
            $this->assertNull($receipt->fresh()->delivered_at);
            $this->assertNull($receipt->fresh()->read_at);
        }
    }

    public function test_hidden_activity_does_not_move_a_chat_above_a_newer_visible_message(): void
    {
        [$viewer, $peer, $other] = User::factory()->count(3)->create()->all();
        $older = Conversation::create(['type' => 'direct']);
        $older->users()->attach([$viewer->id, $peer->id]);
        $newer = Conversation::create(['type' => 'direct']);
        $newer->users()->attach([$viewer->id, $other->id]);
        foreach ([[$older, $peer, 30], [$newer, $other, 20], [$older, $peer, 10]] as [$chat, $sender, $minutes]) {
            $message = $chat->messages()->create(['sender_id' => $sender->id, 'message' => 'QA', 'status' => 'sent']);
            $message->forceFill(['created_at' => now()->subMinutes($minutes)])->save();
        }
        $this->actingAs($viewer);
        $this->deleteJson("/api/v1/chat/messages/$message->id/hide")->assertOk();
        $this->get(route('auth.conversations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('conversations.0.id', $newer->id));
        $this->getJson('/api/v1/chat/conversations?per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $newer->id);
    }

    public function test_web_and_mobile_only_confirm_messages_through_the_displayed_id(): void
    {
        [$viewer, $peer] = User::factory()->count(2)->create()->all();
        $chat = Conversation::create(['type' => 'direct']);
        $chat->users()->attach([$viewer->id, $peer->id]);
        $this->actingAs($viewer);

        foreach ([route('auth.messages.read'), "/api/v1/chat/conversations/$chat->id/read"] as $url) {
            $payload = ['conversation_id' => $chat->id];
            foreach (['shown', 'later'] as $name) {
                $message = Message::create(['conversation_id' => $chat->id, 'sender_id' => $peer->id, 'message' => $name, 'status' => 'sent']);
                $receipts[$name] = MessageReceipt::create(['message_id' => $message->id, 'user_id' => $viewer->id]);
                $alerts[$name] = $viewer->appNotifications()->create([
                    'type' => 'chat.message', 'read' => false,
                    'data' => $payload + ['message_id' => $message->id],
                ]);
            }
            $this->postJson($url, $payload + ['through_message_id' => $receipts['shown']->message_id])->assertOk();
            $this->assertNotNull($receipts['shown']->fresh()->read_at);
            $this->assertNull($receipts['later']->fresh()->read_at);
            $this->assertTrue($alerts['shown']->fresh()->read);
            $this->assertFalse($alerts['later']->fresh()->read);
            $this->postJson($url, $payload + ['through_message_id' => 0])->assertUnprocessable();
        }
    }

    public function test_incremental_poll_returns_only_new_visible_messages_and_checks_membership(): void
    {
        $viewer = User::factory()->create();
        $peer = User::factory()->create();
        $conversation = Conversation::create(['type' => 'direct']);
        $conversation->users()->attach([$viewer->id, $peer->id]);
        $old = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'message' => 'old', 'status' => 'sent']);
        $new = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'message' => 'new', 'status' => 'sent']);
        Message::create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'message' => 'future', 'status' => 'scheduled', 'scheduled_at' => now()->addHour()]);
        $hidden = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'message' => 'hidden', 'status' => 'sent']);
        MessageHide::create(['message_id' => $hidden->id, 'user_id' => $viewer->id]);
        $url = '/api/v1/chat/conversations/'.$conversation->id.'/messages';
        $this->actingAs($viewer)->getJson($url.'?after_id='.$old->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $new->id);
        $this->getJson($url.'?after_id='.$new->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?after_id=-1')->assertUnprocessable();
        $this->actingAs(User::factory()->create())->getJson($url.'?after_id=0')->assertForbidden();
    }

    public function test_direct_chat_can_be_cleared_for_one_participant_and_reappears_with_only_new_messages(): void
    {
        $viewer = User::factory()->create();
        $peer = User::factory()->create();
        $conversation = Conversation::create(['type' => 'direct']);
        $conversation->users()->attach([
            $viewer->id => ['joined_at' => now()->subMinute()],
            $peer->id => ['joined_at' => now()->subMinute()],
        ]);
        $oldMessage = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $peer->id,
            'message' => 'Alter Verlauf',
            'status' => 'sent',
        ]);

        $this->travel(1)->minutes();
        $this->actingAs($viewer)
            ->deleteJson('/api/v1/chat/conversations/'.$conversation->id.'/delete-for-me')
            ->assertOk();

        $this->getJson('/api/v1/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/chat/messages/'.$oldMessage->id)->assertNotFound();

        $this->actingAs($peer)
            ->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson('/api/v1/chat/conversations/'.$conversation->id.'/messages', [
            'message' => 'Neue Nachricht',
        ])->assertCreated();

        $this->actingAs($viewer)
            ->getJson('/api/v1/chat/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.latest_message.message', 'Neue Nachricht');
        $this->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message', 'Neue Nachricht');
        $this->travelBack();
    }

    public function test_group_chat_can_be_cleared_for_one_member_without_hiding_the_group(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $other->id]);
        $conversation->users()->attach([$member->id, $other->id], ['joined_at' => now()->subMinute()]);
        Message::create(['conversation_id' => $conversation->id, 'sender_id' => $other->id, 'message' => 'Gruppenverlauf', 'status' => 'sent']);

        $this->actingAs($member)
            ->deleteJson('/api/v1/chat/conversations/'.$conversation->id.'/clear')
            ->assertOk();

        $this->getJson('/api/v1/chat/conversations')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_group_and_its_messages_are_deleted_when_the_last_member_leaves_without_a_delete_flag(): void
    {
        $member = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $member->id]);
        $conversation->users()->attach($member->id, ['joined_at' => now()]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $member->id,
            'message' => 'Letzte Nachricht der Gruppe',
            'status' => 'sent',
        ]);

        $this->actingAs($member)
            ->deleteJson('/api/v1/chat/conversations/'.$conversation->id.'/leave')
            ->assertOk();

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
        $this->assertDatabaseMissing('conversation_users', [
            'conversation_id' => $conversation->id,
            'user_id' => $member->id,
        ]);
    }

    public function test_group_and_messages_remain_when_another_member_is_still_present(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $conversation->users()->attach([$owner->id, $member->id], ['joined_at' => now()]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'Nachricht bleibt für das verbleibende Mitglied',
            'status' => 'sent',
        ]);

        $this->actingAs($member)
            ->deleteJson('/api/v1/chat/conversations/'.$conversation->id.'/leave')
            ->assertOk();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseHas('messages', ['id' => $message->id]);
        $this->assertDatabaseHas('conversation_users', [
            'conversation_id' => $conversation->id,
            'user_id' => $owner->id,
        ]);
        $this->assertDatabaseMissing('conversation_users', [
            'conversation_id' => $conversation->id,
            'user_id' => $member->id,
        ]);
    }

    public function test_group_invitation_can_only_be_accepted_by_its_recipient_once(): void
    {
        $owner = User::factory()->create();
        $recipient = User::factory()->create();
        $outsider = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $conversation->users()->attach($owner->id, ['joined_at' => now()]);
        $invitation = ConversationInvitation::create([
            'conversation_id' => $conversation->id,
            'inviter_id' => $owner->id,
            'recipient_id' => $recipient->id,
            'status' => 'pending',
        ]);
        $base = '/api/v1/chat/conversation-invitations/'.$invitation->id;
        $this->actingAs($outsider)->postJson($base.'/accept')->assertForbidden();
        $this->postJson($base.'/decline')->assertForbidden();
        $this->assertSame('pending', $invitation->fresh()->status);
        $this->assertFalse($conversation->users()->whereKey($outsider->id)->exists());

        $this->actingAs($recipient)->postJson($base.'/accept')->assertOk();
        $this->assertSame('accepted', $invitation->fresh()->status);
        $joinedAt = $conversation->users()->findOrFail($recipient->id)->pivot->joined_at;
        $messageCount = Message::count();
        $this->travel(1)->minutes();
        $this->postJson($base.'/accept')->assertUnprocessable();
        $this->postJson($base.'/decline')->assertUnprocessable();
        $this->assertSame($joinedAt, $conversation->users()->findOrFail($recipient->id)->pivot->joined_at);
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertDatabaseCount('messages', $messageCount);
        $this->travelBack();
    }

    public function test_rejoining_a_group_does_not_mark_inaccessible_old_messages_as_read(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $conversation->users()->attach([$owner->id, $member->id], ['joined_at' => now()->subHour()]);
        $old = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'QA before rejoining',
            'status' => 'sent',
        ]);
        $receipt = MessageReceipt::create(['message_id' => $old->id, 'user_id' => $member->id]);
        $base = '/api/v1/chat/conversations/'.$conversation->id;
        $this->actingAs($owner)->deleteJson($base.'/members/'.$member->id)->assertOk();
        $this->travel(1)->minutes();
        $invitation = ConversationInvitation::create([
            'conversation_id' => $conversation->id,
            'inviter_id' => $owner->id,
            'recipient_id' => $member->id,
            'status' => 'pending',
        ]);
        $this->actingAs($member)
            ->postJson('/api/v1/chat/conversation-invitations/'.$invitation->id.'/accept')->assertOk();
        $this->getJson('/api/v1/chat/messages/'.$old->id)->assertForbidden();
        $new = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'QA after rejoining',
            'status' => 'sent',
        ]);
        $newReceipt = MessageReceipt::create(['message_id' => $new->id, 'user_id' => $member->id]);
        $this->getJson('/api/v1/chat/conversations')->assertOk()
            ->assertJsonPath('data.0.unread_messages_count', 1);
        $this->postJson($base.'/read')->assertOk()
            ->assertJsonPath('data.read_message_ids', [$new->id])
            ->assertJsonPath('data.read_count', 1);
        $this->assertNull($receipt->fresh()->read_at);
        $this->postJson(route('auth.messages.read'), ['conversation_id' => $conversation->id])->assertOk();
        $this->assertNull($receipt->fresh()->read_at);
        $this->assertNull($receipt->fresh()->delivered_at);
        $this->assertNotNull($newReceipt->fresh()->read_at);
        $this->postJson($base.'/read')->assertOk()->assertJsonPath('data.read_count', 0);
        $this->getJson('/api/v1/chat/conversations')->assertOk()
            ->assertJsonPath('data.0.unread_messages_count', 0);
        $this->get(route('auth.conversations.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('conversations.0.unread_count', 0));
        $this->assertNull($receipt->fresh()->delivered_at);
        $this->travelBack();
    }

    public function test_new_group_members_cannot_list_messages_from_before_joining(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $conversation->users()->attach($owner->id, ['joined_at' => now()->subHour()]);
        $conversation->users()->attach($member->id, ['joined_at' => now()->subMinutes(5)]);
        $old = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'QA confidential history',
            'status' => 'sent',
        ]);
        $old->forceFill(['created_at' => now()->subMinutes(10)])->save();
        $visible = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'QA visible after joining',
            'status' => 'sent',
        ]);

        $this->actingAs($member);
        $this->getJson('/api/v1/chat/messages/'.$old->id)->assertForbidden();
        $this->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
        $this->actingAs($owner)
            ->getJson('/api/v1/chat/conversations/'.$conversation->id.'/messages')
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_outsiders_and_removed_members_cannot_access_or_mutate_group_messages(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $conversation = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $conversation->users()->attach([$owner->id, $member->id], ['joined_at' => now()->subMinute()]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $owner->id,
            'message' => 'QA private group message',
            'status' => 'sent',
        ]);
        $receipt = MessageReceipt::create(['message_id' => $message->id, 'user_id' => $member->id]);
        $base = '/api/v1/chat/conversations/'.$conversation->id;
        $messagePath = '/api/v1/chat/messages/'.$message->id;

        $this->actingAs($member)->getJson($messagePath)->assertOk();
        $this->actingAs($owner)->deleteJson($base.'/members/'.$member->id)->assertOk();
        $messageCountAfterRemoval = Message::count();

        foreach ([$outsider, $member] as $deniedUser) {
            $this->actingAs($deniedUser);
            $this->getJson($base)->assertNotFound();
            $this->getJson($base.'/messages')->assertForbidden();
            $this->getJson($messagePath)->assertForbidden();
            $this->postJson($base.'/messages', ['message' => 'Forbidden message'])->assertForbidden();
            $this->postJson($base.'/read')->assertForbidden();
            $this->postJson($base.'/typing', ['is_typing' => true])->assertForbidden();
            $this->postJson($messagePath.'/reactions', ['reaction' => 'like'])->assertForbidden();
            $this->deleteJson($messagePath.'/hide')->assertForbidden();
            $this->deleteJson($messagePath)->assertForbidden();
            $this->getJson('/api/v1/chat/conversations')->assertOk()->assertJsonCount(0, 'data');
        }

        $this->assertNull($receipt->fresh()->read_at);
        $this->assertSame('QA private group message', $message->fresh()->message);
        $this->assertDatabaseCount('messages', $messageCountAfterRemoval);
        $this->assertDatabaseCount('message_hides', 0);
        $this->assertDatabaseCount('message_reactions', 0);
        $this->actingAs($owner)->getJson($messagePath)->assertOk();
    }

    public function test_participant_can_open_a_message_deep_link_but_an_outsider_cannot(): void
    {
        $participant = User::factory()->create();
        $sender = User::factory()->create();
        $outsider = User::factory()->create();
        $conversation = Conversation::create(['type' => 'direct']);
        $conversation->users()->attach([
            $participant->id => ['joined_at' => now()],
            $sender->id => ['joined_at' => now()],
        ]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id,
            'message' => 'Direkte Nachricht für den Deep-Link.',
            'status' => 'sent',
        ]);

        $this->actingAs($participant)
            ->getJson('/api/v1/chat/messages/'.$message->id)
            ->assertOk()
            ->assertJsonPath('data.id', $message->id)
            ->assertJsonPath('data.conversation_id', $conversation->id)
            ->assertJsonPath('data.message', 'Direkte Nachricht für den Deep-Link.');

        $this->actingAs($outsider)
            ->getJson('/api/v1/chat/messages/'.$message->id)
            ->assertForbidden();
    }

    public function test_hidden_message_deep_link_returns_not_found_for_the_hiding_participant(): void
    {
        $participant = User::factory()->create();
        $sender = User::factory()->create();
        $conversation = Conversation::create(['type' => 'direct']);
        $conversation->users()->attach([
            $participant->id => ['joined_at' => now()],
            $sender->id => ['joined_at' => now()],
        ]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id,
            'message' => 'Nur für mich verborgen.',
            'status' => 'sent',
        ]);
        MessageHide::create([
            'message_id' => $message->id,
            'user_id' => $participant->id,
        ]);

        $this->actingAs($participant)
            ->getJson('/api/v1/chat/messages/'.$message->id)
            ->assertNotFound();
    }
}
