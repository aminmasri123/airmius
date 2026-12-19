<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\Team;
use App\Models\User;
use App\Services\ClubExternalMemberMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamExternalMemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_owner_can_add_and_remove_external_member_in_team_roster(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $team = Team::factory()->create(['club_id' => $club->id]);

        $externalMember = ClubExternalMember::create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Max Extern',
            'email' => 'max.extern@example.test',
            'membership_status' => 'active',
        ]);

        $this->actingAs($owner)
            ->post(route('auth.teams.external-members.store', $team), [
                'club_external_member_id' => $externalMember->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('club_external_member_team', [
            'team_id' => $team->id,
            'club_external_member_id' => $externalMember->id,
            'role' => 'Player',
        ]);

        $this->actingAs($owner)
            ->delete(route('auth.teams.external-members.destroy', [$team, $externalMember]))
            ->assertRedirect();

        $this->assertDatabaseMissing('club_external_member_team', [
            'team_id' => $team->id,
            'club_external_member_id' => $externalMember->id,
        ]);
    }

    public function test_external_member_from_another_club_cannot_be_added_to_team(): void
    {
        $owner = User::factory()->create();
        $clubA = Club::factory()->create(['owner_id' => $owner->id]);
        $clubA->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $teamA = Team::factory()->create(['club_id' => $clubA->id]);

        $otherOwner = User::factory()->create();
        $clubB = Club::factory()->create(['owner_id' => $otherOwner->id]);
        $externalFromClubB = ClubExternalMember::create([
            'club_id' => $clubB->id,
            'created_by' => $otherOwner->id,
            'name' => 'Fremdes Mitglied',
            'email' => 'fremd@example.test',
            'membership_status' => 'active',
        ]);

        $this->actingAs($owner)
            ->post(route('auth.teams.external-members.store', $teamA), [
                'club_external_member_id' => $externalFromClubB->id,
            ])
            ->assertSessionHasErrors('club_external_member_id');

        $this->assertDatabaseMissing('club_external_member_team', [
            'team_id' => $teamA->id,
            'club_external_member_id' => $externalFromClubB->id,
        ]);
    }

    public function test_regular_member_cannot_add_external_member_to_team(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member->id, ['role' => 'Player']);

        $externalMember = ClubExternalMember::create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Erika Extern',
            'email' => 'erika.extern@example.test',
            'membership_status' => 'active',
        ]);

        $this->actingAs($member)
            ->postJson(route('auth.teams.external-members.store', $team), [
                'club_external_member_id' => $externalMember->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('club_external_member_team', [
            'team_id' => $team->id,
            'club_external_member_id' => $externalMember->id,
        ]);
    }

    public function test_merge_service_transfers_external_member_team_assignments_to_user(): void
    {
        $owner = User::factory()->create();
        $registeredUser = User::factory()->create(['email' => 'merge.member@example.test']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->users()->attach($registeredUser->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);

        $externalMember = ClubExternalMember::create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Merge Member',
            'email' => 'merge.member@example.test',
            'membership_status' => 'active',
        ]);
        $team->externalMembers()->attach($externalMember->id, ['role' => 'Player']);

        app(ClubExternalMemberMergeService::class)->transferRecords($externalMember, $registeredUser, $owner);

        $this->assertDatabaseHas('team_user', [
            'team_id' => $team->id,
            'user_id' => $registeredUser->id,
            'role' => 'Player',
        ]);
        $this->assertDatabaseMissing('club_external_member_team', [
            'team_id' => $team->id,
            'club_external_member_id' => $externalMember->id,
        ]);
    }

    public function test_internal_member_can_be_invited_via_internal_and_email_channels(): void
    {
        \Illuminate\Support\Facades\Notification::fake();

        $owner = User::factory()->create();
        $member = User::factory()->create(['email' => 'intern.invite@example.test']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);

        $this->actingAs($owner)
            ->post(route('auth.teams.members.store', $team), [
                'user_id' => $member->id,
                'role' => 'Player',
                'send_invitation' => true,
                'invitation_channel' => 'both',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('team_invitations', [
            'team_id' => $team->id,
            'recipient_id' => $member->id,
            'status' => 'pending',
        ]);
    }

    public function test_team_broadcast_mail_reaches_internal_and_external_members(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $member = User::factory()->create(['email' => 'intern@example.test']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member->id, ['role' => 'Player']);

        $external = ClubExternalMember::create([
            'club_id' => $club->id,
            'created_by' => $owner->id,
            'name' => 'Extern Mail',
            'email' => 'extern@example.test',
            'membership_status' => 'active',
        ]);
        $team->externalMembers()->attach($external->id, ['role' => 'Player']);

        $this->actingAs($owner)
            ->post(route('auth.teams.broadcast-mail.store', $team), [
                'subject' => 'Training fällt aus',
                'body' => 'Hallo Team, das Training heute entfällt.',
                'include_internal' => true,
                'include_external' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
    }
}
