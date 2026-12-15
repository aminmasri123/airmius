<?php

namespace App\Services;

use App\Models\MobileDeviceToken;
use App\Models\MobilePushDelivery;
use App\Models\Notification;
use App\Models\User;
use App\Support\Api\V1\MobileSyncContract;
use App\Support\NotificationRouting;
use Carbon\Carbon;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MobilePushDeliveryService
{
    // Only the provider grant is shared, never a recipient, device or its permissions.
    private ?array $batchGrant = null;

    public const CONTRACT_VERSION = '2026-06-03';

    public function queueForNotification(Notification $notification): array
    {
        $channel = $this->channelForType($notification->type);

        if ($channel === null) {
            return [
                'queued' => 0,
                'channel' => null,
                'reason' => 'unsupported_notification_type',
            ];
        }

        $user = User::query()->find($notification->user_id);
        if ($user && ! $this->userAcceptsNotification($user, $notification, $channel)) {
            return [
                'queued' => 0,
                'channel' => $channel,
                'reason' => 'user_channel_disabled',
            ];
        }

        $devices = MobileDeviceToken::query()
            ->where('user_id', $notification->user_id)
            ->activeForPush()
            ->get()
            ->filter(fn (MobileDeviceToken $device) => $this->deviceAcceptsChannel($device, $channel))
            // A device can be registered more than once after reinstall or
            // token refresh. Queue one push per unique provider token so a
            // single status change cannot notify the same phone repeatedly.
            ->unique(fn (MobileDeviceToken $device) => $device->provider.'|'.$device->token)
            ->values();

        if ($devices->isEmpty()) {
            return ['queued' => 0, 'channel' => $channel, 'reason' => 'no_active_matching_devices'];
        }

        // Serialize retries for this notification, never the network request itself.
        $queued = DB::transaction(function () use ($notification, $devices, $channel, $user) {
            $current = Notification::query()->where('user_id', $notification->user_id)
                ->lockForUpdate()->find($notification->id);
            if (! $current || $current->read) {
                return 0;
            }
            $existing = MobilePushDelivery::where('notification_id', $current->id)
                ->lockForUpdate()->pluck('mobile_device_token_id')->all();
            $payload = $this->payloadFor($current, $channel);
            $count = 0;
            foreach ($devices as $device) {
                if (in_array($device->id, $existing, true)) {
                    continue;
                }
                MobilePushDelivery::query()->create([
                    'notification_id' => $current->id,
                    'mobile_device_token_id' => $device->id,
                    'personal_access_token_id' => $device->personal_access_token_id,
                    'user_id' => $current->user_id,
                    'channel' => $channel,
                    'provider' => $device->provider,
                    'status' => 'queued',
                    'payload' => $payload,
                    'queued_at' => now(),
                    'next_attempt_at' => $this->nextAllowedAttemptAt($user, $device, $current),
                ]);
                $count++;
            }

            return $count;
        }, 3);

        return [
            'queued' => $queued,
            'channel' => $channel,
            'reason' => $queued > 0 ? 'queued' : 'already_handled',
        ];
    }

    public function dispatchQueued(int $limit = 100): array
    {
        $this->batchGrant = [];
        try {
            return $this->processBatch($limit);
        } finally {
            $this->batchGrant = null;
        }
    }

    private function processBatch(int $limit): array
    {
        $summary = [
            'processed' => 0,
            'sent' => 0,
            'skipped' => 0,
            'failed' => 0,
            'retrying' => 0,
        ];

        $due = MobilePushDelivery::query()
            ->where('status', 'queued')
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));

        (clone $due)->oldest('queued_at')->oldest('id')->limit($limit)
            ->pluck('id')
            ->each(function ($id) use (&$summary, $due) {
                // A short lease survives a worker crash. The condition makes a second worker
                // skip both claimed and completed rows, even with the same initial batch.
                $claimed = (clone $due)->whereKey($id)->update(['next_attempt_at' => now()->addMinutes(2)]);
                if (! $claimed) {
                    return;
                }
                // A preceding network call may have taken seconds. Re-read the current
                // device, permissions and read state only after claiming this specific row.
                $delivery = MobilePushDelivery::with([
                    'device' => fn ($q) => $q->activeForPush()->with('user'),
                    'notification',
                ])->find($id);
                if (! $delivery) {
                    return;
                }
                $summary['processed']++;

                if (! $delivery->device || $delivery->device->disabled_at
                    || $delivery->personal_access_token_id === null
                    || $delivery->device->personal_access_token_id !== $delivery->personal_access_token_id
                    || $delivery->device->user_id !== $delivery->user_id
                    || $delivery->device->provider !== $delivery->provider) {
                    $delivery->update([
                        'status' => 'skipped',
                        'next_attempt_at' => null,
                        'error' => 'device_disabled_or_missing',
                        'failed_at' => now(),
                    ]);
                    $summary['skipped']++;

                    return;
                }

                $notification = $delivery->notification;
                $user = $delivery->device->user;
                if ($notification?->read) {
                    // This includes items read on the web or a second device
                    // while the delivery was deferred during quiet hours.
                    $delivery->update(['status' => 'skipped', 'next_attempt_at' => null, 'error' => 'notification_already_read']);
                    $summary['skipped']++;

                    return;
                }
                if (! $user || ! $notification || $notification->user_id !== $delivery->user_id
                    || ! $this->deviceAcceptsChannel($delivery->device, $delivery->channel)
                    || ! $this->userAcceptsNotification($user, $notification, $delivery->channel)) {
                    $delivery->update([
                        'status' => 'skipped',
                        'next_attempt_at' => null,
                        'error' => 'notification_missing_or_permission_revoked',
                        'failed_at' => now(),
                    ]);
                    $summary['skipped']++;

                    return;
                }

                if ($deferUntil = $this->nextAllowedAttemptAt($user, $delivery->device, $notification)) {
                    $delivery->update(['next_attempt_at' => $deferUntil]);
                    $summary['retrying']++;

                    return;
                }

                if (! filled($delivery->device->token)) {
                    $delivery->update([
                        'status' => 'failed',
                        'next_attempt_at' => null,
                        'error' => 'device_token_missing',
                        'failed_at' => now(),
                    ]);
                    $summary['failed']++;

                    return;
                }

                try {
                    $delivery->increment('attempts', 1, ['last_attempt_at' => now()]);
                    $messageId = $this->sendToProvider($delivery);
                    if ($messageId === null) {
                        $delivery->update(['status' => 'skipped', 'next_attempt_at' => null, 'error' => 'recipient_changed_before_send']);
                        $summary['skipped']++;

                        return;
                    }
                    $delivery->update([
                        'status' => 'sent',
                        'next_attempt_at' => null,
                        'provider_message_id' => $messageId,
                        'sent_at' => now(),
                        'failed_at' => null,
                        'error' => null,
                    ]);
                    $summary['sent']++;
                } catch (\Throwable $error) {
                    if ($error instanceof RequestException && in_array($error->response->status(), [401, 403], true)) {
                        $this->batchGrant = [];
                    }
                    $permanent = $this->isPermanentDeviceError($error);
                    if ($permanent) {
                        // A refreshed provider address or a new login must survive an old response.
                        MobileDeviceToken::query()->whereKey($delivery->mobile_device_token_id)
                            ->where('token_hash', $delivery->device->token_hash)
                            ->where('personal_access_token_id', $delivery->device->personal_access_token_id)
                            ->where('provider', $delivery->provider)
                            ->where('user_id', $delivery->user_id)
                            ->update(['disabled_at' => now()]);
                    }

                    $maxAttempts = max(1, (int) config('services.mobile_push.max_attempts', 5));
                    $willRetry = ! $permanent && $delivery->attempts < $maxAttempts;
                    $delivery->update([
                        'status' => $willRetry ? 'queued' : 'failed',
                        'error' => $permanent ? 'provider_device_rejected'
                            : ($error instanceof RequestException ? 'provider_http_'.$error->response->status() : 'provider_delivery_failed'),
                        'next_attempt_at' => $willRetry ? now()->addSeconds($this->retryDelay($delivery->attempts)) : null,
                        'failed_at' => $willRetry ? null : now(),
                    ]);
                    $summary[$willRetry ? 'retrying' : 'failed']++;
                }
            });

        return $summary;
    }

    public function channelForType(string $type): ?string
    {
        return match (true) {
            Str::startsWith($type, 'event.') || Str::contains($type, 'participation') => 'event_reminders',
            Str::startsWith($type, 'chat.') || Str::contains($type, 'message') => 'chat_mentions',
            Str::startsWith($type, 'friend.') || Str::startsWith($type, 'social.') => 'social_updates',
            Str::startsWith($type, 'training.') => 'training_updates',
            Str::startsWith($type, 'nutrition.water.') => 'hydration_reminders',
            Str::startsWith($type, 'sport_matching.') => 'social_updates',
            Str::startsWith($type, 'commerce.') || Str::startsWith($type, 'marketplace.') || Str::startsWith($type, 'outfit.') => 'commerce_orders',
            Str::startsWith($type, 'club.') || Str::startsWith($type, 'invoice.') || Str::contains($type, 'billing') => 'club_billing',
            // Every in-app notification should also have an external push
            // fallback. Types without a dedicated channel use the social
            // channel so they are not silently discarded.
            default => 'social_updates',
        };
    }

    protected function deviceAcceptsChannel(MobileDeviceToken $device, string $channel): bool
    {
        $permissions = $device->permissions ?? [];

        if (array_key_exists('notifications', $permissions) && ! $permissions['notifications']) {
            return false;
        }

        $channels = array_filter($device->channels ?? []);

        return $channels === [] || in_array($channel, $channels, true);
    }

    protected function userAcceptsNotification(User $user, Notification $notification, string $channel): bool
    {
        return NotificationRouting::transportEnabled($user, 'push')
            && NotificationRouting::topicEnabled(
                $user,
                $notification->type,
                $notification->category,
                $notification->priority,
            );
    }

    protected function nextAllowedAttemptAt(?User $user, MobileDeviceToken $device, Notification $notification): ?Carbon
    {
        if (! $user || NotificationRouting::bypassesQuietHours(
            NotificationRouting::normalizePriority($notification->priority, $notification->type),
            $notification->data ?? [],
        )) {
            return null;
        }

        $quietTime = (string) ($user->notification_quiet_time ?? '');
        if ($quietTime === '' || $quietTime === 'none') {
            return null;
        }

        try {
            $timezone = new \DateTimeZone($device->timezone ?: config('app.timezone', 'UTC'));
        } catch (\Throwable) {
            $timezone = new \DateTimeZone(config('app.timezone', 'UTC'));
        }

        $localNow = now($timezone);
        if ($quietTime === 'weekend') {
            if ($localNow->dayOfWeekIso < 6) {
                return null;
            }

            return $localNow->copy()->next(Carbon::MONDAY)->setTime(8, 0)->setTimezone(config('app.timezone', 'UTC'));
        }

        $startHour = $quietTime === 'early' ? 20 : 22;
        $endHour = $quietTime === 'early' ? 8 : 7;
        $isQuiet = $localNow->hour >= $startHour || $localNow->hour < $endHour;
        if (! $isQuiet) {
            return null;
        }

        $end = $localNow->copy()->setTime($endHour, 0);
        if ($localNow->hour >= $startHour) {
            $end->addDay();
        }

        return $end->setTimezone(config('app.timezone', 'UTC'));
    }

    protected function payloadFor(Notification $notification, string $channel): array
    {
        $data = NotificationRouting::normalizeActionData(
            $notification->type,
            $notification->data ?? [],
        );
        $channelContract = collect(MobileSyncContract::pushChannels())
            ->firstWhere('key', $channel) ?? [];
        $deepLink = $this->replacePlaceholders((string) Arr::get(
            $data,
            'deep_link',
            Arr::get($channelContract, 'deep_link', 'airmius://dashboard'),
        ), $data);
        $fallbackUrl = $this->replacePlaceholders((string) Arr::get(
            $data,
            'url',
            Arr::get($data, 'action_url', Arr::get($channelContract, 'fallback_url', '/dashboard')),
        ), $data);

        // New/withdrawn requests belong in the club inbox instead of the
        // billing area. This also repairs deliveries created before the
        // dedicated mobile URL was stored.
        if ($this->isMembershipRequestInboxNotification($notification)) {
            $clubId = $data['club_id'] ?? null;
            if (is_int($clubId) || (is_string($clubId) && ctype_digit($clubId))) {
                $deepLink = 'airmius://clubs/'.$clubId.'/membership-requests';
                $fallbackUrl = '/club-memberships?tab=requests&club_id='.$clubId;
            }
        }

        // Approval/decline notifications belong to the applicant and must
        // open the concrete request status. This also repairs older
        // notifications that only contained request_id.
        if ($this->isMembershipRequestStatusNotification($notification)) {
            $requestId = $data['membership_request_id'] ?? $data['request_id'] ?? null;
            if (is_int($requestId) || (is_string($requestId) && ctype_digit($requestId))) {
                $deepLink = 'airmius://membership-applications/'.$requestId;
                $fallbackUrl = '/notifications';
            }
        }

        return [
            'contract_version' => self::CONTRACT_VERSION,
            'notification_id' => $notification->id,
            'type' => $notification->type,
            'channel' => $channel,
            'title' => (string) ($data['title'] ?? $this->titleForType($notification->type)),
            'body' => (string) ($data['body'] ?? $data['message'] ?? $data['description'] ?? ''),
            'deep_link' => $deepLink,
            'fallback_url' => $fallbackUrl,
            'category' => $notification->category ?: NotificationRouting::categoryFor($notification->type),
            'priority' => $notification->priority ?: NotificationRouting::priorityFor($notification->type),
            'importance' => $notification->priority === 'critical'
                ? 'high'
                : Arr::get($channelContract, 'importance', 'default'),
            // Only numeric navigation identifiers belong in the extra provider data.
            // Clients load the full notification using their authenticated session.
            'data' => array_filter(Arr::only($data, [
                'application_id', 'assignment_id', 'challenge_id', 'club_id', 'conversation_id',
                'course_id', 'event_id', 'invoice_id', 'lesson_id', 'membership_request_id',
                'order_id', 'post_id', 'profile_id', 'request_id', 'ride_id', 'submission_id',
                'support_ticket_id', 'task_id', 'team_id', 'training_log_id', 'training_plan_id',
                'website_request_id',
            ]), static fn ($value) => is_int($value) || (is_string($value) && ctype_digit($value))),
        ];
    }

    protected function isMembershipRequestInboxNotification(Notification $notification): bool
    {
        return in_array($notification->type, [
            'club.membership_request_created',
            'club.membership_request_withdrawn',
        ], true);
    }

    protected function isMembershipRequestStatusNotification(Notification $notification): bool
    {
        return in_array($notification->type, [
            'club.membership_request_approved',
            'club.membership_request_declined',
        ], true);
    }

    protected function replacePlaceholders(string $template, array $data): string
    {
        return preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function (array $matches) use ($data) {
            $key = $matches[1];
            $snake = Str::snake($key);

            return (string) ($data[$key] ?? $data[$snake] ?? $data[$snake.'_id'] ?? $matches[0]);
        }, $template) ?? $template;
    }

    protected function titleForType(string $type): string
    {
        return match (true) {
            Str::startsWith($type, 'event.') => 'Airmius Event',
            Str::startsWith($type, 'chat.') => 'Airmius Chat',
            Str::startsWith($type, 'friend.'), Str::startsWith($type, 'social.') => 'Airmius Netzwerk',
            Str::startsWith($type, 'training.') => 'Airmius Training',
            Str::startsWith($type, 'commerce.'), Str::startsWith($type, 'marketplace.') => 'Airmius Marketplace',
            Str::startsWith($type, 'club.'), Str::startsWith($type, 'invoice.') => 'Airmius Verein',
            default => 'Airmius',
        };
    }

    protected function sendToProvider(MobilePushDelivery $delivery): ?string
    {
        return match ($delivery->provider) {
            'fcm', 'apns' => $this->sendWithFcm($delivery),
            'expo' => $this->sendWithExpo($delivery),
            default => throw new RuntimeException("Unsupported push provider: {$delivery->provider}"),
        };
    }

    /**
     * Send one neutral staging receipt without creating a user, device,
     * notification, or delivery record. The caller must keep the token out of
     * command output and release evidence.
     */
    public function sendSmokeProbe(string $deviceToken, string $receiptCode): void
    {
        if (preg_match('/\A[A-Za-z0-9:_-]{16,4096}\z/', $deviceToken) !== 1
            || preg_match('/\A[A-F0-9]{16}\z/', $receiptCode) !== 1) {
            throw new RuntimeException('Firebase smoke input is invalid.');
        }

        $credentials = $this->firebaseCredentials();
        $projectId = (string) (config('services.mobile_push.fcm.project_id') ?: ($credentials['project_id'] ?? ''));
        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID is not configured.');
        }

        $response = Http::withToken($this->firebaseAccessToken($credentials))
            ->acceptJson()
            ->timeout(15)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => [
                        'title' => 'Airmius Staging Smoke-Test',
                        'body' => 'Receipt '.$receiptCode,
                    ],
                    'data' => [
                        'type' => 'airmius.provider_smoke',
                        'receipt' => $receiptCode,
                    ],
                    'android' => ['priority' => 'high'],
                    'apns' => [
                        'headers' => [
                            'apns-push-type' => 'alert',
                            'apns-priority' => '10',
                        ],
                    ],
                ],
            ])
            ->throw()
            ->json();

        if (blank(Arr::get($response, 'name'))) {
            throw new RuntimeException('Firebase smoke response did not contain a message ID.');
        }
    }

    // OAuth is a separate network round trip. A logout, token change or read on
    // another device during that wait must also prevent the subsequent send.
    private function currentRecipient(MobilePushDelivery $delivery): ?Notification
    {
        $devices = $delivery->device()->activeForPush()
            ->where('user_id', $delivery->user_id)
            ->where('provider', $delivery->provider)
            ->where('token_hash', $delivery->device->token_hash)
            ->where('personal_access_token_id', $delivery->device->personal_access_token_id)
            ->select(['user_id', 'permissions', 'channels']);
        $users = User::query()->whereKey($delivery->user_id)->select(['id', 'notification_channels']);

        // Check the three current records in one statement. Keep the device scope
        // inside its subquery so the session checks still refer to the device.
        $row = $delivery->notification()
            ->where('notifications.user_id', $delivery->user_id)
            ->where('notifications.read', false)
            ->joinSub($devices, 'device', 'device.user_id', '=', 'notifications.user_id')
            ->joinSub($users, 'recipient', 'recipient.id', '=', 'notifications.user_id')
            ->select(['notifications.*', 'device.permissions', 'device.channels', 'recipient.notification_channels'])
            ->toBase()->first();
        if (! $row) {
            return null;
        }

        // Restore the normal model casts without including settings in the payload.
        $device = (new MobileDeviceToken)->newFromBuilder([
            'permissions' => $row->permissions, 'channels' => $row->channels,
        ]);
        if (! $this->deviceAcceptsChannel($device, $delivery->channel)) {
            return null;
        }
        $user = (new User)->newFromBuilder(['id' => $row->user_id, 'notification_channels' => $row->notification_channels]);
        $notice = (new Notification)->newFromBuilder(Arr::except((array) $row, ['permissions', 'channels', 'notification_channels']));

        return $this->userAcceptsNotification($user, $notice, $delivery->channel) ? $notice : null;
    }

    protected function sendWithFcm(MobilePushDelivery $delivery): ?string
    {
        $credentials = $this->firebaseCredentials();
        $projectId = (string) (config('services.mobile_push.fcm.project_id') ?: ($credentials['project_id'] ?? ''));

        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID is not configured.');
        }

        $accessToken = $this->firebaseAccessToken($credentials);
        $notice = $this->currentRecipient($delivery);
        if (! $notice) {
            return null;
        }
        $notificationTag = 'airmius-'.$delivery->notification_id;

        $payload = $this->payloadFor($notice, $delivery->channel);
        $data = collect($payload)->mapWithKeys(function ($value, $key) {
            return [(string) $key => is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
        })->all();

        $response = Http::withToken($accessToken)->acceptJson()->timeout(15)->post(
            "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
            [
                'message' => [
                    'token' => $delivery->device->token,
                    'notification' => [
                        'title' => (string) ($payload['title'] ?? 'Airmius'),
                        'body' => (string) ($payload['body'] ?? ''),
                    ],
                    'data' => $data,
                    'android' => [
                        'priority' => ($payload['importance'] ?? 'default') === 'high' ? 'high' : 'normal',
                        'notification' => [
                            'channel_id' => 'airmius_notifications',
                            'sound' => 'default',
                            'default_vibrate_timings' => true,
                            'visibility' => 'PRIVATE',
                            'tag' => $notificationTag,
                        ],
                    ],
                    'apns' => [
                        'headers' => [
                            'apns-push-type' => 'alert',
                            'apns-priority' => '10',
                            'apns-collapse-id' => $notificationTag,
                        ],
                        'payload' => [
                            'aps' => [
                                'alert' => [
                                    'title' => (string) ($payload['title'] ?? 'Airmius'),
                                    'body' => (string) ($payload['body'] ?? ''),
                                ],
                                'sound' => 'default',
                                'badge' => 1,
                            ],
                        ],
                    ],
                ],
            ],
        )->throw()->json();

        $messageId = (string) Arr::get($response, 'name', '');
        if ($messageId === '') {
            throw new RuntimeException('Firebase response did not contain a message ID.');
        }

        return $messageId;
    }

    protected function firebaseAccessToken(array $credentials): string
    {
        $issued = now()->getTimestamp();
        $account = hash('sha256', json_encode($credentials, JSON_THROW_ON_ERROR));
        if (($this->batchGrant['account'] ?? null) === $account && $issued < $this->batchGrant['refresh_at']) {
            return $this->batchGrant['token'];
        }

        $tokenResponse = Http::asForm()->timeout(10)->post(
            (string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token'),
            [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->firebaseAssertion($credentials),
            ],
        )->throw()->json();

        $accessToken = (string) Arr::get($tokenResponse, 'access_token', '');
        if ($accessToken === '') {
            throw new RuntimeException('Firebase OAuth response did not contain an access token.');
        }

        // Responses without an explicit lifetime and one-off probes stay single-use.
        $ttl = min(3600, (int) ($tokenResponse['expires_in'] ?? 0));
        if ($this->batchGrant !== null && $ttl > 60) {
            $this->batchGrant = ['account' => $account, 'token' => $accessToken, 'refresh_at' => $issued + $ttl - 60];
        }

        return $accessToken;
    }

    protected function sendWithExpo(MobilePushDelivery $delivery): string
    {
        $payload = $this->payloadFor($delivery->notification, $delivery->channel);
        $request = Http::acceptJson()->timeout(15);
        if (filled(config('services.mobile_push.expo.access_token'))) {
            $request = $request->withToken((string) config('services.mobile_push.expo.access_token'));
        }

        $response = $request->post('https://exp.host/--/api/v2/push/send', [
            'to' => $delivery->device->token,
            'title' => (string) ($payload['title'] ?? 'Airmius'),
            'body' => (string) ($payload['body'] ?? ''),
            'data' => $payload,
            'sound' => 'default',
        ])->throw()->json();

        $status = (string) Arr::get($response, 'data.status', '');
        if ($status !== 'ok') {
            throw new RuntimeException((string) Arr::get($response, 'data.message', 'Expo rejected the push notification.'));
        }

        return (string) Arr::get($response, 'data.id', 'expo-accepted');
    }

    protected function firebaseCredentials(): array
    {
        $path = (string) config('services.mobile_push.fcm.credentials');
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('FIREBASE_CREDENTIALS must point to a readable service-account JSON file.');
        }

        $credentials = json_decode((string) file_get_contents($path), true);
        if (! is_array($credentials) || blank($credentials['client_email'] ?? null) || blank($credentials['private_key'] ?? null)) {
            throw new RuntimeException('Firebase service-account JSON is invalid.');
        }

        return $credentials;
    }

    protected function firebaseAssertion(array $credentials): string
    {
        $now = time();

        return JWT::encode([
            'iss' => $credentials['client_email'],
            'sub' => $credentials['client_email'],
            'aud' => $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        ], $credentials['private_key'], 'RS256');
    }

    protected function retryDelay(int $attempt): int
    {
        $base = max(10, (int) config('services.mobile_push.retry_base_seconds', 60));

        return min(3600, $base * (2 ** max(0, $attempt - 1)));
    }

    protected function isPermanentDeviceError(\Throwable $error): bool
    {
        $text = Str::upper($error->getMessage());
        if ($error instanceof RequestException) {
            $text .= ' '.Str::upper($error->response->body());
        }

        return Str::contains($text, [
            'UNREGISTERED',
            'SENDER_ID_MISMATCH',
            'DEVICE_NOT_REGISTERED',
            'REGISTRATION-TOKEN-NOT-REGISTERED',
            'BADDEVICETOKEN',
            'UNREGISTERED DEVICE',
        ]);
    }
}
