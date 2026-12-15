<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamNavigationFollowupTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_actions_target_the_actual_club_or_team_instead_of_the_same_profile_or_global_calendar(): void
    {
        $player = User::factory()->create(['birth_date' => '1990-04-04']);
        $teams = [];
        foreach (['A', 'B'] as $name) {
            $coach = User::factory()->create(['birth_date' => '1985-01-03']);
            $club = Club::factory()->create(['owner_id' => $coach->id]);
            $team = Team::factory()->create(['club_id' => $club->id, 'name' => 'Auswahl']);
            $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
            $team->users()->attach($player->id, ['role' => TeamRoles::PLAYER]);
            $teams[$name] = [$team, $coach];
        }

        foreach ($teams as $name => [$team, $coach]) {
            $url = "/api/v1/teams/{$team->id}/daily-life";
            Sanctum::actingAs($player);
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.today.primary_action.key', 'team_routine_stable')
                ->assertJsonPath('data.today.primary_action.href', route('auth.teams.index', ['club_id' => $team->club_id]));

            Sanctum::actingAs($coach);
            $this->getJson($url)->assertOk()
                ->assertJsonPath('data.today.primary_action.key', 'extend_season_calendar')
                ->assertJsonPath('data.today.primary_action.href', route('auth.events.index', ['team_id' => $team->id]));
            $other = $teams[$name === 'A' ? 'B' : 'A'][0];
            $this->getJson("/api/v1/teams/{$other->id}/daily-life")->assertForbidden();

            Event::query()->create([
                'team_id' => $team->id, 'club_id' => null, 'user_id' => $coach->id,
                'title' => 'Training '.$name, 'type' => 'training', 'visibility' => 'private',
                'status' => 'scheduled', 'start_time' => now()->addDay(),
            ]);
        }

        Sanctum::actingAs($player);
        foreach ($teams as $name => [$team]) {
            $this->getJson("/api/v1/events?team_id={$team->id}")->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.title', 'Training '.$name);
        }
    }
}
