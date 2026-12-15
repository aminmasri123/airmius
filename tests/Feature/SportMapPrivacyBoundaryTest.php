<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\SportRoute;
use App\Models\Team;
use App\Models\TrainingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SportMapPrivacyBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function shared(): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($owner->id, ['role' => 'Coach']);
        $team->users()->attach($member->id, ['role' => 'Player']);
        $route = SportRoute::create([
            'user_id' => $owner->id, 'title' => 'Privater Startpunkt', 'visibility' => 'private',
            'status' => 'planned', 'sport_type' => 'running', 'distance_meters' => 1300,
            'waypoints' => [['latitude' => 50.1, 'longitude' => 9.1], ['latitude' => 50.11, 'longitude' => 9.11]],
            'route_geometry' => ['type' => 'LineString', 'coordinates' => [[9.1, 50.1], [9.106, 50.103], [9.11, 50.11]]],
            'metrics' => ['routing_provider' => 'gpx', 'route_intelligence' => ['test' => 7]],
        ]);

        return [$owner, $member, $team, $route];
    }

    public function test_team_location_isolation_across_clubs_and_after_leaving_the_team(): void
    {
        [$owner, $member, $team, $route] = $this->shared();
        [$foreignCoach, $otherMember, $foreignTeam] = $this->shared();
        $path = "/api/v1/sport-routes/{$route->id}";
        $this->actingAs($owner)->patchJson($path, ['visibility' => 'team', 'team_id' => $foreignTeam->id])
            ->assertForbidden();
        $this->patchJson($path, ['visibility' => 'team', 'team_id' => $team->id])
            ->assertOk()->assertJsonPath('data.team_id', $team->id);
        $placeId = $this->postJson('/api/v1/sport-places', [
            'name' => 'Teampunkt', 'type' => 'running_track', 'latitude' => 50, 'longitude' => 9,
            'address' => 'Testweg 3', 'postal_code' => '12345', 'city' => 'Teststadt', 'country_code' => 'DE',
            'visibility' => 'team', 'team_id' => $team->id,
        ])->assertCreated()->json('data.id');
        $place = "/api/v1/sport-places/{$placeId}";
        $this->actingAs($member)->getJson($path)->assertOk()->assertJsonPath('data.can_edit', false);
        $this->getJson($place)->assertOk();
        $this->patchJson($path, ['title' => 'Gesperrt'])->assertForbidden();
        $this->patchJson($place, ['name' => 'Gesperrt'])->assertForbidden();
        $team->users()->detach($member->id);
        foreach ([$foreignCoach, $otherMember, $member] as $stranger) {
            $this->actingAs($stranger)->getJson($path)->assertNotFound();
            $this->postJson($path.'/duplicate')->assertNotFound();
            $this->getJson($place)->assertNotFound();
            $this->get("/sport-map?route_id={$route->id}")->assertInertia(fn (Assert $page) => $page
                ->where('selectedRouteId', null)->has('places', 0));
        }
    }

    public function test_private_route_is_not_released_through_draft_or_withdrawn_training_plans(): void
    {
        [$owner, $member, $team, $route] = $this->shared();
        $plan = TrainingPlan::create([
            'created_by' => $owner->id, 'team_id' => $team->id,
            'title' => 'Privater Entwurf', 'cadence' => 'weekly', 'status' => 'draft', 'share_permission' => 'read',
        ]);
        $plan->assignments()->create(['user_id' => $member->id, 'permission' => 'read']);
        $plan->items()->create(['title' => 'Lauf', 'sport_route_id' => $route->id]);
        $path = "/api/v1/sport-routes/{$route->id}";
        $this->actingAs($member)->getJson($path)->assertNotFound();
        $this->get("/sport-map?route_id={$route->id}")->assertInertia(fn (Assert $page) => $page
            ->where('selectedRouteId', null)->has('routes', 0));
        $plan->update(['status' => 'published']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.route_geometry.type', 'LineString');
        $plan->update(['status' => 'draft']);
        $this->getJson($path)->assertNotFound();
        $this->postJson($path.'/duplicate')->assertNotFound();
        $this->actingAs($owner)->getJson($path)->assertOk();
    }

    public function test_unlinking_event_hides_revoked_route_from_own_track_without_losing_recording(): void
    {
        [$owner, $member, $team, $route] = $this->shared();
        $event = Event::create([
            'user_id' => $owner->id, 'team_id' => $team->id, 'sport_route_id' => $route->id,
            'type' => 'training', 'visibility' => 'private', 'status' => 'scheduled', 'title' => 'Teamtraining',
            'start_time' => now()->addDay(),
        ]);
        $track = $this->actingAs($member)->postJson('/api/v1/sport-tracks', [
            'title' => 'Eigene Aufzeichnung', 'sport_route_id' => $route->id, 'status' => 'completed',
            'sport_type' => 'running', 'track_points' => $route->waypoints,
        ])->assertCreated()->assertJsonPath('data.route.title', $route->title);
        $event->update(['sport_route_id' => null]);
        $this->getJson("/api/v1/sport-routes/{$route->id}")->assertNotFound();
        $this->getJson('/api/v1/sport-tracks')->assertOk()
            ->assertJsonPath('data.0.route', null)->assertJsonPath('data.0.sport_route_id', null)
            ->assertJsonCount(2, 'data.0.track_points');
        $this->get('/sport-map')->assertInertia(fn (Assert $page) => $page
            ->where('tracks.0.route', null)->where('tracks.0.sport_route_id', null));
        $trackId = $track->json('data.id');
        $this->patchJson("/api/v1/sport-tracks/{$trackId}", ['sport_route_id' => $route->id])->assertNotFound();
        $this->patchJson("/api/v1/sport-tracks/{$trackId}", ['title' => 'Bearbeitet'])
            ->assertOk()->assertJsonPath('data.route', null)->assertJsonPath('data.sport_route_id', null)
            ->assertJsonPath('data.title', 'Bearbeitet')->assertJsonCount(2, 'data.track_points');
    }

    public function test_metadata_edit_preserves_gpx_path_without_rerouting(): void
    {
        Http::preventStrayRequests();
        [$owner, $member, $team, $route] = $this->shared();
        $this->actingAs($owner)->patchJson("/api/v1/sport-routes/{$route->id}", [
            'title' => 'Neu', 'description' => null, 'visibility' => 'private', 'sport_type' => 'running',
        ])->assertOk()->assertJsonPath('data.title', 'Neu')
            ->assertJsonPath('data.route_geometry', $route->route_geometry)
            ->assertJsonPath('data.distance_meters', 1300)
            ->assertJsonPath('data.metrics.route_intelligence.test', 7);
    }

    public function test_implicit_place_visibility_is_private_and_optional_description_can_be_cleared(): void
    {
        $owner = User::factory()->create();
        $payload = [
            'name' => 'Testpark', 'type' => 'running_track', 'latitude' => 50, 'longitude' => 9,
            'address' => 'Testweg 3', 'postal_code' => '12345', 'city' => 'Teststadt', 'country_code' => 'DE',
        ];
        $id = $this->actingAs($owner)->postJson('/api/v1/sport-places', $payload)
            ->assertCreated()->assertJsonPath('data.visibility', 'private')->json('data.id');
        $this->patchJson("/api/v1/sport-places/{$id}", $payload + ['description' => null])->assertOk();
        $this->actingAs(User::factory()->create())->getJson("/api/v1/sport-places/{$id}")->assertNotFound();
    }
}
