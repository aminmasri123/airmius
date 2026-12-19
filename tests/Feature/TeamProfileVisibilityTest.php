<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Post;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamProfileVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_manager_can_update_description_and_visibility_and_outsiders_only_see_public_fields(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();

        $club = Club::create([
            'name' => 'SV Teststadt',
            'owner_id' => $owner->id,
            'sport_type' => 'football',
        ]);
        $club->users()->attach($owner->id, ['role' => 'owner', 'membership_status' => 'active']);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

        $team = Team::create([
            'club_id' => $club->id,
            'name' => 'U19 A-Jugend',
            'sport_type' => 'football',
        ]);
        $team->users()->attach($member->id, ['role' => 'player']);

        Post::create([
            'user_id' => $member->id,
            'club_id' => $club->id,
            'team_id' => $team->id,
            'content' => 'Oeffentlicher Teambeitrag',
            'visibility' => 'public',
            'moderation_status' => 'approved',
        ]);

        Post::create([
            'user_id' => $member->id,
            'club_id' => $club->id,
            'team_id' => $team->id,
            'content' => 'Interner Teambeitrag',
            'visibility' => 'team',
            'moderation_status' => 'approved',
        ]);

        // Default visibility is club-internal: outsider is denied.
        $this->actingAs($outsider)
            ->get(route('auth.teams.show', $team))
            ->assertForbidden();

        // Outsider cannot update the team.
        $this->actingAs($outsider)
            ->put(route('auth.teams.update', $team), [
                'name' => 'Manipuliert',
                'description' => 'Unberechtigt',
                'visibility' => Team::VISIBILITY_PUBLIC,
            ])
            ->assertForbidden();

        // Club owner updates description and enables public team card.
        $this->actingAs($owner)
            ->put(route('auth.teams.update', $team), [
                'name' => 'U19 Leistungs队',
                'sport_type' => 'football',
                'description' => 'Leistungsorientiertes Nachwuchsteam mit Fokus auf Technik.',
                'visibility' => Team::VISIBILITY_PUBLIC,
            ])
            ->assertRedirect();

        $team->refresh();
        $this->assertSame('U19 Leistungs队', $team->name);
        $this->assertSame('Leistungsorientiertes Nachwuchsteam mit Fokus auf Technik.', $team->description);
        $this->assertSame(Team::VISIBILITY_PUBLIC, $team->visibility);

        // Outsider can now view the public team card, without internal fields, members, or team posts.
        $this->actingAs($outsider)
            ->get(route('auth.teams.show', $team))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Teams/Profile')
                ->where('teamProfile.name', 'U19 Leistungs队')
                ->where('teamProfile.description', 'Leistungsorientiertes Nachwuchsteam mit Fokus auf Technik.')
                ->where('teamProfile.visibility', Team::VISIBILITY_PUBLIC)
                ->where('teamProfile.users_count', 1)
                ->where('teamProfile.events_count', null)
                ->where('teamProfile.files_count', null)
                ->where('teamProfile.attendance_stats', null)
                ->has('teamProfile.members', 0)
                ->has('posts', 1)
                ->where('posts.0.content', 'Oeffentlicher Teambeitrag')
                ->where('viewer.is_public_view', true)
                ->where('viewer.has_internal_access', false)
                ->where('viewer.can_manage', false)
                ->where('viewer.can_request_join', false)
            );

        // Internal-only team endpoints remain forbidden for outsiders even when team profile is public.
        $this->actingAs($outsider)
            ->get(route('auth.teams.attendance-stats', $team))
            ->assertForbidden();

        // Team member still sees the full internal view including members and internal posts.
        $this->actingAs($member)
            ->get(route('auth.teams.show', $team))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Teams/Profile')
                ->where('teamProfile.description', 'Leistungsorientiertes Nachwuchsteam mit Fokus auf Technik.')
                ->where('teamProfile.events_count', 0)
                ->where('teamProfile.files_count', 0)
                ->has('teamProfile.members', 1)
                ->has('posts', 2)
                ->where('viewer.is_public_view', false)
                ->where('viewer.has_internal_access', true)
                ->where('viewer.is_member', true)
            );
    }
}
