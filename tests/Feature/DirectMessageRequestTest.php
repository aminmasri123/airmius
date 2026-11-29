<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DirectMessageRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_request_can_be_accepted_on_web_and_becomes_a_normal_chat(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create(['birth_date' => '1990-01-01'])->all();
        $id = $this->actingAs($sender)->postJson('/api/v1/chat/conversations', [
            'type' => 'direct', 'participant_ids' => [$recipient->id], 'message' => 'Hallo!',
        ])->assertCreated()->assertJsonPath('data.request_status', 'pending')->json('data.id');
        $this->assertDatabaseCount('message_receipts', 0);
        $this->assertDatabaseHas('notifications', ['user_id' => $recipient->id, 'type' => 'chat.request']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $sender->id, 'type' => 'chat.request']);
        $this->actingAs($recipient)->get(route('auth.conversations.index'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('notificationCenter.unread_count', 1)
                ->where('notificationCenter.latest.0.type', 'chat.request')
                ->where('notificationCenter.latest.0.data.conversation_id', $id));
        $this->actingAs($sender);
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Noch einmal'])->assertForbidden();
        $this->assertSame(1, $recipient->appNotifications()->where('type', 'chat.request')->count());
        $this->postJson("/api/v1/chat/conversations/$id/request", ['decision' => 'accepted'])->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson("/api/v1/chat/conversations/$id/request", ['decision' => 'accepted'])->assertForbidden();
        $this->actingAs($recipient)->getJson('/api/v1/chat/conversations?requests=1')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/chat/conversations?requests=0')->assertJsonCount(0, 'data')->assertJsonPath('meta.request_count', 1);
        $this->postJson("/api/v1/chat/conversations/$id/read")->assertOk();
        $this->assertDatabaseCount('message_receipts', 0);
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Vor Annahme'])->assertForbidden();
        $this->post(route('auth.chat.requests.update', $id), ['decision' => 'accepted'])->assertRedirect();
        $this->postJson("/api/v1/chat/conversations/$id/request", ['decision' => 'accepted'])->assertOk();
        $this->assertDatabaseCount('message_receipts', 1);
        $this->getJson('/api/v1/chat/conversations?requests=0')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Angenommen'])->assertCreated();
    }

    public function test_web_request_declined_in_app_cannot_be_recreated_or_spammed(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $payload = ['type' => 'direct', 'participant_ids' => [$recipient->id], 'message' => 'Anfrage'];
        $this->actingAs($sender)->post(route('auth.conversations.store'), $payload)->assertRedirect();
        $conversation = Conversation::firstOrFail();
        $this->assertSame('pending', $conversation->request_status);
        $this->actingAs($recipient)->postJson("/api/v1/chat/conversations/$conversation->id/request", ['decision' => 'declined'])->assertOk();
        $this->getJson('/api/v1/chat/conversations?requests=1')->assertJsonCount(0, 'data');
        $this->from(route('auth.conversations.show', $conversation->public_id))
            ->post(route('auth.chat.requests.update', $conversation->id), ['decision' => 'declined'])
            ->assertRedirect(route('auth.conversations.index'));
        $this->postJson("/api/v1/chat/conversations/$conversation->id/request", ['decision' => 'accepted'])->assertStatus(409);
        $this->actingAs($sender)->postJson(route('auth.conversations.store'), $payload)->assertForbidden();
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_friends_and_existing_chats_remain_normal_but_privacy_and_blocks_win(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $payload = ['type' => 'direct', 'participant_ids' => [$recipient->id], 'message' => 'Hallo'];
        $recipient->update(['direct_message_privacy' => 'friends']);
        $this->actingAs($sender)->postJson('/api/v1/chat/conversations', $payload)->assertForbidden();
        Friendship::create(['user_id' => $recipient->id, 'friend_id' => $sender->id]);
        $id = $this->postJson('/api/v1/chat/conversations', $payload)->assertCreated()->assertJsonPath('data.request_status', 'accepted')->json('data.id');
        $recipient->blockedUsers()->create(['blocked_user_id' => $sender->id]);
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Blockiert'])->assertForbidden();
    }

    public function test_pending_request_rejects_files_and_scheduling_and_delete_does_not_allow_second_message(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $this->actingAs($sender);
        $id = $this->postJson('/api/v1/chat/conversations', ['type' => 'direct', 'participant_ids' => [$recipient->id]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Datei', 'attachments' => [UploadedFile::fake()->create('test.pdf')]])->assertUnprocessable();
        $this->postJson('/api/v1/chat/conversations', ['type' => 'direct', 'participant_ids' => [$recipient->id], 'message' => 'Später', 'scheduled_at' => now()->addDay()->toIso8601String()])->assertForbidden();
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Einmal'])->assertCreated();
        $conversation = Conversation::findOrFail($id);
        $conversation->messages()->first()->delete();
        $this->postJson("/api/v1/chat/conversations/$id/messages", ['message' => 'Zweimal'])->assertForbidden();
    }

    public function test_accepting_a_request_respects_new_privacy_settings_and_blocks(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create()->all();
        $id = $this->actingAs($sender)->postJson('/api/v1/chat/conversations', [
            'type' => 'direct', 'participant_ids' => [$recipient->id], 'message' => 'Hallo',
        ])->assertCreated()->json('data.id');
        $recipient->update(['direct_message_privacy' => 'friends']);
        $this->actingAs($recipient)->postJson("/api/v1/chat/conversations/$id/request", ['decision' => 'accepted'])->assertForbidden();
        $recipient->update(['direct_message_privacy' => 'everyone']);
        $recipient->blockedUsers()->create(['blocked_user_id' => $sender->id]);
        $this->postJson("/api/v1/chat/conversations/$id/request", ['decision' => 'accepted'])->assertForbidden();
        $this->assertDatabaseHas('conversations', ['id' => $id, 'request_status' => 'pending']);
    }
}
