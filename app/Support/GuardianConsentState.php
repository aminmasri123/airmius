<?php

namespace App\Support;

use App\Models\ClubMemberCardToken;
use App\Models\User;
use Illuminate\Support\Str;

class GuardianConsentState
{
    public static function sync(User $user): void
    {
        // An erased or incomplete profile is not evidence of a birthday.
        if (! $user->birth_date) {
            return;
        }

        if (! MinorSafety::isUnderConsentAge($user)) {
            self::completeAgeTransition($user);

            return;
        }

        MinorSafety::enforcePrivacyDefaults($user);

        if ($user->guardian_consent_at || $user->guardian_consent_rejected_at || $user->guardian_consent_revoked_at || blank($user->guardian_email)) {
            return;
        }

        $shouldNotify = ! $user->guardian_consent_requested_at || ! $user->guardian_consent_token;

        $user->forceFill([
            'guardian_consent_requested_at' => $user->guardian_consent_requested_at ?: now(),
            'guardian_consent_rejected_at' => null,
            'guardian_consent_token' => $user->guardian_consent_token ?: Str::random(64),
            'guardian_consent_version' => config('guardian.consent_version'),
        ])->save();

        if (! $user->hasRole('minor_pending_consent')) {
            $user->syncRoles(['minor_pending_consent']);
        }

        if ($shouldNotify) {
            GuardianConsentNotifier::send($user, $user->guardian_email);
        }
    }

    /** Called with the child's row locked in the parent decision transaction. */
    public static function revoke(User $child, string $guardianEmail): void
    {
        $now = now();
        $child->forceFill([
            'guardian_consent_at' => null,
            'guardian_consent_rejected_at' => null,
            'guardian_consent_revoked_at' => $now,
            'guardian_consent_revoked_by_email' => $guardianEmail,
            'guardian_consent_token' => null,
            ...MinorSafety::privacyDefaults(),
        ])->save();

        self::requireNewConsent($child);
    }

    public static function requireNewConsent(User $child): void
    {
        $now = now();
        if ($child->hasRole('minor_player')) {
            $child->removeRole('minor_player');
        }
        if (! $child->hasRole('minor_pending_consent')) {
            $child->assignRole('minor_pending_consent');
        }

        // A screenshot or a previous code in the rotation grace period must stop working too.
        ClubMemberCardToken::query()
            ->where('user_id', $child->id)
            ->where('expires_at', '>', $now)
            ->where(fn ($query) => $query->whereNull('revoked_at')->orWhere('revoked_at', '>', $now))
            ->update(['revoked_at' => $now]);
    }

    private static function completeAgeTransition(User $user): void
    {
        if (! $user->hasRole('minor_pending_consent')) {
            return;
        }

        $user->forceFill([
            'guardian_consent_token' => null,
            'guardian_consent_rejected_at' => null,
            'guardian_consent_revoked_at' => null,
            'guardian_consent_revoked_by_email' => null,
        ])->save();

        $user->removeRole('minor_pending_consent');

        if (! $user->roles()->exists()) {
            $user->assignRole('player');
        }
    }
}
