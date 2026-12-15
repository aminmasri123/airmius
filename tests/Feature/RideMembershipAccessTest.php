<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification;
use App\Models\Ride;
use App\Models\Team;
use App\Models\User;
use App\Services\GuardianChildRelationshipService;
use App\Services\RideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RideMembershipAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['rides.geocoding_key' => null]);
    }

    public function test_inactive_member_cannot_list_request_or_offer_club_rides_in_a_second_club(): void
    {
        [$driver, $club] = $this->clubAndTeam();
        [$otherDriver, $otherClub] = $this->clubAndTeam();
        $member = $this->user();
        $club->users()->attach($member, ['role' => 'player', 'membership_status' => 'active']);
        $otherClub->users()->attach($member, ['role' => 'player', 'membership_status' => 'inactive']);
        $own = $this->ride($driver, $club);
        $foreign = $this->ride($otherDriver, $otherClub);
        $this->assertRides($member, [$own->id]);
        $this->getJson('/api/v1/rides')->assertJsonCount(1, 'data.clubs')->assertJsonPath('data.clubs.0.id', $club->id);
        $this->getJson('/api/v1/rides/'.$foreign->id)->assertForbidden();
        $this->postJson('/api/v1/rides/'.$foreign->id.'/join')->assertUnprocessable();
        $this->post(route('auth.rides.join', $foreign))->assertSessionHas('error');
        $this->postJson('/api/v1/rides', $this->payload($otherClub))->assertForbidden();
        $this->post(route('auth.rides.store'), $this->payload($otherClub))->assertSessionHasErrors('authorization');
        $this->postJson('/api/v1/rides', $this->payload($club))->assertCreated();
        $this->assertDatabaseMissing('rides', ['driver_id' => $member->id, 'club_id' => $otherClub->id]);
    }

    public function test_pending_removal_blocks_stale_team_membership_and_an_existing_seat(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        $member = $this->user();
        $club->users()->attach($member, ['role' => 'player', 'membership_status' => 'active']);
        $team->users()->attach($member, ['role' => 'Player']);
        $ride = $this->ride($driver, $club, $team);
        $base = '/api/v1/rides/'.$ride->id;
        $this->actingAs($member)->postJson($base.'/join')->assertOk();
        $this->actingAs($driver)->postJson($base.'/requests/'.$member->id.'/approve')->assertOk();
        $this->actingAs($member)->getJson($base)->assertOk()->assertJsonPath('data.contact_details', 'Privater Kontakt');
        foreach (['removal_pending', 'removal_objected'] as $status) {
            $club->users()->updateExistingPivot($member->id, ['membership_status' => $status]);
            $this->assertRides($member, []);
            $this->getJson($base)->assertForbidden();
            $this->postJson('/api/v1/rides', $this->payload($club, $team))->assertForbidden();
        }
        $this->actingAs($driver)->putJson($base, $this->payload($club, $team))->assertOk();
        $this->assertFalse(Notification::where('user_id', $member->id)->where('type', 'ride.updated')->exists());
        $this->actingAs($member)->postJson($base.'/leave')->assertOk()->assertJsonPath('data', null);
        $this->assertSame(1, $ride->acceptedUsers()->count());
    }

    public function test_primary_guardian_is_bound_to_the_childs_club_and_revocation_overrides_legacy_fields(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        [$otherDriver, $otherClub, $otherTeam] = $this->clubAndTeam();
        $child = $this->child($club, $team);
        $otherClub->users()->attach($child, ['role' => 'player', 'membership_status' => 'active']);
        $otherTeam->users()->attach($child, ['role' => 'Player']);
        $guardian = $this->user('guardian');
        $club->users()->attach($guardian, ['role' => 'member', 'membership_status' => 'active']);
        $service = app(GuardianChildRelationshipService::class);
        $relationship = $service->invite($club, $child, $guardian, primary: true);
        $own = $this->ride($driver, $club);
        $ride = $this->ride($driver, $club, $team);
        $foreign = $this->ride($otherDriver, $otherClub, $otherTeam);
        $this->assertRides($guardian, [$own->id, $ride->id]);
        $this->getJson('/api/v1/rides/'.$foreign->id)->assertForbidden();
        $this->postJson('/api/v1/rides/'.$ride->id.'/join')->assertOk();
        $service->revoke($relationship, $driver);
        $child->refresh();
        $this->assertNull($child->guardian_user_id);
        $this->assertNull($child->guardian_email);
        $this->assertRides($guardian, [$own->id]);
        $this->getJson('/api/v1/rides/'.$ride->id)->assertForbidden();

        // Simulate outdated legacy data without undoing the recorded revocation.
        $child->forceFill(['guardian_user_id' => $guardian->id, 'guardian_email' => $guardian->email])->save();
        $this->assertSame($guardian->id, $child->fresh()->guardian_user_id);
        $this->assertRides($guardian, [$own->id]);
        $this->getJson('/api/v1/rides')->assertJsonCount(0, 'data.teams');
        $this->getJson('/api/v1/rides/'.$ride->id)->assertForbidden();
        $this->postJson('/api/v1/rides', $this->payload($club, $team))->assertForbidden();
        $this->actingAs($driver)->postJson("/api/v1/rides/{$ride->id}/requests/{$guardian->id}/approve")
            ->assertUnprocessable();
        $this->actingAs($driver)->deleteJson('/api/v1/rides/'.$ride->id)->assertOk();
        $this->assertFalse(Notification::where('user_id', $guardian->id)
            ->whereIn('type', ['ride.request_approved', 'ride.deleted'])->exists());
    }

    public function test_departed_accounts_are_not_notified_of_private_team_ride_decisions(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        $ride = $this->ride($driver, $club, $team);
        $lost = $this->user();
        $active = $this->user();
        foreach ([$lost, $active] as $user) {
            $club->users()->attach($user, ['role' => 'player', 'membership_status' => 'active']);
            $team->users()->attach($user, ['role' => 'Player']);
            $this->actingAs($user)->post(route('auth.rides.join', $ride))->assertSessionHas('success');
        }
        $club->users()->updateExistingPivot($lost->id, ['membership_status' => 'removal_pending']);
        $this->actingAs($driver)->put(route('auth.rides.update', $ride), $this->payload($club, $team))
            ->assertSessionHas('success');
        $this->post(route('auth.rides.requests.reject', [$ride, $lost]))->assertSessionHas('success');
        $this->post(route('auth.rides.requests.reject', [$ride, $active]))->assertSessionHas('success');
        $this->assertSame(0, Notification::where('user_id', $lost->id)->whereIn('type', ['ride.updated', 'ride.request_rejected'])->count());
        $this->assertSame(2, Notification::where('user_id', $active->id)->whereIn('type', ['ride.updated', 'ride.request_rejected'])->count());

        $ride->users()->updateExistingPivot($lost->id, ['status' => Ride::MEMBER_STATUS_ACCEPTED]);
        $this->deleteJson("/api/v1/rides/{$ride->id}/members/{$lost->id}")->assertOk();
        $this->assertFalse(Notification::where('user_id', $lost->id)->where('type', 'ride.member_removed')->exists());
    }

    public function test_a_stale_roster_entry_is_not_an_independent_module_permission_during_removal(): void
    {
        [, $club, $team] = $this->clubAndTeam();
        $member = User::factory()->create();
        $team->users()->attach($member, ['role' => 'Player']);
        $this->actingAs($member)->getJson('/api/v1/rides')->assertOk()->assertJsonCount(1, 'data.teams');
        $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'removal_pending']);
        $this->getJson('/api/v1/rides')->assertForbidden();
    }

    public function test_secondary_guardian_requires_accepted_current_relationship_and_child_consent(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        $child = $this->child($club, $team);
        $guardian = $this->user('guardian');
        $service = app(GuardianChildRelationshipService::class);
        $invitation = $service->invite($club, $child, guardianEmail: $guardian->email);
        $ride = $this->ride($driver, $club, $team);
        $this->assertRides($guardian, []);
        $relationship = $service->accept($invitation, $guardian);
        $this->assertNull($child->fresh()->guardian_user_id);
        $this->assertRides($guardian, [$ride->id]);
        $this->getJson('/api/v1/rides/'.$ride->id)->assertOk()->assertJsonPath('data.can_join', true)
            ->assertJsonPath('data.contact_details', null);
        $relationship->update(['valid_until' => now()->subDay()]);
        $this->assertRides($guardian, []);
        $relationship->update(['valid_until' => null, 'valid_from' => now()->addDay()]);
        $this->assertRides($guardian, []);
        $relationship->update(['valid_from' => now()]);
        $child->forceFill(['guardian_consent_revoked_at' => now()])->save();
        $this->assertRides($guardian, []);
        $child->forceFill(['guardian_consent_revoked_at' => null])->save();
        $this->assertRides($guardian, [$ride->id]);
        $club->users()->updateExistingPivot($child->id, ['membership_status' => 'inactive']);
        $this->assertRides($guardian, []);
    }

    public function test_legacy_guardian_link_needs_resolved_consent_and_no_conflicting_account(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        $child = $this->child($club, $team);
        $guardian = $this->user('parent');
        $other = $this->user('guardian');
        $ride = $this->ride($driver, $club, $team);
        $child->forceFill(['guardian_user_id' => $guardian->id, 'guardian_email' => $guardian->email])->save();
        $this->assertRides($guardian, [$ride->id]);
        $child->forceFill(['guardian_consent_revoked_at' => now()])->save();
        $this->assertRides($guardian, []);
        $child->forceFill(['guardian_consent_revoked_at' => null, 'guardian_email' => $other->email])->save();
        $this->assertRides($other, []);
        $this->assertRides($guardian, []);
    }

    public function test_email_only_legacy_link_requires_verification_and_cannot_override_a_declined_invitation(): void
    {
        [$driver, $club, $team] = $this->clubAndTeam();
        $child = $this->child($club, $team);
        $guardian = $this->user('guardian');
        $ride = $this->ride($driver, $club, $team);
        $child->forceFill(['guardian_email' => $guardian->email])->save();
        $guardian->forceFill(['email_verified_at' => null])->save();
        $this->assertFalse($guardian->can('view', $ride));
        $guardian->forceFill(['email_verified_at' => now()])->save();
        $this->assertRides($guardian, [$ride->id]);
        $service = app(GuardianChildRelationshipService::class);
        $invitation = $service->invite($club, $child, guardianEmail: $guardian->email);
        $this->assertRides($guardian, []);
        $service->decline($invitation, $guardian);
        $this->assertRides($guardian, []);
        $this->getJson('/api/v1/rides/'.$ride->id)->assertForbidden();
    }

    private function assertRides(User $viewer, array $expected): void
    {
        $this->actingAs($viewer)->get(route('auth.rides.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('rides', count($expected))
                ->where('rides', fn ($rides) => $rides->pluck('id')->sort()->values()->all() === $expected));
        $actual = $this->getJson('/api/v1/rides')->assertOk()->json('data.rides');
        $this->assertEqualsCanonicalizing($expected, array_column($actual, 'id'));
    }

    private function user(string $role = 'player'): User
    {
        $user = User::factory()->create(['birth_date' => now()->subYears(33)]);
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $user;
    }

    private function clubAndTeam(): array
    {
        $driver = $this->user();
        $club = Club::factory()->create(['owner_id' => $driver->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($driver, ['role' => 'Player']);

        return [$driver, $club, $team];
    }

    private function child(Club $club, Team $team): User
    {
        $child = User::factory()->create(['birth_date' => now()->subYears(12), 'guardian_consent_at' => now()->subDay()]);
        $club->users()->attach($child, ['role' => 'player', 'membership_status' => 'active']);
        $team->users()->attach($child, ['role' => 'Player']);

        return $child;
    }

    private function payload(Club $club, ?Team $team = null): array
    {
        return [
            'visibility' => $team ? 'team' : 'club', 'club_id' => $club->id, 'team_id' => $team?->id,
            'from' => 'Halle', 'to' => 'Stadion', 'seats' => 3, 'departure_time' => now()->addDay()->toDateTimeString(),
            'contact_details' => 'Privater Kontakt',
        ];
    }

    private function ride(User $driver, Club $club, ?Team $team = null): Ride
    {
        return app(RideService::class)->create($driver, $this->payload($club, $team));
    }
}
