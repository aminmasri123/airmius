<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification as StoredNotification;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileRideApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['rides.geocoding_key' => null]);
    }

    public function test_last_seat_cannot_be_approved_twice_and_removal_revokes_private_details(): void
    {
        $driver = $this->withRole('player');
        $first = $this->withRole('player');
        $second = $this->withRole('player');
        Sanctum::actingAs($driver);
        $rideId = $this->postJson('/api/v1/rides', $this->payload(['seats' => 2]))
            ->assertCreated()->json('data.id');
        $base = '/api/v1/rides/'.$rideId;
        foreach ([$first, $second] as $passenger) {
            Sanctum::actingAs($passenger);
            $this->postJson($base.'/join')->assertOk();
        }
        Sanctum::actingAs($second);
        $this->postJson($base.'/requests/'.$first->id.'/approve')->assertForbidden();
        $this->postJson($base.'/requests/'.$first->id.'/reject')->assertForbidden();
        $this->deleteJson($base.'/members/'.$first->id)->assertForbidden();

        Sanctum::actingAs($driver);
        $this->postJson($base.'/requests/'.$first->id.'/approve')->assertOk()
            ->assertJsonPath('data.participants_count', 2);
        $this->postJson($base.'/requests/'.$first->id.'/approve')->assertUnprocessable();
        $this->postJson($base.'/requests/'.$second->id.'/approve')->assertUnprocessable();
        $this->assertDatabaseHas('ride_users', ['ride_id' => $rideId, 'user_id' => $second->id, 'status' => 'requested']);
        $this->deleteJson($base.'/members/'.$first->id)->assertOk()
            ->assertJsonPath('data.participants_count', 1);
        Sanctum::actingAs($first);
        $this->getJson('/api/v1/rides')->assertOk()
            ->assertJsonPath('data.rides.0.is_joined', false)
            ->assertJsonPath('data.rides.0.pickup_street', null)
            ->assertJsonPath('data.rides.0.pickup_private_label', null)
            ->assertJsonPath('data.rides.0.contact_details', null);

        Sanctum::actingAs($driver);
        $this->postJson($base.'/requests/'.$second->id.'/approve')->assertOk()
            ->assertJsonPath('data.participants_count', 2);
    }

    public function test_ride_catalogs_have_matching_keys_and_placeholders(): void
    {
        $reference = Arr::dot(require lang_path('de/rides.php'));

        foreach (['de', 'en', 'fr', 'ar'] as $locale) {
            $catalog = Arr::dot(require lang_path($locale.'/rides.php'));
            $this->assertSame(array_keys($reference), array_keys($catalog), $locale.' key parity');

            foreach ($reference as $key => $source) {
                $this->assertSame(
                    $this->placeholders((string) $source),
                    $this->placeholders((string) $catalog[$key]),
                    $locale.' placeholder parity for '.$key,
                );
            }
        }
    }

    public function test_response_codes_remain_stable_while_text_and_notifications_are_localized(): void
    {
        $driver = $this->withRole('player', ['language' => 'fr']);
        $passenger = $this->withRole('player', ['language' => 'ar']);

        Sanctum::actingAs($driver);
        $rideId = $this->withHeader('X-App-Locale', 'fr')
            ->postJson('/api/v1/rides', $this->payload())
            ->assertCreated()
            ->assertHeader('Content-Language', 'fr')
            ->assertJsonPath('message', 'ride_created')
            ->assertJsonPath('message_text', __('rides.responses.ride_created', locale: 'fr'))
            ->json('data.id');

        Sanctum::actingAs($passenger);
        $this->withHeader('X-App-Locale', 'ar')
            ->postJson("/api/v1/rides/{$rideId}/join")
            ->assertOk()
            ->assertHeader('Content-Language', 'ar')
            ->assertJsonPath('message', 'requested')
            ->assertJsonPath('message_text', __('rides.responses.requested', locale: 'ar'));

        $notification = StoredNotification::query()
            ->where('user_id', $driver->id)
            ->where('type', 'ride.requested')
            ->firstOrFail();

        $this->assertSame('fr', data_get($notification->data, 'locale'));
        $this->assertSame(
            __('rides.notifications.requested_title', locale: 'fr'),
            data_get($notification->data, 'title'),
        );
        $this->assertSame(
            __('rides.notifications.requested_body', [
                'name' => $passenger->name,
                'from' => 'Koeln',
                'to' => 'Bonn',
            ], 'fr'),
            data_get($notification->data, 'body'),
        );
        $this->assertSame(
            'rides.notifications.requested_body',
            data_get($notification->data, 'i18n.body_key'),
        );
    }

    public function test_private_pickup_and_contact_are_revealed_only_after_driver_approval(): void
    {
        $driver = $this->withRole('player');
        $passenger = $this->withRole('player');

        Sanctum::actingAs($driver);
        $created = $this->postJson('/api/v1/rides', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.is_driver', true)
            ->assertJsonPath('data.pickup_private_label', 'Sporthalle, Trainingsweg 7, 50667 Koeln, DE, Eingang Nord')
            ->assertJsonPath('data.contact_details', 'Telefon nach Zusage');
        $rideId = $created->json('data.id');

        Sanctum::actingAs($passenger);
        $this->getJson('/api/v1/rides')
            ->assertOk()
            ->assertJsonPath('data.rides.0.id', $rideId)
            ->assertJsonPath('data.rides.0.pickup_public_label', 'Sporthalle - 50667 Koeln')
            ->assertJsonPath('data.rides.0.pickup_street', null)
            ->assertJsonPath('data.rides.0.pickup_private_label', null)
            ->assertJsonPath('data.rides.0.contact_details', null)
            ->assertJsonPath('data.rides.0.can_join', true);

        $this->postJson("/api/v1/rides/{$rideId}/join", [
            'message' => 'Ich bin pünktlich am Treffpunkt.',
        ])
            ->assertOk()
            ->assertJsonPath('data.has_pending_request', true)
            ->assertJsonPath('data.pickup_private_label', null);

        Sanctum::actingAs($driver);
        $this->getJson('/api/v1/rides')
            ->assertOk()
            ->assertJsonPath('data.rides.0.pending_requests.0.id', $passenger->id)
            ->assertJsonPath(
                'data.rides.0.pending_requests.0.message',
                'Ich bin pünktlich am Treffpunkt.',
            );

        $this->postJson("/api/v1/rides/{$rideId}/requests/{$passenger->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.participants_count', 2);

        Sanctum::actingAs($passenger);
        $this->getJson('/api/v1/rides')
            ->assertOk()
            ->assertJsonPath('data.rides.0.is_joined', true)
            ->assertJsonPath(
                'data.rides.0.pickup_private_label',
                'Sporthalle, Trainingsweg 7, 50667 Koeln, DE, Eingang Nord',
            )
            ->assertJsonPath('data.rides.0.contact_details', 'Telefon nach Zusage');
    }

    public function test_visibility_membership_and_driver_actions_are_enforced_server_side(): void
    {
        $driver = $this->withRole('player');
        $member = $this->withRole('player');
        $outsider = $this->withRole('player');
        $club = Club::factory()->create(['owner_id' => $driver->id]);
        $foreignClub = Club::factory()->create(['owner_id' => $outsider->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);

        $club->users()->syncWithoutDetaching([
            $driver->id => ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active'],
            $member->id => ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active'],
        ]);
        $team->users()->attach($driver->id, ['role' => 'Player']);
        $team->users()->attach($member->id, ['role' => 'Player']);

        Sanctum::actingAs($driver);
        $rideId = $this->postJson('/api/v1/rides', $this->payload([
            'visibility' => 'team',
            'club_id' => $club->id,
            'team_id' => $team->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.club_id', $club->id)
            ->assertJsonPath('data.team_id', $team->id)
            ->json('data.id');

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/rides')
            ->assertOk()
            ->assertJsonCount(1, 'data.rides')
            ->assertJsonPath('data.rides.0.id', $rideId);
        $this->putJson("/api/v1/rides/{$rideId}", $this->payload())
            ->assertForbidden();
        $this->deleteJson("/api/v1/rides/{$rideId}")
            ->assertForbidden();

        Sanctum::actingAs($outsider);
        $this->getJson('/api/v1/rides')
            ->assertOk()
            ->assertJsonCount(0, 'data.rides');

        $this->postJson('/api/v1/rides', $this->payload([
            'visibility' => 'club',
            'club_id' => $club->id,
        ]))->assertForbidden();

        $this->postJson('/api/v1/rides', $this->payload([
            'visibility' => 'team',
            'club_id' => $foreignClub->id,
            'team_id' => $team->id,
        ]))->assertForbidden();
    }

    public function test_capacity_lifecycle_and_minor_consent_gate_are_enforced(): void
    {
        $driver = $this->withRole('player');
        $passenger = $this->withRole('player');
        $minorWithoutConsent = $this->withRole('minor_pending_consent', [
            'birth_date' => now()->subYears(13)->toDateString(),
        ]);

        Sanctum::actingAs($driver);
        $rideId = $this->postJson('/api/v1/rides', $this->payload(['seats' => 2]))
            ->assertCreated()
            ->json('data.id');

        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/join")
            ->assertOk();

        Sanctum::actingAs($driver);
        $this->postJson("/api/v1/rides/{$rideId}/requests/{$passenger->id}/approve")
            ->assertOk();

        $this->putJson("/api/v1/rides/{$rideId}", $this->payload(['seats' => 1]))
            ->assertUnprocessable();

        Sanctum::actingAs($passenger);
        $this->postJson("/api/v1/rides/{$rideId}/leave")
            ->assertOk()
            ->assertJsonPath('data.participants_count', 1);

        Sanctum::actingAs($driver);
        $this->deleteJson("/api/v1/rides/{$rideId}")
            ->assertOk();
        $this->assertDatabaseMissing('rides', ['id' => $rideId]);

        Sanctum::actingAs($minorWithoutConsent);
        $this->getJson('/api/v1/rides')->assertForbidden();
        $this->postJson('/api/v1/rides', $this->payload())->assertForbidden();
    }

    public function test_club_owners_and_active_members_can_use_rides_without_a_global_player_role(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/rides')->assertOk();

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/rides')->assertOk();
    }

    public function test_unresolved_minor_cannot_use_rides_through_an_active_club_membership(): void
    {
        $owner = User::factory()->create();
        $minor = $this->withRole('minor_pending_consent', [
            'birth_date' => now()->subYears(13)->toDateString(),
        ]);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($minor->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);

        Sanctum::actingAs($minor);
        $this->getJson('/api/v1/rides')->assertForbidden();
    }

    public function test_global_club_admin_cannot_delete_an_unrelated_ride(): void
    {
        $driver = $this->withRole('player');
        $unrelatedClubAdmin = $this->withRole('club_admin');

        Sanctum::actingAs($driver);
        $rideId = $this->postJson('/api/v1/rides', $this->payload())
            ->assertCreated()
            ->json('data.id');

        Sanctum::actingAs($unrelatedClubAdmin);
        $this->deleteJson("/api/v1/rides/{$rideId}")->assertForbidden();
        $this->assertDatabaseHas('rides', ['id' => $rideId, 'driver_id' => $driver->id]);
    }

    public function test_notification_opens_current_ride_and_only_driver_can_decide_requests(): void
    {
        $driver = $this->withRole('player');
        $first = $this->withRole('player');
        $second = $this->withRole('player');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/rides', $this->payload(['seats' => 3]))->assertCreated()->json('data.id');
        $base = '/api/v1/rides/'.$id;
        foreach ([$first, $second] as $passenger) {
            Sanctum::actingAs($passenger);
            $this->postJson($base.'/join')->assertOk();
            $this->getJson($base)->assertOk()->assertJsonPath('data.pending_requests', [])->assertJsonPath('data.is_driver', false);
            $this->postJson($base.'/requests/'.$first->id.'/approve')->assertForbidden();
        }
        Sanctum::actingAs($driver);
        $this->getJson($base)->assertOk()->assertJsonCount(2, 'data.pending_requests');
        $notification = StoredNotification::where('user_id', $driver->id)->where('type', 'ride.requested')->firstOrFail();
        // Existing notifications with the former fallback are repaired when read.
        $notification->update(['data' => ['ride_id' => $id, 'mobile_url' => 'airmius://notifications', 'deep_link' => 'airmius://notifications']]);
        $this->getJson('/api/v1/notifications/'.$notification->id)->assertOk()->assertJsonPath('data.action_url', 'airmius://rides/'.$id);
        $this->postJson($base.'/requests/'.$first->id.'/approve')->assertOk()->assertJsonCount(1, 'data.pending_requests')->assertJsonPath('data.participants_count', 2);
        $this->postJson($base.'/requests/'.$second->id.'/reject')->assertOk()->assertJsonCount(0, 'data.pending_requests');
        $this->getJson($base)->assertOk()->assertJsonCount(0, 'data.pending_requests');
        $this->deleteJson($base)->assertOk();
        $this->getJson($base)->assertNotFound();
    }

    public function test_single_ride_lookup_does_not_bypass_visibility(): void
    {
        $driver = $this->withRole('player');
        $outsider = $this->withRole('player');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/rides', $this->payload(['visibility' => 'friends']))->assertCreated()->json('data.id');
        Sanctum::actingAs($outsider);
        $this->getJson('/api/v1/rides/'.$id)->assertForbidden();
    }

    public function test_rejected_or_withdrawn_request_cannot_expose_an_otherwise_hidden_ride(): void
    {
        $driver = $this->withRole('player');
        $waiting = $this->withRole('player');
        $rejected = $this->withRole('player');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/rides', $this->payload())->assertCreated()->json('data.id');
        $base = '/api/v1/rides/'.$id;
        foreach ([$waiting, $rejected] as $passenger) {
            Sanctum::actingAs($passenger);
            $this->postJson($base.'/join')->assertOk();
        }
        Sanctum::actingAs($driver);
        $this->postJson($base.'/requests/'.$rejected->id.'/reject')->assertOk();
        $this->putJson($base, $this->payload(['visibility' => 'friends']))->assertOk();
        Sanctum::actingAs($waiting);
        $this->getJson($base)->assertOk()->assertJsonPath('data.contact_details', null);
        $this->postJson($base.'/leave')->assertOk()->assertJsonPath('message', 'ride_request_withdrawn')
            ->assertJsonPath('data', null);
        $this->postJson($base.'/leave')->assertUnprocessable();
        foreach ([$waiting, $rejected] as $passenger) {
            Sanctum::actingAs($passenger);
            $this->getJson($base)->assertForbidden();
            $this->getJson('/api/v1/rides')->assertOk()->assertJsonCount(0, 'data.rides');
        }
    }

    public function test_departed_ride_cannot_be_approved_through_notification(): void
    {
        $driver = $this->withRole('player');
        $passenger = $this->withRole('player');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/rides', $this->payload())->assertCreated()->json('data.id');
        $base = '/api/v1/rides/'.$id;
        Sanctum::actingAs($passenger);
        $this->postJson($base.'/join')->assertOk();
        $this->travel(3)->hours();
        Sanctum::actingAs($driver);
        $this->postJson($base.'/requests/'.$passenger->id.'/approve')->assertUnprocessable();
        Sanctum::actingAs($passenger);
        $this->getJson($base)->assertOk()->assertJsonPath('data.pickup_private_label', null)
            ->assertJsonPath('data.contact_details', null)->assertJsonPath('data.users', []);
        $this->postJson($base.'/leave')->assertOk()->assertJsonPath('message', 'ride_request_withdrawn');
    }

    public function test_passenger_who_lost_access_cannot_receive_the_last_seat(): void
    {
        $driver = $this->withRole('player');
        $first = $this->withRole('player', [
            'birth_date' => now()->subYears(13)->toDateString(),
            'guardian_consent_at' => now()->subDay(),
        ]);
        $second = $this->withRole('player');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/rides', $this->payload(['seats' => 2]))->assertCreated()->json('data.id');
        $base = '/api/v1/rides/'.$id;
        foreach ([$first, $second] as $passenger) {
            Sanctum::actingAs($passenger);
            $this->postJson($base.'/join')->assertOk();
        }
        $first->forceFill(['guardian_consent_revoked_at' => now()])->save();
        Sanctum::actingAs($driver);
        $this->postJson($base.'/requests/'.$first->id.'/approve')->assertUnprocessable();
        $this->assertSame(0, StoredNotification::where('user_id', $first->id)->where('type', 'ride.request_approved')->count());
        $this->postJson($base.'/requests/'.$second->id.'/approve')->assertOk()->assertJsonPath('data.available_seats', 0);
        Sanctum::actingAs($first->fresh());
        $this->getJson($base)->assertForbidden();
        $this->postJson($base.'/leave')->assertOk()->assertJsonPath('data', null);
    }

    public function test_deleted_ride_notification_does_not_link_to_a_deleted_resource(): void
    {
        $data = \App\Support\NotificationRouting::normalizeActionData('ride.deleted', [
            'ride_id' => 12,
            'mobile_url' => 'airmius://rides/12',
            'url' => '/rides?ride=12',
        ]);
        $this->assertSame('airmius://rides?cancelled=1', $data['mobile_url']);
        $this->assertSame('/rides', $data['url']);
        $this->assertSame($data, \App\Support\NotificationRouting::normalizeActionData('ride.deleted', $data));
    }

    private function withRole(string $roleName, array $attributes = []): User
    {
        $role = Role::query()->firstOrCreate([
            'name' => $roleName,
            'guard_name' => 'web',
        ]);
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'visibility' => 'public',
            'club_id' => null,
            'team_id' => null,
            'from' => 'Koeln',
            'to' => 'Bonn',
            'pickup_name' => 'Sporthalle',
            'pickup_street' => 'Trainingsweg',
            'pickup_house_number' => '7',
            'pickup_postal_code' => '50667',
            'pickup_city' => 'Koeln',
            'pickup_country' => 'de',
            'pickup_note' => 'Eingang Nord',
            'departure_time' => now()->addHours(2)->toIso8601String(),
            'seats' => 3,
            'contact_details' => 'Telefon nach Zusage',
        ], $overrides);
    }

    /** @return array<int, string> */
    private function placeholders(string $value): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $value, $matches);

        $placeholders = array_values(array_unique($matches[0] ?? []));
        sort($placeholders);

        return $placeholders;
    }
}
