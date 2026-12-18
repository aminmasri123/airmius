<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ClubDunningRule;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ClubInvoiceReminder;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ClubDunningService
{
    public function matchingRule(Invoice $invoice, ?Carbon $asOf = null): ?ClubDunningRule
    {
        if (! Schema::hasTable('club_dunning_rules') || ! Schema::hasColumn('club_dunning_rules', 'level')) {
            return null;
        }

        $today = ($asOf ?: now())->copy()->startOfDay();
        $dueDate = $invoice->due_date ? Carbon::parse($invoice->due_date)->startOfDay() : $today;
        $daysOverdue = max(0, (int) $dueDate->diffInDays($today, false));

        $rules = ClubDunningRule::query()
            ->where('club_id', $invoice->club_id)
            ->where('is_active', true)
            ->orderBy('level')
            ->orderBy('days_overdue')
            ->get();

        if ($rules->isEmpty()) {
            return null;
        }

        $eligible = $rules->filter(fn (ClubDunningRule $rule) => $daysOverdue >= (int) $rule->days_overdue);

        return $eligible->last() ?: $rules->first();
    }

    /**
     * @return array{stage:int, rule:ClubDunningRule|null, fee_applied:float}
     */
    public function sendDunning(Invoice $invoice, ?User $actor = null): array
    {
        $invoice->loadMissing(['club', 'user', 'externalMember']);
        $rule = $this->matchingRule($invoice);
        $stage = (int) ($rule?->level ?: 1);
        $feeApplied = 0.0;

        DB::transaction(function () use ($invoice, $actor, $rule, $stage, &$feeApplied): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $feeAmount = round((float) ($rule?->fee_amount ?? 0), 2);

            $updates = [
                'status' => 'overdue',
                'reminder_sent_at' => now(),
            ];

            if ($rule && $feeAmount > 0 && ! $this->feeAlreadyApplied($locked, $stage)) {
                $updates['amount'] = round((float) $locked->amount + $feeAmount, 2);
                $feeApplied = $feeAmount;
            }

            $locked->update($updates);

            if ($feeApplied > 0) {
                ClubAuditLog::record($invoice->club, $actor, 'club.invoice.dunning_fee_applied', $locked, [
                    'invoice_number' => $locked->number,
                    'rule_id' => $rule->id,
                    'level' => $stage,
                    'fee_amount' => $feeApplied,
                ]);
            }

            ClubAuditLog::record($invoice->club, $actor, 'club.invoice.reminder_sent', $locked, [
                'invoice_number' => $locked->number,
                'member_id' => $locked->user_id,
                'level' => $stage,
                'rule_id' => $rule?->id,
                'fee_applied' => $feeApplied,
            ]);
        });

        $invoice->refresh();

        if ($invoice->user_id) {
            AppNotification::sendLocalized(
                (int) $invoice->user_id,
                'invoice.reminder',
                'organization.notifications.invoice_reminder_title',
                'organization.notifications.invoice_reminder_body',
                ['invoice' => $invoice->number],
                [
                    'url' => route('auth.club-memberships.index', [
                        'tab' => 'payments',
                        'club_id' => $invoice->club_id,
                        'invoice_id' => $invoice->id,
                    ]),
                    'club_id' => $invoice->club_id,
                    'invoice_id' => $invoice->id,
                    'invoice_kind' => 'club_invoice',
                    'dunning_level' => $stage,
                    'fee_applied' => $feeApplied,
                ],
            );
        }

        try {
            $mailNotification = new ClubInvoiceReminder($invoice, $stage, $rule, $feeApplied);
            if ($invoice->user) {
                $invoice->user->notify($mailNotification);
            } elseif (filled($invoice->externalMember?->email)) {
                Notification::route('mail', $invoice->externalMember->email)->notify($mailNotification);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'stage' => $stage,
            'rule' => $rule,
            'fee_applied' => $feeApplied,
        ];
    }

    private function feeAlreadyApplied(Invoice $invoice, int $level): bool
    {
        return Activity::query()
            ->where('club_id', $invoice->club_id)
            ->where('type', 'club.invoice.dunning_fee_applied')
            ->where('subject_id', $invoice->id)
            ->get(['data'])
            ->contains(fn (Activity $log) => (int) ($log->data['level'] ?? 0) === $level);
    }
}
