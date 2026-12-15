<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\EmailTemplate;
use App\Support\TransactionalMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuardianConsentRequested extends Notification
{
    use Queueable;

    public function __construct(
        public User $minor
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public static function reviewUrl(User $minor): string
    {
        return $minor->guardian_consent_revoked_at
            ? route('guardian-access.children')
            : route('guardian-consent.show', $minor->guardian_consent_token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = EmailTemplate::content('guardian_consent_requested', [
            'minor_name' => $this->minor->name,
        ]);

        $message = (new MailMessage)
            ->subject($content['subject'])
            ->markdown('emails.guardian-consent-requested', [
                'greeting' => $content['greeting'],
                'body' => $content['body'],
                'reviewUrl' => self::reviewUrl($this->minor),
                'consentVersion' => $this->minor->guardian_consent_version ?: config('guardian.consent_version'),
            ]);

        return app(TransactionalMail::class)->applyToMessage($message, 'security');
    }
}
