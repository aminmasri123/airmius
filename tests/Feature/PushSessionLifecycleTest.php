<?php

namespace Tests\Feature;

use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\Notification;
use App\Models\User;
use App\Services\MobilePushDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PushSessionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private PushTransportSpy $push;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->user = User::factory()->create(['notification_channels' => ['push' => true]]);
        $this->push = new PushTransportSpy;
    }

    private function register(string $login, string $device, string $address): void
    {
        Auth::forgetGuards();
        $this->withToken($login)->postJson('/api/v1/mobile/push-devices', [
            'device_id' => $device, 'platform' => 'android', 'provider' => 'fcm', 'token' => $address,
            'permissions' => ['notifications' => true],
        ])->assertSuccessful()->assertJsonMissingPath('data.device.personal_access_token_id');
    }

    private function queue(): Notification
    {
        $notification = $this->user->appNotifications()->create([
            'type' => 'event.reminder', 'data' => ['title' => 'Training', 'event_id' => 42], 'read' => false,
        ]);
        $this->push->queueForNotification($notification);

        return $notification;
    }

    public function test_a_member_import_token_cannot_manage_push_devices(): void
    {
        $external = $this->user->createToken('member-import', ['external.members:read', 'external.members:write']);
        $this->withToken($external->plainTextToken)->postJson('/api/v1/mobile/push-devices', [
            'device_id' => 'phone', 'platform' => 'android', 'provider' => 'fcm', 'token' => 'phone-address',
        ])->assertUnauthorized();
        $this->withToken($external->plainTextToken)->deleteJson('/api/v1/mobile/push-devices/phone')->assertUnauthorized();
        $this->assertDatabaseCount('mobile_device_tokens', 0);
    }

    public function test_a_login_restricted_to_member_import_no_longer_receives_queued_or_future_pushes(): void
    {
        $login = $this->user->createToken('phone');
        $this->register($login->plainTextToken, 'phone', 'phone-address');
        $this->queue();
        $login->accessToken->forceFill(['abilities' => ['external.members:read']])->save();
        $this->queue();
        $this->assertSame(1, $this->push->dispatchQueued()['skipped']);
        $this->assertDatabaseCount('mobile_push_deliveries', 1);
        $this->assertSame([], $this->push->sent);
        $this->assertSame(2, $this->user->appNotifications()->count());
    }

    public function test_unbound_legacy_installation_waits_for_an_authenticated_refresh_without_affecting_other_devices(): void
    {
        $legacy = MobileDeviceToken::create([
            'user_id' => $this->user->id, 'device_id' => 'legacy', 'platform' => 'android', 'provider' => 'fcm',
            'token' => 'legacy-address', 'token_hash' => hash('sha256', 'legacy-address'),
            'permissions' => ['notifications' => true],
        ]);
        $tablet = $this->user->createToken('tablet');
        $this->register($tablet->plainTextToken, 'tablet', 'tablet-address');
        $before = $this->queue();
        $this->assertSame(1, MobilePushDelivery::where('notification_id', $before->id)->count());
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $this->assertSame(['tablet'], $this->push->sent);
        $phone = $this->user->createToken('phone');
        $this->register($phone->plainTextToken, 'legacy', 'legacy-address');
        $this->assertSame($phone->accessToken->id, $legacy->fresh()->personal_access_token_id);
        $this->queue();
        $this->assertSame(2, $this->push->dispatchQueued()['sent']);
        $this->assertDatabaseCount('mobile_device_tokens', 2);
    }

    public function test_unbound_deferred_job_is_not_revived_by_the_first_device_refresh(): void
    {
        $notice = $this->queue();
        $device = MobileDeviceToken::create([
            'user_id' => $this->user->id, 'device_id' => 'legacy', 'platform' => 'ios', 'provider' => 'fcm',
            'token' => 'old-address', 'token_hash' => hash('sha256', 'old-address'),
            'permissions' => ['notifications' => true],
        ]);
        MobilePushDelivery::create([
            'user_id' => $this->user->id, 'mobile_device_token_id' => $device->id,
            'notification_id' => $notice->id, 'channel' => 'event_reminders', 'provider' => 'fcm',
            'status' => 'queued', 'queued_at' => now()->subHour(),
        ]);
        $this->register($this->user->createToken('new')->plainTextToken, 'legacy', 'new-address');
        $this->assertSame(1, $this->push->dispatchQueued()['skipped']);
        $this->assertSame([], $this->push->sent);
        $this->assertFalse((bool) $notice->fresh()->read);
    }

    public function test_new_login_does_not_inherit_the_previous_logins_deferred_deliveries(): void
    {
        $first = $this->user->createToken('first');
        $this->register($first->plainTextToken, 'phone', 'address');
        $before = $this->queue();
        Auth::forgetGuards();
        $this->withToken($first->plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();
        $later = $this->user->createToken('next');
        $this->register($later->plainTextToken, 'phone', 'address');
        $after = $this->queue();
        $result = $this->push->dispatchQueued();
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['sent']);
        $this->assertDatabaseHas('mobile_push_deliveries', ['notification_id' => $before->id, 'status' => 'skipped']);
        $this->assertDatabaseHas('mobile_push_deliveries', ['notification_id' => $after->id, 'status' => 'sent']);
    }

    public function test_rotating_the_provider_address_within_one_login_preserves_a_pending_delivery(): void
    {
        $login = $this->user->createToken('phone');
        $this->register($login->plainTextToken, 'phone', 'original');
        $this->queue();
        $this->register($login->plainTextToken, 'phone', 'changed');
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $delivery = MobilePushDelivery::sole();
        $this->assertSame('changed', $delivery->device->token);
        $this->assertArrayNotHasKey('personal_access_token_id', $delivery->toArray());
        $this->assertArrayNotHasKey('personal_access_token_id', $delivery->payload);
    }

    public function test_cookie_session_cannot_replace_a_mobile_device_binding(): void
    {
        $new = $this->user->createToken('phone');
        $this->register($new->plainTextToken, 'phone', 'address');
        Auth::forgetGuards();
        $this->withoutToken()->actingAs($this->user->fresh(), 'web')
            ->postJson('/api/v1/mobile/push-devices', [
                'device_id' => 'phone', 'platform' => 'android', 'provider' => 'fcm', 'token' => 'other',
            ])->assertUnauthorized();
        $this->assertSame('address', MobileDeviceToken::sole()->token);
        $this->assertSame($new->accessToken->id, MobileDeviceToken::sole()->personal_access_token_id);
    }

    public function test_logout_without_separate_device_delete_only_detaches_this_login(): void
    {
        $phone = $this->user->createToken('phone');
        $tablet = $this->user->createToken('tablet');
        $this->register($phone->plainTextToken, 'phone', 'address-a');
        $this->register($tablet->plainTextToken, 'tablet', 'address-b');
        $this->queue();
        Auth::forgetGuards();
        $this->withToken($phone->plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $phone->accessToken->id]);
        $next = $this->queue();
        $this->assertSame(1, MobilePushDelivery::where('notification_id', $next->id)->count());
        $this->assertSame(2, $this->push->dispatchQueued()['sent']);
        $this->assertSame(['tablet', 'tablet'], $this->push->sent);
        $this->assertNotNull(MobileDeviceToken::where('device_id', 'phone')->sole()->disabled_at);
    }

    public function test_expired_and_remotely_revoked_sessions_cannot_receive_deferred_or_new_notifications(): void
    {
        $phone = $this->user->createToken('phone', ['*'], now()->addMinute());
        $tablet = $this->user->createToken('tablet');
        $this->register($phone->plainTextToken, 'phone', 'address-a');
        $this->register($tablet->plainTextToken, 'tablet', 'address-b');
        $this->queue();
        $this->assertSame(2, MobilePushDelivery::count());
        $this->travel(2)->minutes();
        $tablet->accessToken->delete();
        $this->assertSame(2, $this->push->dispatchQueued()['skipped']);
        $this->assertSame([], $this->push->sent);
        $this->assertDatabaseMissing('mobile_push_deliveries', ['notification_id' => $this->queue()->id]);
    }

    public function test_late_signout_from_a_previous_login_cannot_disable_the_current_installation(): void
    {
        $previous = $this->user->createToken('phone');
        $current = $this->user->createToken('phone');
        $this->register($previous->plainTextToken, 'phone', 'address-a');
        $this->register($current->plainTextToken, 'phone', 'address-b');
        Auth::forgetGuards();
        $this->withToken($previous->plainTextToken)->deleteJson('/api/v1/mobile/push-devices/phone')->assertNotFound();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->queue();
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $this->assertSame(['phone'], $this->push->sent);
    }

    public function test_requeueing_one_notification_does_not_duplicate_delivery_before_or_after_dispatch(): void
    {
        $this->register($this->user->createToken('a')->plainTextToken, 'phone', 'address-a');
        $notice = $this->queue();
        $this->assertSame(0, $this->push->queueForNotification($notice)['queued']);
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $this->assertSame(0, $this->push->queueForNotification($notice)['queued']);
        $this->assertSame(0, $this->push->dispatchQueued()['processed']);
        $this->assertSame(1, MobilePushDelivery::count());
    }

    public function test_overlapping_dispatchers_do_not_both_send_the_same_row(): void
    {
        $this->register($this->user->createToken('a')->plainTextToken, 'phone', 'address-a');
        $this->queue();
        $other = new PushTransportSpy;
        $this->push->during = fn () => $other->dispatchQueued();
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $this->assertSame([], $other->sent);
        $this->assertSame(1, MobilePushDelivery::sole()->attempts);
    }

    public function test_read_or_unregistered_while_a_previous_delivery_is_sending(): void
    {
        $this->register($this->user->createToken('a')->plainTextToken, 'phone', 'address-a');
        $this->register($this->user->createToken('b')->plainTextToken, 'tablet', 'address-b');
        $this->queue();
        $next = $this->queue();
        $this->push->during = function (MobilePushDelivery $first) use ($next) {
            $next->update(['read' => true]);
            MobileDeviceToken::whereKeyNot($first->mobile_device_token_id)->update(['disabled_at' => now()]);
        };
        $summary = $this->push->dispatchQueued();
        $this->assertSame(1, $summary['sent']);
        $this->assertSame(3, $summary['skipped']);
        $this->assertCount(1, $this->push->sent);
    }

    public function test_firebase_token_wait_cannot_restore_an_already_read_or_revoked_delivery(): void
    {
        $login = $this->user->createToken('a');
        $this->register($login->plainTextToken, 'phone', 'address-a');
        $notice = $this->queue();
        $this->queue();
        $calls = 0;
        Http::fake([
            'https://oauth.example/token' => function () use (&$calls, $notice, $login) {
                if (++$calls === 1) {
                    $notice->update(['read' => true]);
                } else {
                    $login->accessToken->delete();
                }

                return Http::response(['access_token' => 'local-access']);
            },
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'test-only']),
        ]);
        $provider = new class extends MobilePushDeliveryService {
            protected function firebaseCredentials(): array
            {
                return ['project_id' => 'local', 'token_uri' => 'https://oauth.example/token'];
            }

            protected function firebaseAssertion(array $credentials): string
            {
                return 'test-only';
            }
        };

        $this->assertSame(2, $provider->dispatchQueued()['skipped']);
        $this->assertSame(2, $calls);
        Http::assertSentCount(2);
        $this->assertSame(2, MobilePushDelivery::where('status', 'skipped')->whereNull('next_attempt_at')->count());
    }

    public function test_private_application_metadata_is_not_part_of_push_data(): void
    {
        $this->register($this->user->createToken('a')->plainTextToken, 'phone', 'address-a');
        $notice = Notification::create([
            'user_id' => $this->user->id, 'type' => 'event.reminder', 'read' => false,
            'data' => [
                'event_id' => 42, 'access_token' => 'private-marker-access',
                'nested' => ['authorization' => 'private-marker-auth'],
                'email' => 'private-marker-mail', 'session_id' => 'private-marker-id',
            ],
        ]);
        $this->push->queueForNotification($notice);
        $payload = MobilePushDelivery::sole()->payload;
        $this->assertSame(42, $payload['data']['event_id']);
        $this->assertSame($notice->id, $payload['notification_id']);
        $this->assertStringNotContainsString('private-marker', json_encode($payload));
    }

    public function test_registration_already_authenticated_before_logout_must_not_reclaim_another_accounts_device(): void
    {
        $old = $this->user->createToken('old');
        $this->register($old->plainTextToken, 'phone', 'address-a');
        $newUser = User::factory()->create();
        $new = $newUser->createToken('new');
        $this->register($new->plainTextToken, 'new-install', 'address-a');
        // Simulate request A paused after token lookup while another process logs out.
        $stale = $old->accessToken->fresh();
        $old->accessToken->delete();
        Auth::forgetGuards();
        $this->actingAs($this->user->withAccessToken($stale), 'sanctum')
            ->postJson('/api/v1/mobile/push-devices', [
                'device_id' => 'phone', 'platform' => 'android', 'provider' => 'fcm', 'token' => 'address-a',
            ])->assertUnauthorized();

        $this->assertSame($newUser->id, MobileDeviceToken::whereNull('disabled_at')->sole()->user_id);
    }

    public function test_delayed_registration_from_an_older_login_cannot_replace_the_new_binding(): void
    {
        $previous = $this->user->createToken('old');
        $current = $this->user->createToken('new');
        $this->register($current->plainTextToken, 'phone', 'address-b');
        Auth::forgetGuards();
        $this->withToken($previous->plainTextToken)->postJson('/api/v1/mobile/push-devices', [
            'device_id' => 'phone', 'platform' => 'android', 'provider' => 'fcm', 'token' => 'address-a',
        ])->assertConflict();
        $this->assertSame('address-b', MobileDeviceToken::sole()->token);

        $this->postJson('/api/v1/mobile/push-devices', [
            'device_id' => 'new-install', 'platform' => 'android', 'provider' => 'fcm', 'token' => 'address-b',
        ])->assertConflict();
        $this->assertSame($current->accessToken->id, MobileDeviceToken::sole()->personal_access_token_id);
        $this->register($previous->plainTextToken, 'unrelated', 'address-c');
    }

    public function test_delayed_provider_error_does_not_disable_a_refreshed_token_or_store_response_text(): void
    {
        $login = $this->user->createToken('a')->plainTextToken;
        $this->register($login, 'phone', 'address-a');
        $this->queue();
        $this->push->during = function () use ($login) {
            $this->register($login, 'phone', 'address-b');
            throw new \RuntimeException('UNREGISTERED private-marker-device');
        };
        $this->assertSame(1, $this->push->dispatchQueued()['failed']);
        $this->assertNull(MobileDeviceToken::sole()->disabled_at);
        $this->assertStringNotContainsString('private-marker-device', MobilePushDelivery::sole()->error);
        $this->queue();
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
    }
}

final class PushTransportSpy extends MobilePushDeliveryService
{
    public array $sent = [];
    public ?\Closure $during = null;

    protected function sendToProvider(MobilePushDelivery $delivery): string
    {
        $this->sent[] = $delivery->device->device_id;
        $during = $this->during;
        $this->during = null;
        if ($during) {
            $during($delivery);
        }

        return 'local-'.$delivery->id;
    }
}
