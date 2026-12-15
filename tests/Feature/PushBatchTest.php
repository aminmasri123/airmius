<?php

namespace Tests\Feature;

use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\User;
use App\Services\MobilePushDeliveryService;
use App\Support\OperationsMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PushBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $recipient;
    private MobilePushDeliveryService $push;
    private int $grants = 0;
    private int $messages = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.mobile_push.fcm.project_id' => 'qa-only']);
        $this->recipient = User::factory()->create(['notification_channels' => ['push' => true], 'notification_quiet_time' => 'none']);
        $this->push = new class extends MobilePushDeliveryService
        {
            protected function firebaseCredentials(): array
            {
                return ['token_uri' => 'https://oauth.example/token', 'client_email' => 'robot@example.test'];
            }

            protected function firebaseAssertion(array $credentials): string
            {
                return 'simulated';
            }
        };
    }

    private function batch(int $count): void
    {
        $login = $this->recipient->createToken('test-device');
        MobileDeviceToken::create([
            'user_id' => $this->recipient->id, 'personal_access_token_id' => $login->accessToken->id,
            'device_id' => 'sample', 'platform' => 'android', 'provider' => 'fcm',
            'token' => 'test-only', 'token_hash' => hash('sha256', 'test-only'),
            'permissions' => ['notifications' => true],
        ]);
        for ($i = 0; $i < $count; $i++) {
            $notification = $this->recipient->appNotifications()->create([
                'type' => 'event.reminder', 'data' => ['event_id' => 100 + $i], 'read' => false,
            ]);
            $this->assertSame(1, $this->push->queueForNotification($notification)['queued']);
        }
    }

    private function provider(?\Closure $onSend = null, ?\Closure $onGrant = null): void
    {
        Http::fake([
            'https://oauth.example/token' => function () use ($onGrant) {
                $onGrant?->__invoke();

                return Http::response(['access_token' => 'temporary-'.$this->grants++, 'expires_in' => 3600]);
            },
            'https://fcm.googleapis.com/*' => function (Request $request) use ($onSend) {
                $this->messages++;
                $this->assertArrayNotHasKey('personal_access_token_id', $request['message']['data']);
                return ($onSend && $response = $onSend($this->messages))
                    ? $response : Http::response(['name' => 'synthetic/'.$this->messages]);
            },
        ]);
    }

    public function test_one_grant_for_each_dispatch_batch_and_none_left_between_runs(): void
    {
        $count = getenv('AIRMIUS_QA_PUSH_BATCH') === '500' ? 500 : 12;
        $this->batch($count + 1);
        $this->provider();
        $queries = 0;
        DB::listen(static function () use (&$queries) {
            $queries++;
        });
        $started = hrtime(true);
        $result = $this->push->dispatchQueued($count);
        if ($count === 500) {
            fprintf(STDERR, "api batch=%d grants=%d sent=%d queries=%d duration_ms=%.1f\n",
                $count, $this->grants, $this->messages, $queries, (hrtime(true) - $started) / 1e6);
        }
        $this->assertSame($count, $result['sent']);
        $this->assertSame($count, $this->messages);
        $this->assertSame(1, $this->grants);
        $this->assertLessThanOrEqual(1 + 8 * $count, $queries);
        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        $this->assertSame(2, $this->grants);
        $this->assertSame($count + 1, MobilePushDelivery::where('status', 'sent')->count());
        $this->assertSame(0, MobilePushDelivery::where('payload', 'like', '%temporary-%')->count());
    }

    public static function recipientChanges(): array
    {
        return [
            ['read'], ['notification owner'], ['push disabled'], ['topic disabled'],
            ['device disabled'], ['device permission'], ['device channel'], ['token changed'],
            ['provider changed'], ['new login'], ['expired'], ['abilities revoked'],
        ];
    }

    #[DataProvider('recipientChanges')]
    public function test_a_change_during_oauth_prevents_delivery(string $change): void
    {
        $this->batch(1);
        $notice = $this->recipient->appNotifications()->sole();
        $device = MobileDeviceToken::sole();
        $this->provider(onGrant: function () use ($change, $notice, $device) {
            match ($change) {
                'read' => $notice->update(['read' => true]),
                'notification owner' => $notice->update(['user_id' => User::factory()->create()->id]),
                'push disabled' => $this->recipient->update(['notification_channels' => ['push' => false]]),
                'topic disabled' => $this->recipient->update(['notification_channels' => ['push' => true, 'club' => false]]),
                'device disabled' => $device->update(['disabled_at' => now()]),
                'device permission' => $device->update(['permissions' => ['notifications' => false]]),
                'device channel' => $device->update(['channels' => ['social_updates']]),
                'token changed' => $device->update(['token' => 'changed', 'token_hash' => hash('sha256', 'changed')]),
                'provider changed' => $device->update(['provider' => 'expo']),
                'new login' => $device->update(['personal_access_token_id' => $this->recipient->createToken('second')->accessToken->id]),
                'expired' => $this->recipient->tokens()->update(['expires_at' => now()->subMinute()]),
                'abilities revoked' => $this->recipient->tokens()->sole()->update(['abilities' => ['profile:read']]),
            };
        });

        $result = $this->push->dispatchQueued();
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $result['sent']);
        $this->assertSame(1, $this->grants);
        $this->assertSame(0, $this->messages);
        $this->assertSame('recipient_changed_before_send', MobilePushDelivery::sole()->error);
        Http::assertSentCount(1);
    }

    public function test_fresh_notice_and_current_topic_priority_are_used_without_sending_preferences(): void
    {
        $this->batch(1);
        $notice = $this->recipient->appNotifications()->sole();
        $this->provider(onGrant: function () use ($notice) {
            $this->recipient->update(['notification_channels' => ['push' => true, 'club' => false]]);
            $notice->update(['priority' => 'critical', 'data' => ['title' => 'Aktueller Titel']]);
        });

        $this->assertSame(1, $this->push->dispatchQueued()['sent']);
        Http::assertSent(function (Request $request) {
            $message = $request['message'] ?? null;

            return $message && $message['notification']['title'] === 'Aktueller Titel'
                && $message['data']['priority'] === 'critical'
                && ! array_intersect(['permissions', 'channels', 'notification_channels'], array_keys($message['data']));
        });
    }

    public function test_rejected_or_nearly_expired_grant_is_not_reused_for_another_delivery(): void
    {
        $this->batch(4);
        $this->provider(function (int $number) {
            if ($number === 1) {
                return Http::response([], 401);
            }
            if ($number === 2) {
                $this->travel(3595)->seconds();
            }

            return null;
        });
        $result = $this->push->dispatchQueued();
        $this->assertSame(3, $result['sent']);
        $this->assertSame(1, $result['retrying']);
        $this->assertSame(3, $this->grants);
        $this->assertSame(4, $this->messages);
        $this->assertSame(1, MobilePushDelivery::where('status', 'queued')->count());
    }

    public function test_reused_grant_does_not_bypass_a_revocation_by_a_second_device(): void
    {
        $this->batch(3);
        $this->provider(function (int $number) {
            if ($number === 1) {
                $this->recipient->tokens()->delete();
            }
        });
        $result = $this->push->dispatchQueued();
        $this->assertSame(1, $result['sent']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame(1, $this->messages);
    }

    public function test_monitor_counts_only_overdue_deliveries_outside_quiet_time_and_retry_grace(): void
    {
        config([
            'airmius_monitoring.mobile_push.enabled' => true,
            'airmius_monitoring.mobile_push.stale_queued_minutes' => 30,
            'services.mobile_push.fcm.credentials' => '',
            'airmius_monitoring.errors.log_file_patterns' => [],
            'airmius_monitoring.backup.enabled' => false,
        ]);
        $this->batch(3);
        $this->freezeTime();
        $jobs = MobilePushDelivery::orderBy('id')->get();
        $jobs[0]->update(['queued_at' => now()->subHours(9), 'next_attempt_at' => now()->addHour()]);
        $jobs[1]->update(['queued_at' => now()->subHours(2), 'next_attempt_at' => now()->subMinutes(29)]);
        $jobs[2]->update(['queued_at' => now(), 'next_attempt_at' => null]);
        $check = fn () => collect(app(OperationsMonitor::class)->run(24)['checks'])->firstWhere('key', 'stale_deliveries');
        $this->assertSame('ok', $check()['status']);
        $this->travel(2)->minutes();
        $this->assertSame('fail', $check()['status']);
        $this->assertSame(1, $check()['value']);
        $this->travel(30)->minutes();
        $this->assertSame(2, $check()['value']);
    }
}
