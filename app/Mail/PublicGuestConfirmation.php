<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class PublicGuestConfirmation extends Mailable
{
    public function __construct(public readonly string $code) {}

    public function build(): self
    {
        [$subject, $hint] = match (app()->getLocale()) {
            'de' => ['Airmius – Gastanfrage bestätigen', 'Dein Code gilt 10 Minuten. Gib ihn nur auf der Seite ein, auf der du den Code angefordert hast.'],
            'fr' => ['Airmius – Confirmer votre demande', 'Ce code est valable 10 minutes. Saisissez-le uniquement sur la page où vous l’avez demandé.'],
            'ar' => ['Airmius – تأكيد طلب الضيف', 'رمزك صالح لمدة 10 دقائق. أدخله فقط في الصفحة التي طلبت فيها الرمز.'],
            default => ['Airmius – Confirm your guest request', 'This code expires in 10 minutes. Enter it only on the page where you requested it.'],
        };

        return $this->subject($subject)->html('<p dir="auto">'.e($hint).'</p><p dir="ltr"><strong>'.e($this->code).'</strong></p>');
    }
}
