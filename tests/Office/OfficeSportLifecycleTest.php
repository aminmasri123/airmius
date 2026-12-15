<?php

namespace Tests\Office;

use App\Models\Club;
use App\Models\Event;
use App\Models\Sponsor;
use App\Models\SponsorPartnership;
use App\Models\Sport;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\SportsSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfficeSportLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Office population tests require testing with an in-memory SQLite database.');
        }
    }

    public static function sports(): iterable
    {
        foreach (SportsSeeder::catalog() as [$name]) {
            yield Str::slug($name) => [$name];
        }
    }

    #[DataProvider('sports')]
    public function test_club_athletes_and_sponsor_complete_the_shared_lifecycle(string $sportName): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        Role::findOrCreate('player', 'web');
        Role::findOrCreate('club_owner', 'web');
        $systemManage = Permission::findOrCreate('system.manage', 'web');
        $sport = Sport::create(['name' => $sportName, 'slug' => Str::slug($sportName), 'is_active' => true]);

        [$owner, $manager, $coach, $captain, $athlete, $member, $finance, $foreignOwner, $foreignMember, $independent] =
            User::factory()->count(10)->sequence(fn (Sequence $role) => ['email' => "qa-sportler-{$role->index}@example.test"])->create()->all();
        $owner->assignRole('player');
        $foreignOwner->assignRole('player');
        $club = $this->createClub($owner, $sport, 'QA Verein');
        $foreignClub = $this->createClub($foreignOwner, $sport, 'QA Fremdverein');
        $reviewer = User::factory()->create(['two_factor_secret' => 'encrypted-test-secret', 'two_factor_confirmed_at' => now()]);
        $reviewer->assignRole(Role::findOrCreate('admin', 'web'));
        $reviewer->givePermissionTo($systemManage);
        Sanctum::actingAs($reviewer);
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->patchJson(route('admin.clubs.verification-status.update', $club), [
            'verification_status' => 'verified',
        ])->assertOk()->assertJsonPath('data.verification_status', 'verified');
        $foreignClub->users()->attach($foreignMember, ['role' => 'member', 'membership_status' => 'active']);
        foreach ([[$manager, 'admin'], [$finance, 'financial_controller'], [$coach, 'member'], [$captain, 'member'], [$member, 'member']] as [$user, $role]) {
            $club->users()->attach($user, ['role' => $role, 'membership_status' => 'active']);
        }

        $membership = "/api/v1/clubs/{$club->id}/membership-requests";
        Sanctum::actingAs($athlete);
        $this->putJson("/api/v1/sport-profiles/{$sport->id}", ['status' => 'active', 'visibility' => 'private', 'experience_level' => 'intermediate'])
            ->assertOk()->assertJsonPath('data.has_profile', true)->assertJsonPath('data.visibility', 'private');
        $application = $this->postJson($membership, ['type' => 'membership', 'application_data' => [
            'street' => 'Testweg', 'house_number' => '1', 'postal_code' => '10115', 'city' => 'Berlin',
        ]])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        Sanctum::actingAs($foreignOwner);
        $this->postJson("{$membership}/{$application}/approve")->assertNotFound();
        Sanctum::actingAs($finance);
        $this->postJson("{$membership}/{$application}/approve")->assertForbidden();
        Sanctum::actingAs($manager);
        $this->postJson("{$membership}/{$application}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        Sanctum::actingAs($owner);
        $this->post(route('auth.teams.store'), [
            'name' => 'QA Trainingsteam', 'club_id' => $club->id, 'sport_type' => $sport->slug,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $team = Team::whereBelongsTo($club)->where('name', 'QA Trainingsteam')->sole();
        $this->assertSame($sport->slug, $team->sport_type);
        foreach ([[$coach, 'Coach'], [$captain, 'Captain'], [$athlete, 'Player']] as [$user, $role]) {
            $this->joinTeam($owner, $team, $user, $role);
        }
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/teams/{$team->id}/invite", ['email' => $member->email, 'role' => 'Player'])
            ->assertUnprocessable()->assertJsonValidationErrors('general');
        $this->travel(1)->days(fn () => $this->joinTeam($owner, $team, $member, 'Player'));

        Sanctum::actingAs($coach);
        $this->postJson('/api/v1/events', [
            'title' => 'QA Training', 'type' => 'training', 'visibility' => 'private',
            'team_id' => $team->id, 'start_time' => now()->addDay()->toISOString(),
        ])->assertOk();
        $event = Event::where('team_id', $team->id)->where('title', 'QA Training')->sole();
        $participation = "/api/v1/events/{$event->id}/participation";
        Sanctum::actingAs($athlete);
        $this->postJson($participation, ['status' => 'yes'])->assertOk();
        foreach ([$foreignMember, $independent] as $outsider) {
            Sanctum::actingAs($outsider);
            $this->postJson($participation, ['status' => 'yes'])->assertNotFound();
        }

        $sponsorOwner = User::factory()->create();
        $sponsor = Sponsor::create(['name' => 'QA Sponsor', 'scope' => 'platform', 'owner_user_id' => $sponsorOwner->id]);
        Sanctum::actingAs($sponsorOwner);
        $partnership = $this->postJson('/api/v1/sponsor-workspace/partnerships', ['sponsor_id' => $sponsor->id, 'club_id' => $club->id])
            ->assertCreated()->assertJsonPath('data.status', SponsorPartnership::STATUS_PENDING)->json('data.id');
        $decision = route('auth.club-sponsor-partnerships.decide', [$club, $partnership]);
        Sanctum::actingAs($foreignOwner);
        $this->postJson($decision, ['decision' => 'approve'])->assertForbidden();
        Sanctum::actingAs($owner);
        $this->post($decision, ['decision' => 'approve'])->assertRedirect();
        Sanctum::actingAs($sponsorOwner);
        $this->getJson("/api/v1/sponsor-workspace/partnerships/{$partnership}")->assertOk()
            ->assertJsonPath('data.club.id', $club->id)->assertJsonPath('data.status', SponsorPartnership::STATUS_ACTIVE);
    }

    private function createClub(User $owner, Sport $sport, string $name): Club
    {
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/clubs', ['name' => $name, 'country' => 'DE', 'sport_type' => $sport->slug,
            'is_listed' => true])->assertCreated()->json('data.id');
        $club = Club::findOrFail($id);
        $this->assertSame($sport->slug, $club->sport_type);

        return $club;
    }

    private function joinTeam(User $owner, Team $team, User $user, string $role): void
    {
        Sanctum::actingAs($owner);
        $invitation = $this->postJson("/api/v1/teams/{$team->id}/invite", ['email' => $user->email, 'role' => $role])
            ->assertCreated()->json('data.id');
        Sanctum::actingAs($user);
        $this->postJson("/api/v1/team-invitations/{$invitation}/accept")->assertOk();
        $this->assertDatabaseHas('team_user', ['team_id' => $team->id, 'user_id' => $user->id, 'role' => $role]);
    }
}
