<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\SavedView;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stale_search_cannot_read_or_save_in_the_replacement_session(): void
    {
        $previous = User::factory()->create();
        $active = User::factory()->create();
        $stale = ['X-Airmius-Search-Actor' => (string) $previous->id];
        $current = ['X-Airmius-Search-Actor' => (string) $active->id];
        $views = route('auth.saved-views.index', ['workspace' => 'global_search']);
        $search = route('auth.search', ['q' => 'Training']);
        $entry = ['workspace' => 'global_search', 'name' => 'Entwurf', 'configuration' => ['query' => 'Training']];

        $this->actingAs($active)->postJson('/saved-views', $entry, $stale)
            ->assertConflict()->assertExactJson(['code' => 'search_actor_changed']);
        $this->assertSame(0, SavedView::count());
        $this->postJson('/saved-views', $entry, $current)->assertCreated();
        $this->getJson($search, $stale)->assertConflict()->assertJsonMissingPath('results');
        $this->getJson($views, $stale)->assertConflict()->assertJsonMissingPath('data');
        $this->getJson($search, $current)->assertOk()->assertJsonPath('meta.query', 'Training');
        $response = $this->getJson($views, $current)->assertOk()->assertJsonPath('data.0.name', 'Entwurf');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->getJson('/api/v1/saved-views?workspace=global_search')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($previous)->getJson($views, $stale)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_search_join_request_checks_the_actor_even_if_both_users_can_apply(): void
    {
        $club = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $previous = User::factory()->create();
        $active = User::factory()->create();
        foreach ([$previous, $active] as $member) {
            $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);
        }
        $join = route('auth.teams.join-requests.store', $team);
        $this->actingAs($active)->postJson($join, [], ['X-Airmius-Search-Actor' => (string) $previous->id])
            ->assertConflict();
        $this->assertSame(0, $team->joinRequests()->count());
        $this->post($join, [], ['X-Airmius-Search-Actor' => (string) $active->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$active->id], $team->joinRequests()->pluck('user_id')->all());
    }
}
