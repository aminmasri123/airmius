<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_select_and_clear_a_club_workspace(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $club->users()->attach($user->id, [
            'role' => 'member',
            'roles' => ['member'],
        ]);

        $this->actingAs($user)
            ->from(route('auth.workspaces.index'))
            ->post(route('auth.workspaces.club.select', $club))
            ->assertRedirect(route('auth.workspaces.index'))
            ->assertSessionHas('club_id', $club->id);

        $this->actingAs($user)
            ->withSession(['club_id' => $club->id])
            ->get(route('auth.workspaces.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspaceContext.current.id', $club->id)
                ->where('workspaceContext.current.name', $club->name)
                ->has('workspaceContext.clubs', 1));

        $this->actingAs($user)
            ->withSession(['club_id' => $club->id])
            ->from(route('auth.workspaces.index'))
            ->delete(route('auth.workspaces.club.clear'))
            ->assertRedirect(route('auth.workspaces.index'))
            ->assertSessionMissing('club_id');
    }

    public function test_switch_preserves_only_the_current_view_and_clears_previous_record_ids(): void
    {
        $user = User::factory()->create();
        $a = Club::factory()->create(['owner_id' => $user->id]);
        $b = Club::factory()->create(['owner_id' => $user->id]);
        $view = [
            'workspace_page' => 'club-cockpit',
            'club_id' => $a->id, 'task_id' => 999, 'team_id' => 444,
            'panel' => 'tasks', 'task_scope' => 'all',
            'tab' => ['users'], 'finance_view' => '/payments',
        ];

        $this->actingAs($user)
            ->withSession(['club_id' => $a->id])
            ->from(route('auth.club-cockpit.index', ['club_id' => $a->id, 'panel' => 'tasks']))
            ->post(route('auth.workspaces.club.select', $b), $view)
            ->assertRedirect(route('auth.club-cockpit.index', ['club_id' => $b->id, 'panel' => 'tasks']))
            ->assertSessionHas('club_id', $b->id);

        $this->delete(route('auth.workspaces.club.clear'), $view)
            ->assertRedirect(route('auth.club-cockpit.index', ['panel' => 'tasks']))
            ->assertSessionMissing('club_id');
    }

    public function test_unknown_workspace_destination_cannot_redirect_away_from_current_page(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $user->id]);

        $this->actingAs($user)
            ->from(route('auth.workspaces.index'))
            ->post(route('auth.workspaces.club.select', $club), ['workspace_page' => 'https://example.invalid'])
            ->assertRedirect(route('auth.workspaces.index'))
            ->assertSessionHas('club_id', $club->id);
    }

    public function test_user_cannot_select_an_unrelated_club_workspace(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);

        $this->actingAs($user)
            ->from(route('auth.workspaces.index'))
            ->post(route('auth.workspaces.club.select', $club))
            ->assertRedirect(route('auth.workspaces.index'))
            ->assertSessionMissing('club_id');
    }

    public function test_stale_workspace_is_removed_when_membership_access_disappears(): void
    {
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);

        $this->actingAs($user)
            ->withSession(['club_id' => $club->id])
            ->get(route('auth.workspaces.index'))
            ->assertOk()
            ->assertSessionMissing('club_id')
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspaceContext.current', null)
                ->has('workspaceContext.clubs', 0));
    }
}
