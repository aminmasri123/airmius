<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

final class GuardianProfileInput
{
    public static function checkNewAddress(string $email, ?string $guardian, string $field = 'guardian_email'): void
    {
        if (filled($guardian) && self::normalize($email) === self::normalize($guardian)) {
            throw ValidationException::withMessages([$field => match (app()->getLocale()) {
                'de' => 'Die E-Mail-Adresse der erziehungsberechtigten Person muss sich von deiner eigenen unterscheiden.',
                'fr' => 'L’adresse e-mail du responsable légal doit être différente de la vôtre.',
                'ar' => 'يجب أن يختلف البريد الإلكتروني لولي الأمر عن بريدك.',
                default => 'Your guardian must use a different email address from yours.',
            }]);
        }
    }

    public static function checkProfile(User $user, array $fields, bool $correction = false): void
    {
        $wasMinor = MinorSafety::isUnderConsentAge($user);
        $willBeMinor = MinorSafety::birthDateRequiresGuardianConsent($fields['birth_date'] ?? $user->birth_date);
        if (! $willBeMinor && ($wasMinor || $user->hasRole('minor_pending_consent'))) {
            throw ValidationException::withMessages(['birth_date' => __('account_security.errors.pending_consent_birth_date')]);
        }

        // A correction cannot start or move a consent relationship. Profile
        // completion is responsible for sending a new invitation.
        if ($correction && ! $wasMinor && $willBeMinor) {
            throw ValidationException::withMessages(['birth_date' => __('account_security.responses.guardian_email_required')]);
        }
        $old = self::normalize($user->guardian_email);
        $new = array_key_exists('guardian_email', $fields) ? self::normalize($fields['guardian_email']) : $old;
        if ($new !== $old && ($correction || $user->guardian_consent_at || $user->guardian_consent_revoked_at || $user->guardian_consent_rejected_at)) {
            throw ValidationException::withMessages(['guardian_email' => match (app()->getLocale()) {
                'de' => 'Bitte wende dich für einen Wechsel der erziehungsberechtigten Person an den Support.',
                'fr' => 'Pour changer de responsable légal, contactez l’assistance.',
                'ar' => 'لتغيير ولي الأمر، يُرجى التواصل مع الدعم.',
                default => 'Contact support to change your legal guardian.',
            }]);
        }
        if ($willBeMinor) {
            self::checkNewAddress($user->email, $new);
            self::checkNewAddress($fields['email'] ?? $user->email, $new, field: 'email');
        }
    }

    private static function normalize(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
