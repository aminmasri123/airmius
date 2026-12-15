<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\User;
use App\Services\MobilePushDeliveryService;
use App\Support\AppNotification;
use App\Support\NotificationRouting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationAccountIsolationTest extends TestCase
{
    use RefreshDatabase;

    private MobilePushDeliveryService $push;
    private array $logins = [];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([NotificationCreated::class]);
        Http::preventStrayRequests();
        $this->push = new class extends MobilePushDeliveryService
        {
            protected function sendToProvider(MobilePushDelivery $delivery): string
            {
                return 'simulated-'.$delivery->user_id;
            }
        };
        $this->app->instance(MobilePushDeliveryService::class, $this->push);
    }

    private function register(User $user, string $device, string $token, bool $allowed = true): void
    {
        Auth::forgetGuards();
        $this->logins[$user->id][$device] ??= $user->createToken($device)->plainTextToken;
        $this->withToken($this->logins[$user->id][$device]);
        $this->postJson('/api/v1/mobile/push-devices', [
            'device_id' => $device, 'platform' => 'android', 'provider' => 'fcm',
            'token' => $token, 'timezone' => 'Europe/Berlin',
            'permissions' => ['notifications' => $allowed],
        ])->assertSuccessful();
    }

    public function test_reused_token_cannot_receive_another_accounts_pending_or_new_push(): void
    {
        [$first, $second] = User::factory()->count(2)->create(['notification_channels' => ['push' => true]]);
        $this->register($first, 'phone', 'shared');
        $this->register($first, 'tablet', 'tablet-first');
        $pending = AppNotification::send($first, 'friend.accepted', ['title' => 'A']);
        $this->register($second, 'new-install', 'shared');
        $this->deleteJson('/api/v1/mobile/push-devices/tablet')->assertNotFound();
        $this->assertNotNull(MobileDeviceToken::where('device_id', 'phone')->firstOrFail()->disabled_at);
        $later = AppNotification::send($first, 'friend.accepted', ['title' => 'A again']);
        $current = AppNotification::send($second, 'friend.accepted', ['title' => 'B']);
        $this->assertSame(1, MobilePushDelivery::where('notification_id', $later->id)->count());
        $this->assertSame(1, MobilePushDelivery::where('notification_id', $current->id)->count());
        $summary = $this->push->dispatchQueued();
        $this->assertSame(1, $summary['skipped']);
        $this->assertSame(3, $summary['sent']);
        $this->assertDatabaseHas('mobile_push_deliveries', ['notification_id' => $pending->id, 'status' => 'skipped']);
        $this->deleteJson('/api/v1/mobile/push-devices/new-install')->assertOk();
        $afterLogout = AppNotification::send($second, 'friend.accepted', ['title' => 'B after logout']);
        $this->assertDatabaseMissing('mobile_push_deliveries', ['notification_id' => $afterLogout->id]);
    }

    public function test_permission_and_topic_revocation_apply_to_pending_messages(): void
    {
        $user = User::factory()->create(['notification_channels' => ['push' => true, 'club' => true]]);
        $this->register($user, 'phone', 'token');
        AppNotification::send($user, 'friend.accepted', ['title' => 'Queued']);
        $this->register($user, 'phone', 'token', false);
        $this->assertSame(1, $this->push->dispatchQueued()['skipped']);
        $this->register($user, 'phone', 'token');
        AppNotification::send($user, 'friend.accepted', ['title' => 'Queued again']);
        $user->update(['notification_channels' => ['push' => true, 'club' => false]]);
        $this->assertSame(1, $this->push->dispatchQueued()['skipped']);
        $this->assertSame(0, MobilePushDelivery::where('status', 'sent')->count());
    }

    public function test_sunday_quiet_hours_and_dedupe_respect_local_time_and_critical_exceptions(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00 UTC'));
        $user = User::factory()->create([
            'notification_channels' => ['push' => true, 'club' => true],
            'notification_quiet_time' => 'weekend',
        ]);
        $this->register($user, 'phone', 'token');
        $this->register($user, 'tablet', 'second-token');
        foreach ([1, 2] as $attempt) {
            AppNotification::send($user, 'friend.accepted', ['title' => 'Hello'], ['dedupe_key' => 'same-event']);
        }
        $this->assertSame(1, $user->appNotifications()->count());
        $this->assertSame(2, MobilePushDelivery::count());
        $this->assertSame('2026-12-14 07:00:00', MobilePushDelivery::firstOrFail()->next_attempt_at?->toDateTimeString());
        AppNotification::send($user, 'security.password_reset', ['title' => 'Security']);
        $this->assertSame(2, $this->push->dispatchQueued()['sent']);
        $this->assertSame(2, MobilePushDelivery::where('status', 'queued')->count());
        $this->travelTo(Carbon::parse('2026-12-14 07:00:00 UTC'));
        $this->assertSame(2, $this->push->dispatchQueued()['sent']);
    }

    public function test_unknown_notifications_do_not_expose_unsafe_or_malformed_actions(): void
    {
        foreach (['//other.test', '/\\other.test', 'https://other.test/x', 'javascript:void(0)', ['unexpected']] as $value) {
            $data = NotificationRouting::normalizeActionData('legacy.unknown', [
                'url' => $value, 'action_url' => $value, 'mobile_url' => $value, 'deep_link' => $value,
            ]);
            $this->assertNull($data['url'] ?? null);
            $this->assertNull($data['action_url'] ?? null);
            $this->assertSame('airmius://notifications', $data['deep_link']);
        }
    }
}
