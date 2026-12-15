<?php

namespace App\Services;

use App\Models\User;
use App\Support\AppFooterNavigation;
use App\Support\MinorSafety;
use App\Support\NavigationModules;
use App\Support\NotificationRouting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateUserSettings
{
    public function __construct(
        private readonly ProductAnalyticsConsentService $analytics,
        private readonly UserPrivacyRightsService $privacy,
    ) {}

    /** Only the validated keys that the current settings panel sent may change. */
    public function apply(User $account, array $data): void
    {
        DB::transaction(function () use ($account, $data) {
            $submittedFields = array_keys($data);
            // Merge individual channel and event preferences with the latest saved values.
            $user = User::query()->lockForUpdate()->findOrFail($account->getKey());
            foreach (['theme', 'country', 'profile_visibility', 'direct_message_privacy', 'friend_request_privacy'] as $key) {
                if (! isset($data[$key])) {
                    unset($data[$key]);
                }
            }
            if (isset($data['country'])) {
                $data['country'] = strtoupper($data['country']);
            }
            if (MinorSafety::isUnderConsentAge($user)) {
                $data = array_replace($data, MinorSafety::privacyDefaults());
            }
            if (array_key_exists('notification_channels', $data)) {
                $channels = $data['notification_channels'] ?? [];
                if (array_diff(array_keys($channels), NotificationRouting::preferenceKeys())) {
                    throw ValidationException::withMessages([
                        'notification_channels' => __('notification_settings.validation.unknown_channel'),
                    ]);
                }
                $data['notification_channels'] = array_replace(
                    NotificationRouting::preferencesFor($user),
                    array_map('boolval', $channels),
                );
            }
            if (array_key_exists('enabled_navigation_modules', $data)) {
                $data['enabled_navigation_modules'] = NavigationModules::sanitize($user, $data['enabled_navigation_modules']);
            }
            if (array_key_exists('app_footer_navigation', $data)) {
                $data['app_footer_navigation'] = AppFooterNavigation::sanitize($data['app_footer_navigation']);
            }

            $filters = [];
            if (array_key_exists('event_radius_km', $data)) {
                $filters['radius_km'] = isset($data['event_radius_km']) ? (int) $data['event_radius_km'] : null;
            }
            if (array_key_exists('event_default_sport_ids', $data)) {
                $data['event_default_sport_ids'] = collect($data['event_default_sport_ids'])
                    ->map(fn ($id) => (int) $id)->unique()->values()->all();
                $filters['sport_ids'] = $data['event_default_sport_ids'];
            }
            if ($filters !== []) {
                $data['event_default_filters'] = array_replace($user->event_default_filters ?? [], $filters);
            }

            $previous = (bool) $user->product_analytics_consent;
            if (array_key_exists('product_analytics_consent', $data)) {
                $data = array_replace($data, $this->analytics->updates($user, $data));
            }
            $user->fill($data);
            if ($user->isDirty()) {
                $user->save();
                $this->analytics->auditIfChanged($user, $previous);
                $this->privacy->auditSettingsWithdrawals($user, $submittedFields);
            }
        });

        $account->refresh();
    }
}
