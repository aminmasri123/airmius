<?php

namespace Tests\Office;

use App\Models\Club;
use App\Models\EventParticipant;
use App\Models\Sponsor;
use App\Models\SponsorPartnership;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfficeTeamPopulationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Office population tests require testing with an in-memory SQLite database.');
        }
    }

    public function test_five_clubs_train_with_300_athletes_and_keep_partnerships_separate(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $playerRole = Role::findOrCreate('player', 'web');
        $ownerRole = Role::findOrCreate('club_owner', 'web');
        $clubs = [];
        $events = [];
        $owners = [];

        foreach (['Fußball', 'Basketball', 'Tennis', 'Schwimmen', 'Radsport'] as $index => $sportName) {
            $number = $index + 1;
            $sport = Sport::create(['name' => $sportName, 'slug' => Str::slug($sportName), 'is_active' => true]);
            $owner = $owners[] = $this->account('Vereinsverantwortung', $number);
            $owner->assignRole($ownerRole);
            $coach = $this->account('Trainer', $number);
            $coach->assignRole($playerRole);
            $club = $clubs[] = Club::create([
                'name' => "QA Verein {$number}", 'owner_id' => $owner->id, 'country' => 'DE',
                'sport_type' => $sport->slug, 'verification_status' => 'verified', 'is_listed' => true,
            ]);
            $team = $club->teams()->create(['name' => "QA Trainingsteam {$number}", 'sport_type' => $sport->slug]);
            $club->users()->attach($coach, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($coach, ['role' => 'Coach']);

            Sanctum::actingAs($coach);
            $training = $this->postJson('/api/v1/events', [
                'title' => "QA Training {$number}", 'type' => 'training', 'visibility' => 'private',
                'team_id' => $team->id, 'start_time' => now()->addDay()->toISOString(),
            ])->assertOk()->assertJsonPath('data.title', "QA Training {$number}")->json('data.id');
            $events[] = $training;
            $athletes = User::factory()->count(60)->sequence(fn (Sequence $sequence) =>
                $this->identity('Sportler', 60 * $index + $sequence->index + 1))->create();
            $club->users()->attach($athletes->modelKeys(), ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($athletes->modelKeys(), ['role' => 'Player']);
            $team->users()->updateExistingPivot($athletes->first()->id, ['role' => 'Captain']);

            $participation = "/api/v1/events/{$training}/participation";
            foreach ($athletes as $position => $athlete) {
                $athlete->assignRole($playerRole);
                $status = ['yes', 'maybe', 'no'][$position % 3];
                Sanctum::actingAs($athlete);
                $this->postJson($participation, ['status' => $status])
                    ->assertOk()->assertJsonPath('data.my_participation_status', $status);
            }
            $this->postJson($participation, ['status' => 'no'])->assertOk();
            $this->assertSame(60, EventParticipant::where('event_id', $training)->count());

            Sanctum::actingAs($coach);
            $summary = $this->getJson("/api/v1/events/{$training}")->assertOk();
            foreach (['yes', 'maybe', 'no'] as $status) {
                $summary->assertJsonPath("data.{$status}_count", 20);
            }
            // A confirmed player cancels, then an undecided teammate takes the spot.
            Sanctum::actingAs($athletes->first());
            $this->postJson($participation, ['status' => 'no'])
                ->assertOk()->assertJsonPath('data.my_participation_status', 'no');
            Sanctum::actingAs($coach);
            $this->getJson("/api/v1/events/{$training}")->assertOk()
                ->assertJsonPath('data.yes_count', 19)->assertJsonPath('data.no_count', 21);

            Sanctum::actingAs($athletes->get(1));
            $this->postJson($participation, ['status' => 'yes'])
                ->assertOk()->assertJsonPath('data.my_participation_status', 'yes');
            Sanctum::actingAs($coach);
            $this->getJson("/api/v1/events/{$training}")->assertOk()
                ->assertJsonPath('data.yes_count', 20)->assertJsonPath('data.maybe_count', 19)
                ->assertJsonPath('data.no_count', 21);
            $this->assertSame(60, EventParticipant::where('event_id', $training)->count());

            if ($index > 0) {
                $this->getJson('/api/v1/events/'.$events[$index - 1])->assertNotFound();
                Sanctum::actingAs($athletes->last());
                $this->postJson('/api/v1/events/'.$events[$index - 1].'/participation', ['status' => 'yes'])->assertNotFound();
            }
        }

        $sponsorOwners = collect(range(1, 3))->map(fn (int $number) => $this->account('Sponsor', $number));
        foreach ($sponsorOwners as $index => $sponsorOwner) {
            $sponsor = Sponsor::create(['name' => 'QA Sponsor '.($index + 1), 'scope' => 'platform', 'owner_user_id' => $sponsorOwner->id]);
            Sanctum::actingAs($sponsorOwner);
            $partnership = $this->postJson('/api/v1/sponsor-workspace/partnerships', ['sponsor_id' => $sponsor->id, 'club_id' => $clubs[$index]->id])
                ->assertCreated()->assertJsonPath('data.status', SponsorPartnership::STATUS_PENDING)->json('data.id');

            $sponsorEndpoint = "/api/v1/sponsor-workspace/partnerships/{$partnership}";
            Sanctum::actingAs($sponsorOwners[($index + 1) % 3]);
            $this->getJson($sponsorEndpoint)->assertNotFound();
            $decision = route('auth.club-sponsor-partnerships.decide', [$clubs[$index], $partnership]);
            Sanctum::actingAs($owners[$index + 1]);
            $this->postJson($decision, ['decision' => 'approve'])->assertForbidden();
            Sanctum::actingAs($owners[$index]);
            $this->post($decision, ['decision' => 'approve'])->assertRedirect();
            Sanctum::actingAs($sponsorOwner);
            $this->getJson($sponsorEndpoint)->assertOk()->assertJsonPath('data.club.id', $clubs[$index]->id)
                ->assertJsonPath('data.status', SponsorPartnership::STATUS_ACTIVE);
        }

        $this->assertDatabaseCount('users', 313);
        $this->assertDatabaseCount('clubs', 5);
        $this->assertDatabaseCount('sponsors', 3);
        $this->assertDatabaseCount('event_participants', 300);
    }

    private function account(string $role, int $number): User
    {
        return User::factory()->create($this->identity($role, $number));
    }

    private function identity(string $role, int $number): array
    {
        return ['name' => "QA {$role} {$number}", 'first_name' => 'QA', 'last_name' => "{$role} {$number}",
            'email' => Str::slug($role)."-{$number}@example.test"];
    }
}
