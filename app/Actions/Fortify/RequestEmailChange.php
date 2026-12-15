<?php

namespace App\Actions\Fortify;

use App\Models\User;

final class RequestEmailChange
{
    public function send(User $user, string $next): void
    {
        $token = bin2hex(random_bytes(32));
        $expires = now()->addMinutes(30);
        \Illuminate\Support\Facades\Cache::put('email-change:'.$user->id, [
            'token_hash' => hash('sha256', $token), 'previous' => $user->email, 'next' => $next,
        ], $expires);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('account.email-change.confirm', $expires, ['token' => $token]);
        \Illuminate\Support\Facades\Notification::route('mail', $user->email)
            ->notify(new \App\Notifications\AccountSecurityNotice('Eine Änderung deiner E-Mail-Adresse wurde angefordert.'));
        \Illuminate\Support\Facades\Notification::route('mail', $next)
            ->notify(new \App\Notifications\AccountSecurityNotice('Bestätige die neue Adresse für dein Airmius-Konto innerhalb von 30 Minuten.', $url));
    }

    public static function pendingMessage(): string
    {
        return match (app()->getLocale()) {
            'de' => 'Bitte bestätige die neue E-Mail-Adresse innerhalb von 30 Minuten. Bis dahin gilt die bisherige Adresse.',
            'fr' => 'Confirmez votre nouvelle adresse e-mail sous 30 minutes. D’ici là, votre adresse actuelle reste valable.',
            'ar' => 'يرجى تأكيد عنوان البريد الإلكتروني الجديد خلال 30 دقيقة. سيظل العنوان الحالي ساريًا حتى ذلك الحين.',
            default => 'Confirm your new email address within 30 minutes. Your current address remains active until then.',
        };
    }
}
