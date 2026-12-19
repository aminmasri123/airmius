<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubNumberRange;
use App\Models\ClubNumberRangeDefault;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClubAutoAssignMemberNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_owner_can_toggle_auto_assign_member_number_and_non_admin_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);

        $this->actingAs($member)
            ->putJson("/api/v1/clubs/{$club->id}/metadata/settings", ['auto_assign_member_number' => true])
            ->assertForbidden();

        $this->actingAs($owner)
            ->getJson("/api/v1/clubs/{$club->id}/metadata")
            ->assertOk()
            ->assertJsonPath('data.auto_assign_member_number', false);

        $this->actingAs($owner)
            ->putJson("/api/v1/clubs/{$club->id}/metadata/settings", ['auto_assign_member_number' => true])
            ->assertOk()
            ->assertJsonPath('data.auto_assign_member_number', true);

        $this->assertTrue($club->fresh()->auto_assign_member_number);

        $this->actingAs($owner)
            ->getJson("/api/v1/clubs/{$club->id}/metadata")
            ->assertOk()
            ->assertJsonPath('data.auto_assign_member_number', true);
    }

    public function test_creating_external_member_auto_assigns_number_from_default_range_only_when_enabled(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id,
            'auto_assign_member_number' => false,
        ]);

        $range = ClubNumberRange::query()->create([
            'club_id' => $club->id,
            'scope' => 'member',
            'name' => 'Mitglieder',
            'prefix' => 'MIT-',
            'suffix' => '',
            'padding' => 4,
            'start_number' => 1,
            'next_number' => 1,
            'reset_policy' => 'never',
            'is_active' => true,
        ]);

        ClubNumberRangeDefault::query()->create([
            'club_id' => $club->id,
            'scope' => 'member',
            'club_number_range_id' => $range->id,
        ]);

        // Disabled: no automatic number
        $this->actingAs($owner)
            ->postJson("/api/v1/clubs/{$club->id}/members/invite", [
                'email' => 'disabled@example.test',
                'name' => 'Disabled Test',
                'send_invitation' => false,
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('club_external_members', [
            'club_id' => $club->id,
            'email' => 'disabled@example.test',
            'member_number' => null,
        ]);

        // Enable auto-assign
        $club->update(['auto_assign_member_number' => true]);

        // Enabled without manual number: gets MIT-0001
        $this->actingAs($owner)
            ->postJson("/api/v1/clubs/{$club->id}/members/invite", [
                'email' => 'auto@example.test',
                'name' => 'Auto Test',
                'send_invitation' => false,
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('club_external_members', [
            'club_id' => $club->id,
            'email' => 'auto@example.test',
            'member_number' => 'MIT-0001',
        ]);

        // Enabled WITH manual number: keeps manual number
        $this->actingAs($owner)
            ->postJson("/api/v1/clubs/{$club->id}/members/invite", [
                'email' => 'manual@example.test',
                'name' => 'Manual Test',
                'member_number' => 'CUSTOM-99',
                'send_invitation' => false,
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('club_external_members', [
            'club_id' => $club->id,
            'email' => 'manual@example.test',
            'member_number' => 'CUSTOM-99',
        ]);
    }
}
