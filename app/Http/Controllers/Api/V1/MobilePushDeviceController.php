<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class MobilePushDeviceController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:128'],
            'platform' => ['required', Rule::in(['ios', 'android', 'web', 'unknown'])],
            'provider' => ['required', Rule::in(['apns', 'fcm', 'expo', 'web'])],
            'token' => ['required', 'string', 'max:500'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'build_number' => ['nullable', 'string', 'max:40'],
            'locale' => ['nullable', Rule::in(['de', 'en', 'fr', 'ar'])],
            'timezone' => ['nullable', 'string', 'max:80'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', 'max:80'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['boolean'],
        ]);

        $device = DB::transaction(fn () => $this->register($request, $data), 3);

        return response()->json([
            'data' => [
                'status' => $device->wasRecentlyCreated ? 'registered' : 'updated',
                'device' => $this->devicePayload($device->fresh()),
                'active_devices_count' => $this->activeDeviceCount($request),
            ],
        ], $device->wasRecentlyCreated ? 201 : 200);
    }

    private function sessionId(Request $request): int
    {
        $login = $request->user()->currentAccessToken();

        // Device registrations outlive a web request. Only a revocable app login can own one.
        abort_unless($login instanceof PersonalAccessToken && $login->exists, 401);
        abort_unless($login->can('*'), 403);

        return $login->getKey();
    }

    private function register(Request $request, array $data): MobileDeviceToken
    {
        $tokenHash = hash('sha256', $data['token']);

        $sessionId = $this->sessionId($request);
        // Authentication happens before the transaction. Recheck under the same
        // lock used by logout before touching this or any other account's device.
        $session = $request->user()->tokens()->lockForUpdate()->find($sessionId);
        $minutes = config('sanctum.expiration');
        abort_if(! $session || $session->expires_at?->lte(now())
            || ($minutes && $session->created_at->lte(now()->subMinutes((int) $minutes))), 401);

        abort_unless($session->can('*'), 403);

        // Sanctum issues increasing numeric ids. A delayed request from a
        // previous login must not displace a newer active registration.
        $newer = MobileDeviceToken::query()->activeForPush()
            ->where('personal_access_token_id', '>', $sessionId)
            ->where(function ($devices) use ($request, $data, $tokenHash) {
                $devices->where(fn ($same) => $same->where('user_id', $request->user()->id)
                    ->where('device_id', $data['device_id']))
                    ->orWhere(fn ($same) => $same->where('provider', $data['provider'])
                        ->where('token_hash', $tokenHash));
            })->lockForUpdate()->first(['id']);
        abort_if($newer !== null, 409);

        $device = MobileDeviceToken::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'device_id' => $data['device_id'],
            ],
            [
                'personal_access_token_id' => $sessionId,
                'platform' => $data['platform'],
                'provider' => $data['provider'],
                'token' => $data['token'],
                'token_hash' => $tokenHash,
                'device_name' => $data['device_name'] ?? null,
                'app_version' => $data['app_version'] ?? $request->headers->get('X-Airmius-App-Version'),
                'build_number' => $data['build_number'] ?? $request->headers->get('X-Airmius-Build'),
                'locale' => $data['locale'] ?? $request->headers->get('X-App-Locale', 'de'),
                'timezone' => $data['timezone'] ?? $request->headers->get('X-Airmius-Timezone'),
                'channels' => array_values(array_unique($data['channels'] ?? [])),
                'permissions' => $data['permissions'] ?? [],
                'last_seen_at' => now(),
                'disabled_at' => null,
            ]
        );

        // A provider token addresses one installation, even when its signed-in account changes.
        MobileDeviceToken::query()
            ->where('provider', $data['provider'])
            ->where('token_hash', $tokenHash)
            ->whereKeyNot($device->id)
            ->whereNull('disabled_at')
            ->update([
                'disabled_at' => now(),
                'last_seen_at' => now(),
            ]);

        return $device;
    }

    public function destroy(Request $request, string $deviceId)
    {
        // Scope the write itself. A delayed sign-out must not disable a newer login.
        $sessionId = $this->sessionId($request);
        $device = MobileDeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('device_id', $deviceId)
            ->where(fn ($query) => $query->whereNull('personal_access_token_id')
                ->orWhere('personal_access_token_id', $sessionId));
        $changed = $device->update(['disabled_at' => now(), 'last_seen_at' => now()]);
        abort_unless($changed || $device->exists(), 404);

        return response()->json([
            'data' => [
                'disabled' => true,
                'device_id' => $deviceId,
                'active_devices_count' => $this->activeDeviceCount($request),
            ],
        ]);
    }

    protected function devicePayload(MobileDeviceToken $device): array
    {
        return [
            'device_id' => $device->device_id,
            'platform' => $device->platform,
            'provider' => $device->provider,
            'token_fingerprint' => substr($device->token_hash, 0, 12),
            'device_name' => $device->device_name,
            'app_version' => $device->app_version,
            'build_number' => $device->build_number,
            'locale' => $device->locale,
            'timezone' => $device->timezone,
            'channels' => $device->channels ?? [],
            'permissions' => $device->permissions ?? [],
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'disabled_at' => $device->disabled_at?->toIso8601String(),
        ];
    }

    protected function activeDeviceCount(Request $request): int
    {
        return MobileDeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->activeForPush()
            ->count();
    }
}
