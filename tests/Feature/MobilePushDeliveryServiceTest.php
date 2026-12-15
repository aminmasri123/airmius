<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\Notification;
use App\Models\User;
use App\Services\MobilePushDeliveryService;
use App\Support\AppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class MobilePushDeliveryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.mobile_push.fcm.project_id', 'airmius');
    }

    public function test_friend_acceptance_automatically_queues_external_push(): void
    {
        Event::fake([NotificationCreated::class]);
        $user = User::factory()->create();
        $device = MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'friend-device',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'friend-device-token',
            'token_hash' => hash('sha256', 'friend-device-token'),
            'channels' => ['social_updates'],
            'permissions' => ['notifications' => true],
        ]);

        $notification = AppNotification::send($user, 'friend.accepted', [
            'title' => 'Freundschaftsanfrage bestätigt',
            'body' => 'Ihr seid jetzt verbunden.',
        ]);

        $delivery = MobilePushDelivery::firstOrFail();
        $this->assertSame($notification->id, $delivery->notification_id);
        $this->assertSame($device->id, $delivery->mobile_device_token_id);
        $this->assertSame('social_updates', $delivery->channel);
        $this->assertSame('queued', $delivery->status);
    }

    public function test_subscription_push_uses_the_notification_destination(): void
    {
        $user = User::factory()->create([
            'notification_channels' => ['push' => true, 'billing' => true],
        ]);
        MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'subscription-device',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'subscription-device-token',
            'token_hash' => hash('sha256', 'subscription-device-token'),
            'channels' => ['social_updates'],
            'permissions' => ['notifications' => true],
        ]);

        AppNotification::send($user, 'subscription.updated', [
            'title' => 'Abo aktualisiert',
            'body' => 'Dein Abo wurde aktualisiert.',
            'url' => '/settings',
            'deep_link' => 'airmius://dashboard',
        ], ['category' => 'billing']);

        $delivery = MobilePushDelivery::firstOrFail();
        $this->assertSame('airmius://dashboard', $delivery->payload['deep_link']);
        $this->assertSame('/settings', $delivery->payload['fallback_url']);
        $this->assertSame('billing', $delivery->payload['category']);
    }

    public function test_fcm_delivery_is_only_marked_sent_after_provider_acceptance(): void
    {
        Http::fake([
            'https://oauth.example/token' => Http::response(['access_token' => 'oauth-token']),
            'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/airmius/messages/42']),
        ]);

        [$notification, $device] = $this->notificationAndDevice();
        $service = new class extends MobilePushDeliveryService
        {
            protected function firebaseCredentials(): array
            {
                return ['client_email' => 'push@example.test', 'private_key' => 'unused', 'project_id' => 'airmius', 'token_uri' => 'https://oauth.example/token'];
            }

            protected function firebaseAssertion(array $credentials): string
            {
                return 'signed-assertion';
            }
        };

        $service->queueForNotification($notification);
        $summary = $service->dispatchQueued();

        $this->assertSame(['processed' => 1, 'sent' => 1, 'skipped' => 0, 'failed' => 0, 'retrying' => 0], $summary);
        $delivery = MobilePushDelivery::firstOrFail();
        $this->assertSame('sent', $delivery->status);
        $this->assertSame('projects/airmius/messages/42', $delivery->provider_message_id);
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/airmius/messages:send'
            && $request['message']['token'] === $device->token
            && $request['message']['android']['notification']['channel_id'] === 'airmius_notifications'
            && $request['message']['data']['notification_id'] === (string) $notification->id
            && $request['message']['android']['notification']['visibility'] === 'PRIVATE'
            && $request['message']['android']['notification']['tag'] === 'airmius-'.$notification->id
            && $request['message']['apns']['headers']['apns-collapse-id'] === 'airmius-'.$notification->id
            && $request['message']['apns']['payload']['aps']['alert']['title'] === 'Training');
    }

    public function test_a_notification_read_on_another_device_is_skipped_before_dispatch(): void
    {
        Http::fake();
        [$notification] = $this->notificationAndDevice();
        $service = app(MobilePushDeliveryService::class);
        $this->assertSame(1, $service->queueForNotification($notification)['queued']);
        $notification->update(['read' => true]);
        $this->assertSame(1, $service->dispatchQueued()['skipped']);
        $this->assertSame(0, $service->dispatchQueued()['processed']);
        $this->assertSame('notification_already_read', MobilePushDelivery::sole()->error);
        Http::assertNothingSent();
    }

    public function test_provider_failure_is_recorded_as_failed_instead_of_fake_sent(): void
    {
        config()->set('services.mobile_push.max_attempts', 1);
        Http::fake(['*' => Http::response(['error' => 'unavailable'], 503)]);
        [$notification] = $this->notificationAndDevice();
        $service = new class extends MobilePushDeliveryService
        {
            protected function firebaseCredentials(): array
            {
                return ['client_email' => 'push@example.test', 'private_key' => 'unused', 'project_id' => 'airmius', 'token_uri' => 'https://oauth.example/token'];
            }

            protected function firebaseAssertion(array $credentials): string
            {
                return 'signed-assertion';
            }
        };

        $service->queueForNotification($notification);
        $summary = $service->dispatchQueued();

        $this->assertSame(1, $summary['failed']);
        $this->assertSame('failed', MobilePushDelivery::firstOrFail()->status);
        $this->assertNull(MobilePushDelivery::firstOrFail()->sent_at);
    }

    public function test_transient_provider_failure_is_requeued_with_backoff(): void
    {
        config()->set('services.mobile_push.max_attempts', 5);
        config()->set('services.mobile_push.retry_base_seconds', 60);
        Http::fake(['*' => Http::response(['error' => 'temporarily unavailable'], 503)]);
        [$notification] = $this->notificationAndDevice();
        $service = new class extends MobilePushDeliveryService
        {
            protected function firebaseCredentials(): array
            {
                return ['client_email' => 'push@example.test', 'private_key' => 'unused', 'project_id' => 'airmius', 'token_uri' => 'https://oauth.example/token'];
            }
            protected function firebaseAssertion(array $credentials): string { return 'signed-assertion'; }
        };

        $service->queueForNotification($notification);
        $summary = $service->dispatchQueued();
        $delivery = MobilePushDelivery::firstOrFail();

        $this->assertSame(1, $summary['retrying']);
        $this->assertSame('queued', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->next_attempt_at);
        $this->assertNull($delivery->failed_at);
    }

    public function test_unregistered_fcm_token_is_failed_and_device_is_disabled(): void
    {
        Http::fake([
            'https://oauth.example/token' => Http::response(['access_token' => 'oauth-token']),
            'https://fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'UNREGISTERED']], 404),
        ]);
        [$notification, $device] = $this->notificationAndDevice();
        $service = new class extends MobilePushDeliveryService
        {
            protected function firebaseCredentials(): array
            {
                return ['client_email' => 'push@example.test', 'private_key' => 'unused', 'project_id' => 'airmius', 'token_uri' => 'https://oauth.example/token'];
            }
            protected function firebaseAssertion(array $credentials): string { return 'signed-assertion'; }
        };

        $service->queueForNotification($notification);
        $summary = $service->dispatchQueued();

        $this->assertSame(1, $summary['failed']);
        $this->assertSame('failed', MobilePushDelivery::firstOrFail()->status);
        $this->assertNotNull($device->fresh()->disabled_at);
    }

    public function test_user_channel_preferences_block_matching_push_notifications(): void
    {
        $user = User::factory()->create([
            'notification_channels' => [
                'club' => false,
                'billing' => true,
            ],
        ]);
        MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'club-device',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'club-device-token',
            'token_hash' => hash('sha256', 'club-device-token'),
            'channels' => ['club_billing'],
            'permissions' => ['notifications' => true],
        ]);
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'club.announcement',
            'data' => ['title' => 'Verein', 'body' => 'Neue Nachricht'],
        ]);

        $result = app(MobilePushDeliveryService::class)->queueForNotification($notification);

        $this->assertSame('user_channel_disabled', $result['reason']);
        $this->assertDatabaseCount('mobile_push_deliveries', 0);
    }

    public function test_membership_request_push_opens_the_club_request_inbox(): void
    {
        $user = User::factory()->create();
        MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'membership-device',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'membership-device-token',
            'token_hash' => hash('sha256', 'membership-device-token'),
            'channels' => ['club_billing'],
            'permissions' => ['notifications' => true],
        ]);
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'club.membership_request_created',
            'data' => [
                'title' => 'Neue Mitgliedschaftsanfrage',
                'body' => 'Eine Person möchte Mitglied werden.',
                'club_id' => 42,
                'membership_request_id' => 99,
            ],
        ]);

        app(MobilePushDeliveryService::class)->queueForNotification($notification);

        $this->assertSame(
            'airmius://clubs/42/membership-requests',
            MobilePushDelivery::firstOrFail()->payload['deep_link'],
        );
    }

    public function test_membership_decision_push_opens_the_applicant_request_status(): void
    {
        $user = User::factory()->create();
        MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'membership-status-device',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'membership-status-device-token',
            'token_hash' => hash('sha256', 'membership-status-device-token'),
            'channels' => ['club_billing'],
            'permissions' => ['notifications' => true],
        ]);
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'club.membership_request_declined',
            'data' => [
                'title' => 'Anfrage abgelehnt',
                'body' => 'Der Verein hat die Anfrage abgelehnt.',
                'club_id' => 42,
                'request_id' => 99,
            ],
        ]);

        app(MobilePushDeliveryService::class)->queueForNotification($notification);

        $this->assertSame(
            'airmius://membership-applications/99',
            MobilePushDelivery::firstOrFail()->payload['deep_link'],
        );
    }

    private function notificationAndDevice(): array
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'event.reminder',
            'data' => ['title' => 'Training', 'body' => 'In 30 Minuten', 'event_id' => 42],
        ]);
        $device = MobileDeviceToken::create([
            'personal_access_token_id' => $user->createToken('test-device')->accessToken->id,
            'user_id' => $user->id,
            'device_id' => 'device-1',
            'platform' => 'android',
            'provider' => 'fcm',
            'token' => 'real-device-token',
            'token_hash' => hash('sha256', 'real-device-token'),
            'channels' => ['event_reminders'],
            'permissions' => ['notifications' => true],
        ]);

        return [$notification, $device];
    }
}
