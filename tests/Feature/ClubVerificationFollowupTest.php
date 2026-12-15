<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubVerificationFollowupTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_review_requires_current_legal_rights_for_the_selected_club(): void
    {
        $owner = User::factory()->create();
        $editor = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create([
            'owner_id' => $owner->id, 'verification_status' => 'rejected',
            'official_club_number' => null, 'requested_official_club_number' => 'VR-OLD',
            'verification_notes' => 'Correct VR-OLD', 'is_official' => false,
        ]);
        $path = '/api/v1/clubs/'.$club->id;
        $club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $club->users()->attach($editor->id, [
            'membership_status' => 'active', 'role' => 'member',
            'permission_overrides' => [ClubPermissions::CLUB_LEGAL_EDIT => true],
        ]);

        foreach ([$owner, $editor] as $user) {
            Sanctum::actingAs($user);
            $this->getJson($path)->assertOk()
                ->assertJsonPath('data.can_edit_club_legal', true)
                ->assertJsonPath('data.profile.id', $club->id)
                ->assertJsonPath('data.profile.requested_official_club_number', 'VR-OLD')
                ->assertJsonPath('data.profile.verification_notes', 'Correct VR-OLD');
            $this->getJson('/api/v1/clubs?mine=1')->assertOk()
                ->assertJsonMissingPath('data.0.requested_official_club_number')
                ->assertJsonMissingPath('data.0.verification_notes');
        }

        $club->users()->updateExistingPivot($editor->id, [
            'permission_overrides' => [ClubPermissions::CLUB_LEGAL_EDIT => false, ClubPermissions::CLUB_PROFILE_EDIT => true],
        ]);
        foreach ([$editor, $member] as $user) {
            Sanctum::actingAs($user);
            $this->getJson($path)->assertOk()
                ->assertJsonPath('data.can_edit_club_legal', false)
                ->assertJsonMissingPath('data.profile.official_club_number')
                ->assertJsonMissingPath('data.profile.requested_official_club_number')
                ->assertJsonMissingPath('data.profile.verification_notes')
                ->assertDontSee('VR-OLD');
            $this->putJson($path, ['official_club_number' => 'VR-LEAK'])->assertForbidden();
        }

        Sanctum::actingAs($owner);
        $this->putJson($path, ['official_club_number' => 'VR-NEW', 'verification_status' => 'verified'])
            ->assertOk()->assertJsonPath('data.verification_status', 'pending_verification');
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.profile.requested_official_club_number', 'VR-NEW')
            ->assertJsonPath('data.profile.verification_notes', null)
            ->assertJsonPath('data.is_official', false)
            ->assertDontSee('VR-OLD');
    }
}
