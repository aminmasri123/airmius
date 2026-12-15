<?php

namespace App\Services;

use App\Models\ConnectedSportAccount;
use App\Models\ConnectedSportActivity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use UnexpectedValueException;

class SportIntegrationSyncService
{
    public function sync(ConnectedSportAccount $account): array
    {
        if (! in_array($account->provider, ['strava', 'google_fit'], true)) {
            return ['ok' => false, 'message' => __('sport_integrations.summary.unsupported')];
        }

        try {
            $token = $this->validAccessToken($account);
            if ($token === null) {
                return $this->failed($account, true);
            }

            return $account->provider === 'strava'
                ? $this->syncStrava($account, $token)
                : $this->syncGoogleFit($account, $token);
        } catch (ConnectionException|UnexpectedValueException) {
            return $this->failed($account);
        }
    }

    private function failed(ConnectedSportAccount $account, bool $reconnect = false): array
    {
        // Only a completed import advances last_synced_at. A temporary outage
        // must leave connected accounts eligible for the next scheduled run.
        $reason = $reconnect ? 'reconnect' : 'temporary';
        $message = __('sport_integrations.summary.'.$reason);
        $account->update([
            'status' => $reconnect ? 'error' : $account->status,
            'sync_summary' => ['sync_error' => $reason, 'message' => $message],
        ]);

        return ['ok' => false, 'message' => $message];
    }

    private function syncStrava(ConnectedSportAccount $account, string $token): array
    {
        $after = $account->last_synced_at
            ? $account->last_synced_at->copy()->subDays(7)->timestamp
            : now()->subDays(90)->timestamp;

        $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->withToken($token)->get('https://www.strava.com/api/v3/athlete/activities', [
            'after' => $after,
            'per_page' => 100,
            'page' => 1,
        ]);

        if (! $response->successful()) {
            return $this->failed($account, in_array($response->status(), [401, 403], true));
        }

        $activities = $response->json();
        if (! is_array($activities) || ! array_is_list($activities)
            || ! str_starts_with(ltrim($response->body()), '[')
            || Validator::make(['rows' => $activities], [
                'rows.*.id' => ['required', 'integer'],
                'rows.*.start_date' => ['nullable', 'date'],
                'rows.*.type' => ['nullable', 'string'],
                'rows.*.sport_type' => ['nullable', 'string'],
                'rows.*.name' => ['nullable', 'string'],
            ])->fails()) {
            return $this->failed($account);
        }
        $imported = DB::transaction(fn () => $this->storeStravaActivities($account, $activities));

        $message = $imported > 0
            ? __('sport_integrations.summary.imported', ['provider' => 'Strava', 'count' => $imported])
            : __('sport_integrations.summary.empty', ['provider' => 'Strava']);

        $account->update([
            'status' => 'connected',
            'last_synced_at' => now(),
            'sync_summary' => [
                'message' => $message,
                'imported' => $imported,
                'from' => Carbon::createFromTimestamp($after)->toDateString(),
                'to' => now()->toDateString(),
            ],
        ]);

        return ['ok' => true, 'message' => $message, 'imported' => $imported];
    }

    private function syncGoogleFit(ConnectedSportAccount $account, string $token): array
    {
        $start = $account->last_synced_at
            ? $account->last_synced_at->copy()->subDays(2)->startOfDay()
            : now()->subDays(30)->startOfDay();
        $end = now()->endOfDay();

        $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->withToken($token)->post('https://www.googleapis.com/fitness/v1/users/me/dataset:aggregate', [
            'aggregateBy' => [
                ['dataTypeName' => 'com.google.activity.segment'],
                ['dataTypeName' => 'com.google.active_minutes'],
                ['dataTypeName' => 'com.google.distance.delta'],
                ['dataTypeName' => 'com.google.calories.expended'],
            ],
            'bucketByTime' => ['durationMillis' => 86400000],
            'startTimeMillis' => $start->getTimestampMs(),
            'endTimeMillis' => $end->getTimestampMs(),
        ]);

        if (! $response->successful()) {
            return $this->failed($account, in_array($response->status(), [401, 403], true));
        }

        $buckets = $response->json('bucket');
        if (! is_array($buckets) || ! array_is_list($buckets)
            || Validator::make(['rows' => $buckets], [
                'rows.*.startTimeMillis' => ['required', 'integer', 'min:1'],
                'rows.*.dataset' => ['sometimes', 'array'],
                'rows.*.dataset.*.point' => ['sometimes', 'array'],
                'rows.*.dataset.*.point.*.value' => ['sometimes', 'array'],
            ])->fails()) {
            return $this->failed($account);
        }
        $imported = DB::transaction(fn () => $this->storeGoogleFitBuckets($account, $buckets));
        $bucketCount = count($buckets);

        $message = $imported > 0
            ? __('sport_integrations.summary.imported', ['provider' => 'Google Fit', 'count' => $imported])
            : ($bucketCount > 0
                ? __('sport_integrations.summary.empty_days', ['count' => $bucketCount])
                : __('sport_integrations.summary.empty', ['provider' => 'Google Fit']));

        $account->update([
            'status' => 'connected',
            'last_synced_at' => now(),
            'sync_summary' => [
                'message' => $message,
                'imported' => $imported,
                'bucket_count' => $bucketCount,
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
        ]);

        return ['ok' => true, 'message' => $message, 'imported' => $imported];
    }

    private function validAccessToken(ConnectedSportAccount $account): ?string
    {
        if ($account->access_token && (! $account->token_expires_at || $account->token_expires_at->isFuture())) {
            return $account->access_token;
        }
        if (! $account->refresh_token) {
            return null;
        }

        $provider = $account->provider;
        $url = $provider === 'strava' ? 'https://www.strava.com/oauth/token' : 'https://oauth2.googleapis.com/token';
        $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->asForm()->post($url, [
            'client_id' => config("services.$provider.client_id"),
            'client_secret' => config("services.$provider.client_secret"),
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($response->status() === 401 || ($response->status() === 400 && (
            $response->json('error') === 'invalid_grant' || $response->json('errors.0.field') === 'refresh_token'
        ))) {
            return null;
        }

        $token = $response->json();
        if (! $response->successful() || ! is_array($token)
            || ! is_string($token['access_token'] ?? null) || trim($token['access_token']) === '') {
            throw new UnexpectedValueException('Sport provider token unavailable.');
        }

        $account->forceFill([
            'access_token' => $token['access_token'],
            'refresh_token' => is_string($token['refresh_token'] ?? null) && trim($token['refresh_token']) !== ''
                ? $token['refresh_token'] : $account->refresh_token,
            'token_expires_at' => isset($token['expires_at'])
                ? now()->setTimestamp((int) $token['expires_at'])
                : (isset($token['expires_in']) ? now()->addSeconds((int) $token['expires_in']) : null),
        ])->save();

        return $token['access_token'];
    }

    private function storeStravaActivities(ConnectedSportAccount $account, array $activities): int
    {
        $count = 0;

        foreach ($activities as $activity) {
            if (! isset($activity['id'])) {
                continue;
            }

            $startedAt = isset($activity['start_date'])
                ? Carbon::parse($activity['start_date'])
                : null;

            ConnectedSportActivity::query()->updateOrCreate(
                ['user_id' => $account->user_id, 'provider' => 'strava', 'provider_activity_id' => (string) $activity['id']],
                [
                    'connected_sport_account_id' => $account->id,
                    'activity_type' => $this->stravaActivityLabel($activity['sport_type'] ?? $activity['type'] ?? null),
                    'title' => $activity['name'] ?? $this->stravaActivityLabel($activity['sport_type'] ?? $activity['type'] ?? null),
                    'started_at' => $startedAt,
                    'duration_seconds' => (int) ($activity['moving_time'] ?? $activity['elapsed_time'] ?? 0),
                    'distance_meters' => (int) round((float) ($activity['distance'] ?? 0)),
                    'calories' => isset($activity['calories']) ? (int) round((float) $activity['calories']) : null,
                    'metrics' => [
                        'source_kind' => 'activity',
                        'strava_type' => $activity['type'] ?? null,
                        'strava_sport_type' => $activity['sport_type'] ?? null,
                        'elapsed_time' => $activity['elapsed_time'] ?? null,
                        'moving_time' => $activity['moving_time'] ?? null,
                        'elevation_gain_meters' => $activity['total_elevation_gain'] ?? null,
                        'average_speed' => $activity['average_speed'] ?? null,
                        'max_speed' => $activity['max_speed'] ?? null,
                    ],
                ],
            );

            $count++;
        }

        return $count;
    }

    private function storeGoogleFitBuckets(ConnectedSportAccount $account, array $buckets): int
    {
        $count = 0;

        foreach ($buckets as $bucket) {
            $startMillis = isset($bucket['startTimeMillis']) ? (int) $bucket['startTimeMillis'] : null;
            if (! $startMillis) {
                continue;
            }

            $metrics = $this->googleFitBucketMetrics($bucket);
            if (($metrics['duration_seconds'] ?? 0) <= 0 && ($metrics['distance_meters'] ?? 0) <= 0 && ($metrics['calories'] ?? 0) <= 0) {
                continue;
            }

            $startedAt = Carbon::createFromTimestampMs($startMillis);
            $providerActivityId = 'google-fit:daily:'.$startedAt->toDateString();

            ConnectedSportActivity::query()->updateOrCreate(
                ['user_id' => $account->user_id, 'provider' => 'google_fit', 'provider_activity_id' => $providerActivityId],
                [
                    'connected_sport_account_id' => $account->id,
                    'activity_type' => $metrics['activity_type'],
                    'title' => $metrics['title'],
                    'started_at' => $startedAt,
                    'duration_seconds' => $metrics['duration_seconds'],
                    'distance_meters' => $metrics['distance_meters'],
                    'calories' => $metrics['calories'],
                    'metrics' => $metrics,
                ],
            );

            $count++;
        }

        return $count;
    }

    private function googleFitBucketMetrics(array $bucket): array
    {
        $durationSeconds = 0;
        $activeMinutes = 0;
        $distanceMeters = 0;
        $calories = 0;
        $activityCodes = [];
        $earliestStartNanos = null;

        foreach ($bucket['dataset'] ?? [] as $dataset) {
            foreach ($dataset['point'] ?? [] as $point) {
                $values = $point['value'] ?? [];
                $dataType = $point['dataTypeName'] ?? '';

                if ($dataType === 'com.google.activity.segment') {
                    $activityCode = $values[0]['intVal'] ?? null;
                    if ($activityCode !== null) {
                        $activityCodes[(int) $activityCode] = ($activityCodes[(int) $activityCode] ?? 0) + 1;
                    }

                    $startNanos = isset($point['startTimeNanos']) ? (int) $point['startTimeNanos'] : null;
                    $endNanos = isset($point['endTimeNanos']) ? (int) $point['endTimeNanos'] : null;
                    if ($startNanos && $endNanos && $endNanos > $startNanos) {
                        $earliestStartNanos = $earliestStartNanos === null ? $startNanos : min($earliestStartNanos, $startNanos);
                        $durationSeconds += (int) round(($endNanos - $startNanos) / 1000000000);
                    }
                }

                if ($dataType === 'com.google.active_minutes') {
                    $activeMinutes += (int) ($values[0]['intVal'] ?? 0);
                }

                if ($dataType === 'com.google.distance.delta') {
                    $distanceMeters += (float) ($values[0]['fpVal'] ?? 0);
                }

                if ($dataType === 'com.google.calories.expended') {
                    $calories += (float) ($values[0]['fpVal'] ?? 0);
                }
            }
        }

        if ($durationSeconds <= 0 && $activeMinutes > 0) {
            $durationSeconds = $activeMinutes * 60;
        }

        arsort($activityCodes);
        $activityCode = array_key_first($activityCodes);
        $activityType = $this->googleFitActivityLabel($activityCode);

        return [
            'activity_code' => $activityCode,
            'activity_codes' => $activityCodes,
            'activity_type' => $activityType,
            'title' => $activityType === 'Aktivität' ? 'Google Fit Tagesaktivität' : $activityType,
            'source_kind' => 'daily_summary',
            'earliest_start_time' => $earliestStartNanos
                ? Carbon::createFromTimestampMs((int) floor($earliestStartNanos / 1000000))->format('H:i')
                : null,
            'active_minutes' => $activeMinutes,
            'duration_seconds' => $durationSeconds,
            'distance_meters' => (int) round($distanceMeters),
            'calories' => (int) round($calories),
        ];
    }

    private function googleFitActivityLabel(?int $code): string
    {
        return [
            7 => 'Gehen',
            8 => 'Laufen',
            9 => 'Joggen',
            58 => 'Radfahren',
            82 => 'Schwimmen',
            97 => 'Workout',
        ][$code] ?? 'Aktivität';
    }

    private function stravaActivityLabel(?string $type): string
    {
        return [
            'Run' => 'Laufen',
            'TrailRun' => 'Trailrun',
            'Ride' => 'Radfahren',
            'MountainBikeRide' => 'Mountainbike',
            'GravelRide' => 'Gravel',
            'VirtualRide' => 'Virtuelles Radfahren',
            'Swim' => 'Schwimmen',
            'Walk' => 'Gehen',
            'Hike' => 'Wandern',
            'Workout' => 'Workout',
            'WeightTraining' => 'Krafttraining',
            'Yoga' => 'Yoga',
            'Soccer' => 'Fußball',
            'Basketball' => 'Basketball',
            'Tennis' => 'Tennis',
            'Golf' => 'Golf',
            'AlpineSki' => 'Ski Alpin',
            'NordicSki' => 'Langlauf',
            'Snowboard' => 'Snowboard',
            'Rowing' => 'Rudern',
            'Kayaking' => 'Kajak',
            'StandUpPaddling' => 'SUP',
        ][$type] ?? ($type ?: 'Aktivität');
    }
}
