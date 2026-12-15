<?php

namespace Tests\Feature;

use App\Events\MessageSent;
use App\Models\Club;
use App\Models\Conversation;
use App\Models\File;
use App\Models\Message;
use App\Models\Team;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatScheduledDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function plan(string $type = 'direct'): array
    {
        [$author, $peer, $other] = User::factory()->count(3)->create(['birth_date' => '1990-01-01']);
        $chat = Conversation::create(['type' => $type, 'owner_id' => $peer->id]);
        $chat->users()->attach([$author->id, $peer->id]);
        $planned = app(ChatService::class)->scheduleMessage($author, $chat, 'Private Planung', now()->addHour());

        return [$author, $peer, $other, $chat, $planned];
    }

    private function paths(Message $message): array
    {
        return ["/messages/$message->id/send-now", "/api/v1/chat/messages/$message->id/send-now"];
    }

    public function test_both_routes_release_only_the_authors_message_once(): void
    {
        Event::fake([MessageSent::class]);
        foreach ([0, 1] as $i) {
            [$author, $peer, $other, $chat, $draft] = $this->plan();
            $url = $this->paths($draft)[$i];
            foreach ([$peer, $other] as $actor) {
                $this->actingAs($actor)->postJson($url)->assertForbidden();
            }
            $this->actingAs($author)->getJson("/api/v1/chat/conversations/$chat->id/messages")
                ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('chat.scheduled_messages.0.id', $draft->id);
            $result = $this->postJson($url)->assertCreated();
            $result->assertJsonPath(($i ? 'data' : 'message').'.id', $draft->id);
            $this->postJson($url)->assertUnprocessable();
            $this->postJson($this->paths($draft)[1 - $i])->assertUnprocessable();
            $this->travel(2)->hours();
            $this->assertSame(0, app(ChatService::class)->publishScheduledMessages());
            $this->assertSame('sent', $draft->refresh()->status);
            $this->assertSame($peer->id, $draft->receipts()->sole()->user_id);
            $this->actingAs($peer)->getJson("/api/v1/chat/messages/$draft->id")->assertOk()
                ->assertJsonPath('data.message', 'Private Planung');
        }
        Event::assertDispatchedTimes(MessageSent::class, 2);
    }

    public function test_web_and_app_can_create_and_cancel_each_others_plans_as_the_same_author(): void
    {
        Event::fake([MessageSent::class]);
        [$author, $peer] = User::factory()->count(2)->create(['birth_date' => '1990-01-01']);
        $chat = Conversation::create(['type' => 'direct']);
        $chat->users()->attach([$author->id, $peer->id]);
        $this->actingAs($author);
        $payload = [
            'type' => 'direct', 'participant_ids' => [$peer->id], 'message' => 'Probe für Dienstag',
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ];
        foreach (['/conversations' => '/api/v1/chat/messages/', '/api/v1/chat/conversations' => '/messages/'] as $create => $cancel) {
            $response = $this->postJson($create, $payload);
            $create === '/conversations' ? $response->assertRedirect() : $response->assertCreated();
            $draft = $chat->messages()->sole();
            $this->assertSame('scheduled', $draft->status);
            $this->assertSame(0, $draft->receipts()->count());
            $this->deleteJson($cancel.$draft->id.'?scheduled_only=1')->assertOk();
            $this->postJson($this->paths($draft)[0])->assertNotFound();
            $this->assertSame(0, $chat->messages()->count());
        }
        $this->travel(2)->hours();
        $this->assertSame(0, app(ChatService::class)->publishScheduledMessages());
        Event::assertNotDispatched(MessageSent::class);
    }

    public function test_overdue_plan_is_published_once_even_with_a_newer_message_and_existing_references(): void
    {
        [$author, $peer, , $chat, $draft] = $this->plan();
        Event::fake([MessageSent::class]);
        $file = File::create([
            'user_id' => $author->id, 'display_name' => 'Beispiel.txt',
            'path' => 'users/'.$author->id.'/chat/qa.txt', 'type' => 'text/plain', 'size' => 8,
        ]);
        $draft->attachments()->create(['file_id' => $file->id]);
        $report = $draft->reports()->create(['reporter_id' => $author->id, 'reason' => 'other']);
        $flag = $draft->moderationFlags()->create(['user_id' => $author->id, 'severity' => 'low']);
        $draft->hides()->create(['user_id' => $author->id]);
        $draft->reactions()->create(['user_id' => $author->id, 'reaction' => 'like']);
        $later = $chat->messages()->create(['sender_id' => $peer->id, 'message' => 'Bereits versendet', 'status' => 'sent']);
        $this->travel(2)->hours();
        $this->assertSame(1, app(ChatService::class)->publishScheduledMessages());
        $this->assertSame(0, app(ChatService::class)->publishScheduledMessages());
        $published = $chat->messages()->where('sender_id', $author->id)->sole();
        $this->assertGreaterThan($later->id, $published->id);
        $this->assertSame($author->id, $published->hides()->sole()->user_id);
        $this->assertSame($author->id, $published->reactions()->sole()->user_id);
        $this->assertSame($file->id, $published->attachments()->sole()->file_id);
        $this->assertSame($report->id, $published->reports()->sole()->id);
        $this->assertSame($flag->id, $published->moderationFlags()->sole()->id);
        $this->assertSame($peer->id, $published->receipts()->sole()->user_id);
        foreach ($this->paths($draft) as $path) {
            $this->actingAs($author)->postJson($path)->assertNotFound();
        }
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    public function test_plans_are_private_until_sent_even_at_a_message_link(): void
    {
        [$author, $peer, , $chat, $draft] = $this->plan();
        $this->actingAs($author)->get("/conversations/$chat->public_id")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('selectedConversation.scheduled_messages.0.id', $draft->id));
        $this->actingAs($peer)->get("/conversations/$chat->public_id")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('selectedConversation.scheduled_messages', 0));
        $this->getJson("/api/v1/chat/conversations/$chat->id/messages")
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(0, 'chat.scheduled_messages');
        $this->getJson("/api/v1/chat/messages/$draft->id")->assertNotFound()->assertDontSee('Private Planung');
        foreach (['/messages/', '/api/v1/chat/messages/'] as $base) {
            $this->postJson($base.$draft->id.'/reactions', ['reaction' => 'like'])->assertNotFound();
        }
        $this->assertSame(0, $draft->reactions()->count());
    }

    public function test_block_and_posting_restrictions_apply_to_manual_and_timed_delivery(): void
    {
        Event::fake([MessageSent::class]);
        foreach (['block', 'posting', 'leave', 'rejoin'] as $case) {
            [$author, $peer, , $chat, $draft] = $this->plan($case === 'block' ? 'direct' : 'group');
            match ($case) {
                'block' => $peer->blockedUsers()->create(['blocked_user_id' => $author->id]),
                'posting' => $chat->update(['posting_policy' => Conversation::POSTING_MANAGEMENT]),
                'leave' => $chat->users()->detach($author->id),
                'rejoin' => $chat->users()->updateExistingPivot($author->id, ['joined_at' => now()->addMinute()]),
            };
            $this->actingAs($author);
            foreach ($this->paths($draft) as $path) {
                $this->postJson($path)->assertForbidden();
            }
            if ($case === 'rejoin') {
                $this->get("/conversations/$chat->public_id")->assertOk()
                    ->assertInertia(fn (Assert $page) => $page->has('selectedConversation.scheduled_messages', 0));
                $this->getJson("/api/v1/chat/conversations/$chat->id/messages")
                    ->assertOk()->assertJsonCount(0, 'chat.scheduled_messages');
            }
            $this->travel(2)->hours();
            $this->assertSame(0, app(ChatService::class)->publishScheduledMessages());
            $this->assertFalse($draft->receipts()->exists());
            $this->assertSame('scheduled', $draft->refresh()->status);
        }
        Event::assertNotDispatched(MessageSent::class);
    }

    public function test_scheduler_rechecks_permissions_even_without_a_manual_attempt(): void
    {
        [$author, $peer, , , $blocked] = $this->plan();
        $peer->blockedUsers()->create(['blocked_user_id' => $author->id]);
        [, $allowedPeer, , , $allowed] = $this->plan();
        $this->travel(2)->hours();
        $this->assertSame(1, app(ChatService::class)->publishScheduledMessages(1));
        $this->assertSame('scheduled', $blocked->refresh()->status);
        $this->assertSame($allowedPeer->id, $allowed->receipts()->sole()->user_id);
        $this->assertSame(0, app(ChatService::class)->publishScheduledMessages());
    }

    public function test_late_publication_reaches_the_delta_and_survives_a_stale_cancellation(): void
    {
        [$author, $peer, , $chat, $draft] = $this->plan();
        $later = Message::create(['conversation_id' => $chat->id, 'sender_id' => $peer->id, 'message' => 'Erster Versand', 'status' => 'sent']);
        $this->actingAs($peer)->deleteJson("/api/v1/chat/conversations/$chat->id/clear")->assertSuccessful();
        $published = $this->actingAs($author)->postJson($this->paths($draft)[1])->assertCreated()->json('data.id');
        $this->actingAs($peer)->getJson("/api/v1/chat/conversations/$chat->id/messages?after_id=$later->id")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $published)
            ->assertJsonPath('data.0.message', 'Private Planung');
        $this->actingAs($author);
        foreach (['/messages/', '/api/v1/chat/messages/'] as $base) {
            $this->deleteJson($base.$published.'?scheduled_only=1')->assertUnprocessable();
        }
        $this->assertSame($peer->id, $chat->messages()->where('sender_id', $author->id)->sole()->receipts()->sole()->user_id);
    }

    public function test_history_clear_preserves_author_control_of_unsent_plans(): void
    {
        [$author, $peer, , $chat, $draft] = $this->plan();
        $this->actingAs($author)->deleteJson("/api/v1/chat/conversations/$chat->id/clear")->assertSuccessful();
        $this->postJson($this->paths($draft)[1])->assertCreated();
        $this->assertSame($peer->id, $draft->receipts()->sole()->user_id);
    }

    public function test_regular_broadcast_auth_signs_only_current_memberships_for_all_http_methods(): void
    {
        [$author, $peer, $outsider, $chat] = $this->plan('group');
        $club = Club::factory()->create(['owner_id' => $author->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($peer->id, ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($peer->id, ['role' => 'Player']);
        $channels = [
            "private-chat.conversation.$chat->id.user.$peer->id", "private-events.team.$team->id",
            "private-events.club.$club->id", "private-chat.user.$peer->id",
            "private-notifications.user.$peer->id", "private-users.status.$peer->id",
        ];
        // Only sign local requests. No event is published through this test driver.
        $registered = Broadcast::getChannels();
        $this->assertCount(count($channels), $registered);
        config(['broadcasting.connections.qa_chat' => [
            'driver' => 'reverb', 'key' => 'local-key', 'secret' => 'local-secret', 'app_id' => 'qa',
            'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ]]);
        Broadcast::setDefaultDriver('qa_chat');
        foreach ($registered as $name => $callback) {
            Broadcast::channel($name, $callback);
        }
        $auth = function ($actor, $method, $channel) {
            $payload = ['socket_id' => '123.456', 'channel_name' => $channel];
            $this->actingAs($actor);
            return $method === 'POST'
                ? $this->postJson('/broadcasting/auth', $payload)
                : $this->json($method, '/broadcasting/auth?'.http_build_query($payload));
        };
        foreach (['POST', 'GET', 'HEAD'] as $method) {
            foreach ($channels as $name) {
                $auth($outsider, $method, $name)->assertForbidden();
                $response = $auth($peer, $method, $name)->assertOk();
                if ($method !== 'HEAD') {
                    $response->assertJsonPath('auth', 'local-key:'.hash_hmac('sha256', '123.456:'.$name, 'local-secret'));
                }
            }
        }
        $chat->users()->detach($peer->id);
        $team->users()->detach($peer->id);
        $club->users()->updateExistingPivot($peer->id, ['membership_status' => 'inactive']);
        foreach (array_slice($channels, 0, 3) as $channel) {
            foreach (['POST', 'GET', 'HEAD'] as $method) {
                $auth($peer, $method, $channel)->assertForbidden();
            }
        }
    }
}
