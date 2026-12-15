<?php

namespace Tests\Integration;

use App\Events\ChatConversationUpdated;
use App\Events\ChatTyping;
use App\Events\EventUpdated;
use App\Events\MessageDeleted;
use App\Events\MessageReactionUpdated;
use App\Events\MessageReceiptsUpdated;
use App\Events\MessageSent;
use App\Events\NotificationCreated;
use App\Events\UserStatusUpdated;
use App\Models\Club;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

// Launched by realtime-delivery.mjs with a local, disposable Reverb instance.
class RealtimeDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (getenv('AIRMIUS_QA_REALTIME') !== 'loopback' || getenv('DB_DATABASE') !== ':memory:') {
            $this->markTestSkipped('Run node tests/Integration/realtime-delivery.mjs');
        }
        parent::setUp();
    }

    public function test_private_channels_and_membership_changes_on_an_already_connected_socket(): void
    {
        $this->assertSame('reverb', config('broadcasting.default'));
        $this->assertSame('127.0.0.1', config('broadcasting.connections.reverb.options.host'));
        $socketId = getenv('AIRMIUS_QA_SOCKET');
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $stranger = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($reader->id, ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($reader->id, ['role' => 'Player']);
        $chat = Conversation::create(['type' => 'group', 'owner_id' => $owner->id, 'name' => 'Isolated group']);
        $chat->users()->attach([$owner->id, $reader->id]);
        $chat->load('users');
        $channel = "private-chat.conversation.{$chat->id}.user.{$reader->id}";
        $channels = [
            $channel,
            "private-events.team.{$team->id}",
            "private-events.club.{$club->id}",
            "private-chat.user.{$reader->id}",
            "private-notifications.user.{$reader->id}",
            "private-users.status.{$reader->id}",
        ];
        $this->assertCount(count($channels), Broadcast::getChannels());
        $auth = fn (User $actor, string $name) => $this->actingAs($actor)->postJson('/broadcasting/auth', [
            'socket_id' => $socketId, 'channel_name' => $name,
        ]);
        $auth($owner, $channel)->assertForbidden();
        $auth($reader, "private-chat.conversation.{$chat->id}")->assertForbidden();
        $subscriptions = [];
        foreach ($channels as $name) {
            $auth($stranger, $name)->assertForbidden();
            $subscriptions[$name] = $auth($reader, $name)->assertOk()->json('auth');
            $this->assertIsString($subscriptions[$name]);
        }
        $this->exchange(['subscribe' => $subscriptions]);

        $event = (new Event)->forceFill([
            'id' => 28, 'team_id' => $team->id, 'club_id' => $club->id,
            'visibility' => 'team', 'title' => 'Indoor practice', 'notes' => 'Internal instructions',
        ]);
        $this->publish($chat, $event, $owner, 'first');
        NotificationCreated::dispatch((new Notification)->forceFill([
            'id' => 17, 'user_id' => $reader->id, 'type' => 'message', 'data' => ['title' => 'Fixture'],
        ]));
        $this->exchange(['phase' => 'before']);

        $chat->users()->detach($reader->id);
        $team->users()->detach($reader->id);
        $club->users()->detach($reader->id);
        foreach (array_slice($channels, 0, 3) as $name) {
            $auth($reader, $name)->assertForbidden();
        }
        $this->publish($chat, $event, $owner, 'next');
        NotificationCreated::dispatch((new Notification)->forceFill([
            'id' => 18, 'user_id' => $stranger->id, 'type' => 'message', 'data' => ['title' => 'Private'],
        ]));
        // Ordered marker on the same connection confirms that it is still receiving.
        UserStatusUpdated::dispatch($reader);
        $this->exchange(['phase' => 'after']);
    }

    private function publish(Conversation $chat, Event $event, User $author, string $text): void
    {
        $message = Message::create([
            'conversation_id' => $chat->id, 'sender_id' => $author->id,
            'message' => $text, 'status' => 'sent',
        ]);
        ChatTyping::dispatch($chat, $author);
        MessageSent::dispatch($message);
        MessageReactionUpdated::dispatch($message);
        MessageReceiptsUpdated::dispatch($chat, [$message->id]);
        MessageDeleted::dispatch($message);
        ChatConversationUpdated::dispatch($chat, 'message.sent');
        EventUpdated::dispatch($event, 'updated');
        UserStatusUpdated::dispatch($author);
    }

    private function exchange(array $data): void
    {
        fwrite(STDOUT, "\nQA ".json_encode($data, JSON_THROW_ON_ERROR)."\n");
        $this->assertSame("ok\n", fgets(STDIN));
    }
}
