<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Ride;
use App\Models\User;
use App\Services\RideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RideFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rides.geocoding_key' => null]);
    }

    public function test_public_ride_keeps_private_details_hidden_until_request_is_approved(): void
    {
        $driver = $this->player();
        $passenger = $this->player();
        $ride = $this->rideFor($driver, [
            'visibility' => 'public',
            'from' => 'Koeln',
            'to' => 'Bonn',
            'pickup_name' => 'Sporthalle',
            'pickup_street' => 'Trainingsweg',
            'pickup_house_number' => '7',
            'pickup_postal_code' => '50667',
            'pickup_city' => 'Koeln',
            'pickup_country' => 'DE',
            'pickup_note' => 'Eingang Nord',
            'contact_details' => 'Telefon nach Zusage',
        ]);

        $this->actingAs($passenger)
            ->get(route('auth.rides.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Dashboard/Rides/Index')
                ->has('rides', 1)
                ->where('rides.0.id', $ride->id)
                ->where('rides.0.can_join', true)
                ->where('rides.0.contact_details', null)
                ->where('rides.0.pickup_private_label', null)
                ->where('rides.0.pickup_public_label', 'Sporthalle - 50667 Koeln')
            );

        $this->actingAs($passenger)
            ->post(route('auth.rides.join', $ride), [
                'message' => 'Ich bin puenktlich am Treffpunkt.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ride_users', [
            'ride_id' => $ride->id,
            'user_id' => $passenger->id,
            'status' => Ride::MEMBER_STATUS_REQUESTED,
            'message' => 'Ich bin puenktlich am Treffpunkt.',
        ]);

        $this->actingAs($driver)
            ->post(route('auth.rides.requests.approve', [$ride, $passenger]))
            ->assertRedirect();

        $this->assertDatabaseHas('ride_users', [
            'ride_id' => $ride->id,
            'user_id' => $passenger->id,
            'status' => Ride::MEMBER_STATUS_ACCEPTED,
        ]);

        $this->actingAs($passenger)
            ->get(route('auth.rides.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rides.0.is_joined', true)
                ->where('rides.0.contact_details', 'Telefon nach Zusage')
                ->where('rides.0.pickup_private_label', 'Sporthalle, Trainingsweg 7, 50667 Koeln, DE, Eingang Nord')
            );

        $this->actingAs($passenger)
            ->post(route('auth.rides.leave', $ride))
            ->assertRedirect();

        $this->actingAs($passenger)
            ->get(route('auth.rides.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rides.0.is_joined', false)
                ->where('rides.0.contact_details', null)
                ->where('rides.0.pickup_private_label', null)
                ->where('rides.0.available_seats', 2)
            );
    }

    public function test_club_ride_is_visible_to_club_members_but_hidden_from_outsiders(): void
    {
        $driver = $this->player();
        $member = $this->player();
        $outsider = $this->player();
        $club = Club::factory()->create(['owner_id' => $driver->id]);

        $club->users()->syncWithoutDetaching([
            $driver->id => ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active'],
            $member->id => ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active'],
        ]);

        $ride = $this->rideFor($driver, [
            'club_id' => $club->id,
            'visibility' => 'club',
            'from' => 'Clubhaus',
            'to' => 'Auswaertsspiel',
        ]);

        $this->actingAs($member)
            ->get(route('auth.rides.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rides', 1)
                ->where('rides.0.id', $ride->id)
                ->where('rides.0.can_join', true)
            );

        $this->actingAs($outsider)
            ->get(route('auth.rides.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rides', 0)
            );
    }

    public function test_only_one_request_can_receive_the_last_available_seat(): void
    {
        $driver = $this->player();
        $firstPassenger = $this->player();
        $secondPassenger = $this->player();
        $ride = $this->rideFor($driver, ['seats' => 2]);

        foreach ([$firstPassenger, $secondPassenger] as $passenger) {
            $this->actingAs($passenger)
                ->post(route('auth.rides.join', $ride))
                ->assertRedirect();
        }

        $this->actingAs($driver)
            ->post(route('auth.rides.requests.approve', [$ride, $firstPassenger]))
            ->assertRedirect();

        $this->actingAs($driver)
            ->post(route('auth.rides.requests.approve', [$ride, $secondPassenger]))
            ->assertRedirect()
            ->assertSessionHas('error', __('rides.flash.full'));

        $this->assertSame(2, $ride->acceptedUsers()->count());
        $this->assertDatabaseHas('ride_users', [
            'ride_id' => $ride->id,
            'user_id' => $secondPassenger->id,
            'status' => Ride::MEMBER_STATUS_REQUESTED,
        ]);
    }

    public function test_visible_event_can_be_linked_and_foreign_private_event_is_rejected(): void
    {
        $driver = $this->player();
        $outsider = $this->player();
        $visibleEvent = $this->eventFor($driver, 'Auswaertsspiel', 'public');
        $privateEvent = $this->eventFor($outsider, 'Geheime Besprechung', 'private');

        $payload = [
            'visibility' => 'public',
            'event_id' => $visibleEvent->id,
            'from' => 'Vereinsheim',
            'to' => 'Sporthalle',
            'departure_time' => now()->addHour()->toDateTimeString(),
            'seats' => 3,
        ];

        $this->actingAs($driver)
            ->post(route('auth.rides.store'), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('rides', [
            'driver_id' => $driver->id,
            'event_id' => $visibleEvent->id,
        ]);

        $this->actingAs($driver)
            ->post(route('auth.rides.store'), [...$payload, 'event_id' => $privateEvent->id])
            ->assertRedirect()
            ->assertSessionHasErrors('authorization');

        // The web exception handler returns rejected POSTs to the form.
        $this->assertDatabaseMissing('rides', ['driver_id' => $driver->id, 'event_id' => $privateEvent->id]);
    }

    public function test_rejected_request_grants_no_visibility_or_update_notifications(): void
    {
        $driver = $this->player();
        $rejected = $this->player();
        $waiting = $this->player();
        $ride = $this->rideFor($driver);
        foreach ([$rejected, $waiting] as $passenger) {
            $this->actingAs($passenger)->post(route('auth.rides.join', $ride))->assertRedirect();
        }
        $this->actingAs($driver)->post(route('auth.rides.requests.reject', [$ride, $rejected]))->assertRedirect();
        $this->put(route('auth.rides.update', $ride), [
            'visibility' => 'friends', 'from' => 'Halle', 'to' => 'Heimspiel',
            'departure_time' => now()->addHours(4)->toDateTimeString(), 'seats' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($waiting)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->where('rides.0.has_pending_request', true)
            ->where('rides.0.contact_details', null));
        $this->actingAs($rejected)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->has('rides', 0));
        $this->assertSame([$waiting->id], Notification::where('type', 'ride.updated')->pluck('user_id')->all());
    }

    public function test_last_seat_reopens_once_and_only_after_an_accepted_member_leaves(): void
    {
        $driver = $this->player();
        $first = $this->player();
        $second = $this->player();
        $ride = $this->rideFor($driver, ['seats' => 2]);
        foreach ([$first, $second] as $passenger) {
            $this->actingAs($passenger)->post(route('auth.rides.join', $ride))->assertRedirect();
        }
        $this->actingAs($driver)->post(route('auth.rides.requests.approve', [$ride, $first]))->assertRedirect();
        $this->delete(route('auth.rides.members.destroy', [$ride, $second]))->assertSessionHas('error');
        $this->assertSame(2, $ride->acceptedUsers()->count());
        $this->actingAs($first)->post(route('auth.rides.leave', $ride))->assertSessionHas('success');
        $this->post(route('auth.rides.leave', $ride))->assertSessionHas('error');
        $this->assertSame(1, Notification::where('type', 'ride.left')->count());
        $this->assertSame(1, $ride->acceptedUsers()->count());
        $this->actingAs($driver)->post(route('auth.rides.requests.approve', [$ride, $second]))->assertSessionHas('success');
        $this->actingAs($first)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->where('rides.0.available_seats', 0)->where('rides.0.contact_details', null)->has('rides.0.users', 0));
    }

    public function test_stale_approval_does_not_grant_private_details_after_departure(): void
    {
        $driver = $this->player();
        $passenger = $this->player();
        $ride = $this->rideFor($driver);
        $this->actingAs($passenger)->post(route('auth.rides.join', $ride))->assertRedirect();
        Ride::whereKey($ride->id)->update(['departure_time' => now()->subMinute()]);
        $this->assertSame('past', app(RideService::class)->approveRequest($ride, $passenger));
        $this->actingAs($driver)->post(route('auth.rides.requests.approve', [$ride, $passenger]))
            ->assertSessionHas('error', __('rides.join_block.past'));
        $this->actingAs($passenger)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->where('rides.0.has_pending_request', true)->where('rides.0.contact_details', null));
        $this->post(route('auth.rides.leave', $ride))->assertSessionHas('success');
        $this->assertSame(0, Notification::whereIn('type', ['ride.left', 'ride.request_approved'])->count());
    }

    public function test_locked_ride_wins_over_stale_capacity_and_visibility_for_both_applicants(): void
    {
        $driver = $this->player();
        $first = $this->player();
        $second = $this->player();
        $service = app(RideService::class);
        $ride = $service->create($driver, [
            'visibility' => 'public', 'from' => 'Stadion', 'to' => 'Halle',
            'departure_time' => now()->addDay(), 'seats' => 3,
        ]);
        $this->assertTrue($ride->acceptedUsers()->whereKey($driver->id)->exists());
        $stale = $ride->fresh();
        $this->assertSame('requested', $service->requestToJoin($ride, $first));
        $this->assertSame('requested', $service->requestToJoin($stale, $second));
        $service->update($ride, ['seats' => 2]);
        $this->assertSame('approved', $service->approveRequest($ride, $first));
        $this->assertSame('full', $service->approveRequest($stale, $second));
        $this->assertSame('requested', $service->detachParticipant($stale, $second));
        $this->assertSame('not_found', $service->approveRequest($stale, $second));
        $this->assertSame('full', $service->requestToJoin($stale, $second));
        $this->assertSame('accepted', $service->detachParticipant($ride, $first));
        $service->update($ride, ['visibility' => 'friends', 'seats' => 2]);
        $this->assertSame('not_allowed', $service->requestToJoin($stale, $second));
        $this->assertSame(1, $ride->acceptedUsers()->count());
        $this->assertSame(0, $ride->pendingUsers()->count());
    }

    public function test_public_ride_never_exposes_a_private_event_to_a_passenger(): void
    {
        $driver = $this->player();
        $passenger = $this->player();
        $event = $this->eventFor($driver, 'Privater Termin', 'private');
        $ride = $this->rideFor($driver, ['event_id' => $event->id]);
        $ride->users()->attach($passenger, ['status' => Ride::MEMBER_STATUS_ACCEPTED]);
        $this->actingAs($driver)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->where('rides.0.event.id', $event->id));
        $this->actingAs($passenger)->get(route('auth.rides.index'))->assertInertia(fn (Assert $page) => $page
            ->where('rides.0.is_joined', true)->where('rides.0.event', null)->where('rides.0.event_id', null));
        $this->getJson('/api/v1/rides')->assertOk()->assertJsonPath('data.rides.0.event', null)
            ->assertJsonPath('data.rides.0.event_id', null);
        $this->getJson('/api/v1/rides/'.$ride->id)->assertOk()->assertJsonPath('data.event', null)
            ->assertJsonPath('data.event_id', null);
    }

    private function player(): User
    {
        $role = Role::query()->firstOrCreate([
            'name' => 'player',
            'guard_name' => 'web',
        ]);

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function rideFor(User $driver, array $overrides = []): Ride
    {
        $ride = Ride::query()->create(array_merge([
            'club_id' => null,
            'team_id' => null,
            'driver_id' => $driver->id,
            'visibility' => 'public',
            'from' => 'Start',
            'to' => 'Ziel',
            'pickup_name' => 'Sportplatz',
            'pickup_street' => null,
            'pickup_house_number' => null,
            'pickup_postal_code' => '50667',
            'pickup_city' => 'Koeln',
            'pickup_country' => 'DE',
            'pickup_note' => null,
            'departure_time' => now()->addDay(),
            'seats' => 3,
            'contact_details' => 'Kontakt nach Zusage',
        ], $overrides));

        $ride->users()->attach($driver->id, [
            'status' => Ride::MEMBER_STATUS_ACCEPTED,
            'responded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $ride;
    }

    private function eventFor(User $owner, string $title, string $visibility): Event
    {
        return Event::query()->create([
            'user_id' => $owner->id,
            'title' => $title,
            'type' => 'training',
            'visibility' => $visibility,
            'status' => 'scheduled',
            'start_time' => now()->addHours(2),
            'end_time' => now()->addHours(3),
        ]);
    }
}
