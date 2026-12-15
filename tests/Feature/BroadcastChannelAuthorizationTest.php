<?php

namespace Tests\Feature;

use App\Events\ChatConversationUpdated;
use App\Events\ChatTyping;
use App\Events\EventUpdated;
use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Team;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BroadcastChannelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_chat_rechecks_membership_for_each_delivery_after_a_member_leaves(): void
    {
        $owner = User::factory()->create();
        $reader = User::factory()->create();
        $chat = Conversation::create(['type' => 'group', 'owner_id' => $owner->id]);
        $chat->users()->attach([$owner->id, $reader->id]);
        $chat->load('users');
        $channel = Broadcast::getChannels()['chat.conversation.{conversation}.user.{userId}'];
        $this->assertTrue($channel($reader, $chat, $reader->id));
        $this->assertFalse($channel($owner, $chat, $reader->id));
        $typing = new ChatTyping($chat, $owner);
        $this->assertCount(2, $typing->broadcastOn());
        $chat->users()->detach($reader->id);
        $this->assertFalse($channel($reader, $chat, $reader->id));
        $this->assertSame(["private-chat.conversation.{$chat->id}.user.{$owner->id}"], array_map(
            static fn ($channel) => $channel->name, $typing->broadcastOn()
        ));
        $removal = new ChatConversationUpdated($chat, 'member.removed', [$reader->id]);
        $this->assertCount(2, $removal->broadcastOn());
        $this->assertSame([], $removal->broadcastWith());
    }

    public function test_calendar_refresh_signal_has_no_event_details(): void
    {
        $event = (new Event)->forceFill(['title' => 'Practice', 'notes' => 'Test notes', 'visibility' => 'public']);
        $signal = new EventUpdated($event, 'updated');
        $this->assertSame('events.public', $signal->broadcastOn()[0]->name);
        $this->assertSame([], $signal->broadcastWith());
    }

    public function test_event_channels_require_membership_or_the_matching_scoped_event_right(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $teamEditor = User::factory()->create();
        $legacyGlobalEditor = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $otherClub = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $otherTeam = Team::factory()->create(['club_id' => $otherClub->id]);

        $club->users()->attach([$member->id, $teamEditor->id], [
            'role' => 'member',
            'membership_status' => 'active',
        ]);
        $team->users()->attach($member->id, ['role' => 'Player']);
        $role = ClubRoleDefinition::query()->create([
            'club_id' => $club->id,
            'key' => 'realtime_event_editor',
            'name' => 'Termin-Echtzeitredaktion',
            'permissions' => [ClubPermissions::EVENTS_EDIT],
            'is_active' => true,
        ]);
        ClubRoleAssignment::query()->create([
            'club_id' => $club->id,
            'club_role_definition_id' => $role->id,
            'user_id' => $teamEditor->id,
            'scope_type' => 'team',
            'scope_id' => $team->id,
            'scope_key' => 'team:'.$team->id,
            'assigned_by' => $owner->id,
        ]);

        Permission::findOrCreate('event.update', 'web');
        Permission::findOrCreate('event.create', 'web');
        $legacyGlobalEditor->givePermissionTo(['event.update', 'event.create']);

        $channels = Broadcast::getChannels();
        $teamChannel = $channels['events.team.{team}'];
        $clubChannel = $channels['events.club.{club}'];

        $this->assertTrue($teamChannel($member, $team));
        $this->assertTrue($clubChannel($member, $club));
        $this->assertTrue($teamChannel($teamEditor, $team));
        $this->assertFalse($teamChannel($teamEditor, $otherTeam));
        $this->assertFalse($clubChannel($teamEditor, $otherClub));
        $this->assertFalse($teamChannel($legacyGlobalEditor, $team));
        $this->assertFalse($clubChannel($legacyGlobalEditor, $club));
    }

    public function test_user_status_channel_is_private_to_its_recipient(): void
    {
        $recipient = User::factory()->create();
        $stranger = User::factory()->create();
        $channel = Broadcast::getChannels()['users.status.{userId}'];

        $this->assertTrue($channel($recipient, $recipient->id));
        $this->assertFalse($channel($stranger, $recipient->id));
    }
}
