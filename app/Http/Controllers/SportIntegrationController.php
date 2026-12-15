<?php

namespace App\Http\Controllers;

use App\Models\ConnectedSportAccount;
use App\Models\ConnectedSportActivity;
use App\Services\SportIntegrationSyncService;
use App\Support\SportIntegrationProviderRegistry;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SportIntegrationController extends Controller
{
    public static function localizedProviders(): array
    {
        return SportIntegrationProviderRegistry::localizedWebDefinitions();
    }

    public function redirect(Request $request, string $provider)
    {
        $provider = $this->canonicalProvider($provider);
        $definition = $this->definition($provider);

        if ($definition['status'] !== 'live_oauth') {
            $nativeBridge = $definition['status'] === 'native_bridge';
            ConnectedSportAccount::updateOrCreate(
                ['user_id' => $request->user()->id, 'provider' => $provider],
                [
                    'display_name' => $definition['label'],
                    'status' => $nativeBridge ? 'native_ready' : 'requested',
                    'scopes' => $definition['scopes'],
                    'sync_summary' => ['message' => $nativeBridge
                        ? __('sport_integrations.summary.native_ready')
                        : __('sport_integrations.summary.requested')],
                ],
            );

            return back()->with('success', $nativeBridge
                ? __('sport_integrations.flash.native_ready', ['provider' => $definition['label']])
                : __('sport_integrations.flash.requested', ['provider' => $definition['label']]));
        }

        if (! $this->clientId($provider) || ! $this->clientSecret($provider)) {
            return back()->with('error', __('sport_integrations.flash.not_configured', ['provider' => $definition['label']]));
        }

        $state = Str::random(40);
        $states = array_filter(
            $request->session()->get('sport_oauth_states', []),
            fn ($entry) => is_array($entry) && ($entry['issued_at'] ?? 0) > now()->subMinutes(15)->timestamp,
        );
        $states[$state] = [
            'user_id' => $request->user()->id,
            'provider' => $provider,
            'issued_at' => now()->timestamp,
        ];
        $request->session()->put('sport_oauth_states', array_slice($states, -5, null, true));
        Cache::put('sport_oauth_state:'.$state, $states[$state], now()->addMinutes(15));

        return redirect()->away($this->authorizeUrl($provider, $definition, $state));
    }

    public function callback(Request $request, string $provider)
    {
        $provider = $this->canonicalProvider($provider);
        $definition = $this->definition($provider);
        abort_unless($definition['status'] === 'live_oauth', 404);

        $state = $request->query('state');
        $state = is_string($state) && preg_match('/^[a-zA-Z0-9]{40}$/D', $state) ? $state : '';
        $states = $request->session()->get('sport_oauth_states', []);
        $cached = $state !== '' ? Cache::pull('sport_oauth_state:'.$state) : null;
        $entry = $states[$state] ?? $cached;
        unset($states[$state]);
        $request->session()->put('sport_oauth_states', $states);
        $settings = redirect()->route('auth.settings', ['tab' => 'integrations']);
        if (! is_array($entry) || ($entry['user_id'] ?? null) !== $request->user()->id
            || ($entry['provider'] ?? null) !== $provider
            || ($entry['issued_at'] ?? 0) <= now()->subMinutes(15)->timestamp) {
            Log::warning('Sport OAuth state invalid.', ['provider' => $provider]);

            return $settings->with('error', __('sport_integrations.flash.expired', ['provider' => $definition['label']]));
        }

        $code = $request->query('code');
        $failure = __('sport_integrations.flash.token_exchange_failed', ['provider' => $definition['label']]);
        if ($request->has('error') || ! is_string($code) || trim($code) === '') {
            return $settings->with('error', $failure);
        }

        try {
            $tokenResponse = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->asForm()
                ->post($this->tokenUrl($provider), $this->tokenPayload($provider, $code));
            $token = $tokenResponse->json();
            if (! $tokenResponse->successful() || ! is_array($token)
                || ! is_string($token['access_token'] ?? null) || trim($token['access_token']) === '') {
                Log::warning('Sport OAuth token exchange failed.', [
                    'provider' => $provider, 'status' => $tokenResponse->status(),
                ]);

                return $settings->with('error', $failure);
            }
            $profile = $this->profileFromToken($provider, $token);
        } catch (ConnectionException) {
            return $settings->with('error', $failure);
        }

        $profileId = $profile['id'] ?? $profile['sub'] ?? $profile['email'] ?? null;
        if (! is_scalar($profileId) || trim((string) $profileId) === '') {
            return $settings->with('error', $failure);
        }

        ConnectedSportAccount::updateOrCreate(
            ['user_id' => $request->user()->id, 'provider' => $provider],
            [
                'provider_user_id' => (string) $profileId,
                'display_name' => $definition['label'],
                'status' => 'connected',
                'scopes' => is_string($token['scope'] ?? null) ? explode(' ', $token['scope']) : $definition['scopes'],
                'access_token' => $token['access_token'] ?? null,
                'refresh_token' => $token['refresh_token'] ?? null,
                'token_expires_at' => $this->tokenExpiresAt($provider, $token),
                'sync_summary' => ['message' => __('sport_integrations.summary.connected')],
            ],
        );

        return $settings->with('success', __('sport_integrations.flash.connected', ['provider' => $definition['label']]));
    }

    public function sync(Request $request, ConnectedSportAccount $account, SportIntegrationSyncService $syncService)
    {
        abort_unless($account->user_id === $request->user()->id, 403);

        $result = $syncService->sync($account);

        return back()->with(($result['ok'] ?? false) ? 'success' : 'error', $result['message']);
    }

    public function storeActivity(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'activity_type' => ['nullable', 'string', 'max:80'],
            'started_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:14400'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'calories' => ['nullable', 'integer', 'min:0', 'max:200000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ]);

        $imagePath = $request->file('image')?->store('sport-activities', 'public');
        $durationMinutes = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null;
        $distanceKm = isset($data['distance_km']) ? (float) $data['distance_km'] : null;

        $activity = ConnectedSportActivity::create([
            'user_id' => $request->user()->id,
            'provider' => 'manual',
            'provider_activity_id' => 'manual-'.Str::uuid(),
            'activity_type' => $data['activity_type'] ?: 'Training',
            'title' => $data['title'],
            'started_at' => $data['started_at'],
            'duration_seconds' => $durationMinutes !== null ? $durationMinutes * 60 : null,
            'distance_meters' => $distanceKm !== null ? (int) round($distanceKm * 1000) : null,
            'calories' => $data['calories'] ?? null,
            'image_path' => $imagePath,
            'metrics' => [
                'source_kind' => 'manual_entry',
                'created_manually_at' => now()->toIso8601String(),
            ],
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('sport_integrations.flash.activity_created'),
                'data' => ['activity' => $this->activityPayload($activity)],
            ], 201);
        }

        return back()->with('success', __('sport_integrations.flash.activity_created'));
    }

    public function destroy(Request $request, ConnectedSportAccount $account)
    {
        abort_unless($account->user_id === $request->user()->id, 403);

        $account->delete();

        return back()->with('success', __('sport_integrations.flash.disconnected'));
    }

    public function destroyActivity(Request $request, ConnectedSportActivity $activity)
    {
        abort_unless($activity->user_id === $request->user()->id, 403);

        if ($activity->image_path) {
            Storage::disk('public')->delete($activity->image_path);
        }

        $activityId = $activity->id;
        $activity->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('sport_integrations.flash.activity_deleted'),
                'data' => ['activity_id' => $activityId],
            ]);
        }

        return back()->with('success', __('sport_integrations.flash.activity_deleted'));
    }

    public function updateActivity(Request $request, ConnectedSportActivity $activity)
    {
        abort_unless($activity->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        $activity->update([
            'title' => $data['title'],
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('sport_integrations.flash.activity_renamed'),
                'data' => ['activity' => $this->activityPayload($activity->fresh())],
            ]);
        }

        return back()->with('success', __('sport_integrations.flash.activity_renamed'));
    }

    public function destroyActivities(Request $request)
    {
        $activities = ConnectedSportActivity::query()
            ->where('user_id', $request->user()->id)
            ->get(['id', 'image_path']);
        $deleted = $activities->count();

        $activities
            ->pluck('image_path')
            ->filter()
            ->each(fn ($path) => Storage::disk('public')->delete($path));

        ConnectedSportActivity::query()
            ->whereKey($activities->pluck('id'))
            ->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('sport_integrations.flash.activities_deleted', ['count' => $deleted]),
                'data' => ['deleted_count' => $deleted],
            ]);
        }

        return back()->with('success', __('sport_integrations.flash.activities_deleted', ['count' => $deleted]));
    }

    private function definition(string $provider): array
    {
        $provider = $this->canonicalProvider($provider);

        abort_unless(array_key_exists($provider, SportIntegrationProviderRegistry::webDefinitions()), 404);

        return self::localizedProviders()[$provider];
    }

    private function activityPayload(ConnectedSportActivity $activity): array
    {
        return [
            'id' => $activity->id,
            'provider' => $activity->provider,
            'title' => $activity->title,
            'activity_type' => $activity->activity_type,
            'started_at' => $activity->started_at?->toIso8601String(),
            'duration_seconds' => $activity->duration_seconds,
            'distance_meters' => $activity->distance_meters,
            'calories' => $activity->calories,
            'image_url' => $activity->image_path ? Storage::disk('public')->url($activity->image_path) : null,
            'metrics' => $activity->metrics ?? [],
        ];
    }

    private function canonicalProvider(string $provider): string
    {
        return str_replace('-', '_', $provider);
    }

    private function redirectUrl(string $provider): string
    {
        if ($provider === 'google_fit') {
            $routeKey = SportIntegrationProviderRegistry::webDefinitions()[$provider]['route_key'];

            return config('services.google_fit.redirect') ?: route('auth.sport-integrations.callback', $routeKey);
        }

        if ($provider === 'strava') {
            return config('services.strava.redirect') ?: route('auth.sport-integrations.callback', $provider);
        }

        return route('auth.sport-integrations.callback', $provider);
    }

    private function clientId(string $provider): ?string
    {
        return match ($provider) {
            'google_fit' => config('services.google_fit.client_id'),
            'strava' => config('services.strava.client_id'),
            default => null,
        };
    }

    private function clientSecret(string $provider): ?string
    {
        return match ($provider) {
            'google_fit' => config('services.google_fit.client_secret'),
            'strava' => config('services.strava.client_secret'),
            default => null,
        };
    }

    private function authorizeUrl(string $provider, array $definition, string $state): string
    {
        if ($provider === 'strava') {
            return 'https://www.strava.com/oauth/authorize?'.http_build_query([
                'client_id' => $this->clientId($provider),
                'redirect_uri' => $this->redirectUrl($provider),
                'response_type' => 'code',
                'scope' => implode(',', $definition['scopes']),
                'state' => $state,
                'approval_prompt' => 'auto',
            ], '', '&', PHP_QUERY_RFC3986);
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId($provider),
            'redirect_uri' => $this->redirectUrl($provider),
            'response_type' => 'code',
            'scope' => implode(' ', $definition['scopes']),
            'state' => $state,
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'select_account consent',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function tokenUrl(string $provider): string
    {
        return match ($provider) {
            'strava' => 'https://www.strava.com/oauth/token',
            default => 'https://oauth2.googleapis.com/token',
        };
    }

    private function tokenPayload(string $provider, string $code): array
    {
        return [
            'client_id' => $this->clientId($provider),
            'client_secret' => $this->clientSecret($provider),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUrl($provider),
        ];
    }

    private function profileFromToken(string $provider, array $token): array
    {
        if ($provider === 'strava') {
            return is_array($token['athlete'] ?? null) ? $token['athlete'] : [];
        }

        $profileResponse = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()
            ->withToken($token['access_token'])->get('https://www.googleapis.com/oauth2/v3/userinfo');

        return $profileResponse->successful() && is_array($profileResponse->json()) ? $profileResponse->json() : [];
    }

    private function tokenExpiresAt(string $provider, array $token)
    {
        if ($provider === 'strava' && isset($token['expires_at'])) {
            return now()->setTimestamp((int) $token['expires_at']);
        }

        return isset($token['expires_in']) ? now()->addSeconds((int) $token['expires_in']) : null;
    }
}
