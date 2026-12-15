<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClubDiscoveryVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_and_global_search_respect_both_verification_and_listing(): void
    {
        $owner = User::factory()->create();
        $athlete = User::factory()->create();
        $clubs = [];
        foreach ([['verified', true], ['pending_verification', true], ['rejected', true], ['verified', false]] as $i => [$state, $listed]) {
            $clubs[] = Club::factory()->create([
                'owner_id' => $owner->id, 'name' => 'Nordlauf '.$i, 'city' => 'Saarbrücken',
                'sport_type' => 'Laufen', 'verification_status' => $state, 'is_listed' => $listed,
                'teams_are_listed' => false, 'tax_number' => 'INTERN-2026',
            ]);
        }
        $club = $clubs[0];
        $team = Team::factory()->create(['club_id' => $club->id, 'name' => 'Interne Gruppe', 'sport_type' => 'Kajak']);
        $team->users()->attach($owner, ['role' => 'coach']);
        $this->getJson('/api/v1/public/clubs?q=Nordlauf&sport=Laufen&location=Teststadt')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/clubs?q=Nordlauf&sport=Laufen&location=Saar')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $club->id)->assertJsonPath('data.0.teams_count', 0);
        $this->withoutVite();
        $this->get('/vereine?search=Nordlauf&sport_type=Laufen&location=Saar')
            ->assertOk()->assertInertia(fn ($page) => $page->has('clubs', 1)->where('clubs.0.id', $club->id));
        foreach (array_slice($clubs, 1) as $hidden) {
            $this->get('/vereine/'.$hidden->id)->assertNotFound();
        }
        $this->getJson('/api/v1/public/clubs?sport=Kajak')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($athlete);
        $this->getJson('/search?q=Nordlauf')->assertOk()->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $club->id);
        $this->get('/clubs/'.$club->id)->assertOk()
            ->assertDontSee('INTERN-2026')->assertDontSee('Interne Gruppe');
        Sanctum::actingAs($athlete);
        $this->getJson('/api/v1/clubs?q=Nordlauf')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.teams_count', 0);
        foreach (array_slice($clubs, 1) as $hidden) {
            $this->getJson('/api/v1/clubs/'.$hidden->id)->assertNotFound();
        }
        $this->getJson('/api/v1/clubs/'.$club->id)->assertOk()
            ->assertJsonCount(0, 'data.teams')->assertJsonCount(0, 'data.management.teams')
            ->assertDontSee('INTERN-2026')->assertDontSee('Interne Gruppe');
        $club->users()->attach($athlete, ['role' => 'member', 'membership_status' => 'active', 'member_number' => 'INTERN-NR']);
        $this->getJson('/api/v1/clubs/'.$club->id)->assertOk()
            ->assertJsonPath('data.teams.0.id', $team->id)
            ->assertJsonPath('data.viewer.member_number', 'INTERN-NR');
        Sanctum::actingAs(User::factory()->create());
        $club->update(['teams_are_listed' => true]);
        $this->getJson('/api/v1/public/clubs?sport=Kajak')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/clubs/'.$club->id)->assertOk()
            ->assertJsonPath('data.teams.0.id', $team->id)
            ->assertDontSee('INTERN-NR')->assertJsonMissingPath('data.teams.0.users')
            ->assertJsonMissingPath('data.management.subscription.storage_bytes')
            ->assertJsonMissingPath('data.subscription.storage_bytes')->assertDontSee($owner->email);
    }
}
