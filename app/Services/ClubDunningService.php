<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Club;
use App\Models\ClubDunningEvent;
use App\Models\ClubDunningRule;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\ClubInvoiceReminder;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use App\Support\PaymentStatusMachine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClubDunningService
{
    public const CHANNELS = ['email', 'letter', 'portal', 'sepa_notice'];

    public const DELIVERY_STATUSES = ['pending', 'sent', 'delivered', 'bounced', 'failed'];

    public function __construct(private readonly ?PaymentStatusMachine $statusMachine = null) {}

    public function createRule(Club $club, array $data, User $actor): ClubDunningRule
    {
        return DB::transaction(function () use ($club, $data, $actor) {
            $version = ((int) ClubDunningRule::query()->where('club_id', $club->id)->max('version')) + 1;

            if (($data['is_active'] ?? true) === true) {
                ClubDunningRule::query()->where('club_id', $club->id)->update(['is_active' => false]);
            }

            return ClubDunningRule::query()->create([
                'club_id' => $club->id,
                'version' => $version,
                'name' => $data['name'],
                'stages' => $this->normalizeStages($data['stages']),
                'exceptions' => $data['exceptions'] ?? [],
                'channel_requirements' => $data['channel_requirements'] ?? [],
                'is_active' => $data['is_active'] ?? true,
                'created_by' => $actor->id,
            ]);
        });
    }

    public function record(Invoice $invoice, array $data, User $actor): ClubDunningEvent
    {
        $statusMachine = $this->statusMachine ?? app(PaymentStatusMachine::class);

        return DB::transaction(function () use ($invoice, $data, $actor, $statusMachine) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $rule = $this->ruleFor($invoice, $data['rule_id'] ?? null);
            $stageNumber = (int) $data['stage'];
            $stage = collect($rule?->stages ?? [])->first(fn (array $item) => (int) ($item['stage'] ?? 0) === $stageNumber) ?? [];
            if ($rule && $stage === []) {
                throw ValidationException::withMessages(['stage' => 'The selected dunning stage does not exist in the active rule.']);
            }
            $idempotencyKey = $data['idempotency_key'] ?? $this->defaultIdempotencyKey($invoice, $stageNumber, $data);

            $existing = ClubDunningEvent::query()
                ->where('invoice_id', $invoice->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }

            if ($statusMachine->isImmutableClaimStatus($invoice->claim_status ?: $invoice->status)) {
                throw ValidationException::withMessages(['invoice' => 'Paid or cancelled claims cannot be dunned.']);
            }
            if (! $invoice->due_date) {
                throw ValidationException::withMessages(['invoice' => 'An invoice without a due date cannot be dunned.']);
            }
            $eligibleOn = $invoice->due_date->copy()->addDays((int) ($stage['days_after_due'] ?? 0))->startOfDay();
            $evaluatedOn = isset($data['evaluated_on'])
                ? \Illuminate\Support\Carbon::parse($data['evaluated_on'])->startOfDay()
                : now()->startOfDay();
            if ($eligibleOn->greaterThan($evaluatedOn)) {
                throw ValidationException::withMessages([
                    'stage' => 'This dunning stage is available on '.$eligibleOn->toDateString().'.',
                ]);
            }

            $nextClaimStatus = PaymentStatusMachine::CLAIM_OVERDUE;
            $statusMachine->assertClaimTransition($invoice->claim_status ?: $invoice->status, $nextClaimStatus);
            $invoice->forceFill([
                'status' => $invoice->status === 'cancelled' ? 'cancelled' : 'overdue',
                'claim_status' => $nextClaimStatus,
                'reminder_sent_at' => now(),
            ])->save();

            return ClubDunningEvent::query()->create([
                'club_id' => $invoice->club_id,
                'invoice_id' => $invoice->id,
                'club_dunning_rule_id' => $rule?->id,
                'rule_version' => $rule?->version,
                'stage' => $stageNumber,
                'status' => ($data['exception_reason'] ?? null) ? 'exception' : 'recorded',
                'channel' => $data['channel'] ?? ($stage['channel'] ?? 'email'),
                'delivery_status' => $data['delivery_status'] ?? 'pending',
                'delivered_at' => $data['delivered_at'] ?? null,
                'evidence_reference' => $data['evidence_reference'] ?? null,
                'fee_cents' => $data['fee_cents'] ?? ($stage['fee_cents'] ?? 0),
                'fee_invoice_number' => $data['fee_invoice_number'] ?? null,
                'blocks_service' => $data['blocks_service'] ?? ($stage['blocks_service'] ?? false),
                'is_exception' => (bool) ($data['exception_reason'] ?? false),
                'exception_reason' => $data['exception_reason'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor->id,
                'payload' => [
                    'rule_stage' => $stage,
                    'note' => $data['note'] ?? null,
                ],
            ]);
        });
    }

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

    private function ruleFor(Invoice $invoice, ?int $ruleId): ?ClubDunningRule
    {
        $query = ClubDunningRule::query()->where('club_id', $invoice->club_id);

        return $ruleId
            ? $query->whereKey($ruleId)->firstOrFail()
            : $query->where('is_active', true)->latest('version')->first();
    }

    private function normalizeStages(array $stages): array
    {
        return collect($stages)
            ->map(fn (array $stage) => [
                'stage' => (int) $stage['stage'],
                'days_after_due' => (int) ($stage['days_after_due'] ?? 0),
                'fee_cents' => (int) ($stage['fee_cents'] ?? 0),
                'channel' => $stage['channel'] ?? 'email',
                'blocks_service' => (bool) ($stage['blocks_service'] ?? false),
            ])
            ->sortBy('stage')
            ->values()
            ->all();
    }

    private function defaultIdempotencyKey(Invoice $invoice, int $stage, array $data): string
    {
        return implode(':', [
            'invoice',
            $invoice->id,
            'dunning',
            $stage,
            $data['channel'] ?? 'email',
        ]);
    }
}
