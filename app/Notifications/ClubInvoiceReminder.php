<?php

namespace App\Notifications;

use App\Models\ClubDunningRule;
use App\Models\Invoice;
use App\Support\LocalizedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ClubInvoiceReminder extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Invoice $invoice,
        private readonly int $stage,
        private readonly ?ClubDunningRule $rule = null,
        private readonly float $feeApplied = 0.0,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = LocalizedMail::for($notifiable);
        $invoice = $this->invoice->loadMissing('club:id,name');

        $message = (new MailMessage)
            ->subject($mail->text('invoice.reminder_subject', ['invoice' => $invoice->number]))
            ->greeting($mail->greeting($notifiable))
            ->line($mail->text('invoice.reminder_body', ['invoice' => $invoice->number]))
            ->line($mail->text('common.fields.amount', ['value' => $mail->money((float) $invoice->amount, 'EUR')]))
            ->line($mail->text('common.fields.due_on', ['value' => $mail->date($invoice->due_date)]));

        if ($this->feeApplied > 0) {
            $message->line('Mahngebühr: '.$mail->money($this->feeApplied, 'EUR'));
        }

        if ($this->rule && (int) $this->rule->grace_days > 0) {
            $graceUntil = now()->addDays((int) $this->rule->grace_days);
            $message->line('Neue Zahlungsfrist: '.$mail->date($graceUntil));
        }

        if (filled($this->rule?->message_template)) {
            $message->line((string) $this->rule->message_template);
        }

        return $message
            ->action($mail->text('common.actions.invoice'), route('auth.club-memberships.index'))
            ->line(($this->rule?->name ? $this->rule->name.' · ' : '').'Mahnstufe '.$this->stage);
    }
}
