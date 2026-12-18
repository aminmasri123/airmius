<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubBankReconciliationRule;
use App\Models\ClubFinanceEntry;
use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ClubMembershipInput;
use App\Support\EncryptedIbanValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClubMembershipBankReconciliationService
{
    public function readRows(string $path): array
    {
        return app(BankCsvMapper::class)->inspect($path)['rows'];
    }

    public function transactionFromRow(array $row): ?array
    {
        $amount = ClubMembershipInput::normalizeMoney(
            $row['betrag'] ?? $row['amount'] ?? $row['umsatz'] ?? $row['wert'] ?? null
        );

        if ($amount === null) {
            return null;
        }

        $purpose = trim((string) (
            $row['verwendungszweck']
            ?? $row['purpose']
            ?? $row['referenz']
            ?? $row['reference']
            ?? $row['buchungstext']
            ?? ''
        ));
        $debtorName = trim((string) (
            $row['auftraggeber']
            ?? $row['zahler']
            ?? $row['name']
            ?? $row['debtor_name']
            ?? ''
        ));
        $debtorIban = ClubMembershipInput::normalizeIban($row['iban'] ?? $row['debtor_iban'] ?? $row['konto'] ?? null);
        $bookingDate = ClubMembershipInput::normalizeDate($row['datum'] ?? $row['date'] ?? $row['buchungstag'] ?? $row['booking_date'] ?? null);
        $currency = strtoupper(trim((string) ($row['waehrung'] ?? $row['currency'] ?? 'EUR'))) ?: 'EUR';

        $hashPayload = implode('|', [
            $bookingDate,
            number_format((float) $amount, 2, '.', ''),
            $currency,
            $debtorName,
            $debtorIban,
            $purpose,
        ]);

        return [
            'transaction_hash' => hash('sha256', $hashPayload),
            'booking_date' => $bookingDate,
            'amount' => $amount,
            'currency' => $currency,
            'debtor_name' => $debtorName ?: null,
            'debtor_iban' => $debtorIban,
            'purpose' => $purpose ?: null,
            'raw_data' => $row,
        ];
    }

    public function matchInvoice(Club $club, array $transaction): array
    {
        $openInvoices = Invoice::query()
            ->where('club_id', $club->id)
            ->whereIn('status', ['open', 'overdue'])
            ->whereNotNull('user_id')
            ->with('user:id,name,email')
            ->withSum('settledPayments', 'amount')
            ->get();

        $purpose = strtoupper((string) ($transaction['purpose'] ?? ''));
        $normalizedPurpose = $this->normalizeToken($purpose);
        $amount = round((float) $transaction['amount'], 2);
        $amountCents = (int) round($amount * 100);

        $numberMatch = $openInvoices->first(fn (Invoice $invoice) => $this->purposeContainsInvoiceNumber($purpose, $normalizedPurpose, $invoice->number)
            && $invoice->outstandingCents() === $amountCents);

        if ($numberMatch) {
            return [
                'invoice' => $numberMatch,
                'status' => 'matched',
                'confidence' => 100,
                'reason' => 'Rechnungsnummer und Betrag stimmen überein.',
            ];
        }

        // Member number matching (e.g. M-42 or 1042 in payment reference)
        $memberNumberMatch = $this->matchByMemberNumber($club, $openInvoices, $purpose, $normalizedPurpose, $amountCents);
        if ($memberNumberMatch !== null) {
            return $memberNumberMatch;
        }

        $sameAmountInvoices = $openInvoices
            ->filter(fn (Invoice $invoice) => $invoice->outstandingCents() === $amountCents)
            ->values();

        if ($sameAmountInvoices->count() === 1) {
            $invoice = $sameAmountInvoices->first();
            $membership = DB::table('club_user')
                ->where('club_id', $club->id)
                ->where('user_id', $invoice->user_id)
                ->first();

            if ($membership && $transaction['debtor_iban'] && ClubMembershipInput::normalizeIban(EncryptedIbanValue::decrypt($membership->sepa_iban ?? null)) === $transaction['debtor_iban']) {
                return [
                    'invoice' => $invoice,
                    'status' => 'matched',
                    'confidence' => 95,
                    'reason' => 'Betrag und IBAN stimmen überein.',
                ];
            }

            if ($invoice->user && $this->nameLooksSimilar($invoice->user->name, $transaction['debtor_name'] ?? '')) {
                return [
                    'invoice' => $invoice,
                    'status' => 'suggested',
                    'confidence' => 75,
                    'reason' => 'Betrag stimmt, Name wirkt passend.',
                ];
            }

            // Family / Guardian matching: parent paying for minor child
            if ($this->guardianMatchesDebtor($invoice->user_id, $transaction['debtor_name'] ?? '')) {
                return [
                    'invoice' => $invoice,
                    'status' => 'suggested',
                    'confidence' => 85,
                    'reason' => 'Betrag stimmt, Zahler ist zugeordneter Erziehungsberechtigter.',
                ];
            }
        }

        return [
            'invoice' => null,
            'status' => 'unmatched',
            'confidence' => 0,
            'reason' => 'Keine eindeutige offene Rechnung gefunden.',
        ];
    }

    private function normalizeToken(?string $value): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]+/i', '', (string) $value) ?? '');
    }

    private function purposeContainsInvoiceNumber(string $purposeUpper, string $normalizedPurpose, ?string $invoiceNumber): bool
    {
        if (! $invoiceNumber) {
            return false;
        }
        $invUpper = strtoupper($invoiceNumber);
        if (str_contains($purposeUpper, $invUpper)) {
            return true;
        }
        $invNorm = $this->normalizeToken($invoiceNumber);

        return strlen($invNorm) >= 5 && str_contains($normalizedPurpose, $invNorm);
    }

    private function matchByMemberNumber(Club $club, $openInvoices, string $purposeUpper, string $normalizedPurpose, int $amountCents): ?array
    {
        if ($purposeUpper === '' || $openInvoices->isEmpty()) {
            return null;
        }

        $memberships = DB::table('club_user')
            ->where('club_id', $club->id)
            ->whereNotNull('member_number')
            ->where('member_number', '!=', '')
            ->get(['user_id', 'member_number']);

        foreach ($memberships as $membership) {
            $num = strtoupper(trim((string) $membership->member_number));
            $numNorm = $this->normalizeToken($num);
            if (strlen($numNorm) < 2) {
                continue;
            }
            $matched = (bool) preg_match('/(^|[^A-Z0-9])'.preg_quote($num, '/').'([^A-Z0-9]|$)/', $purposeUpper);
            if (! $matched) {
                continue;
            }

            $userInvoices = $openInvoices->where('user_id', $membership->user_id)->values();
            if ($userInvoices->isEmpty()) {
                continue;
            }

            $exact = $userInvoices->first(fn (Invoice $inv) => $inv->outstandingCents() === $amountCents);
            if ($exact) {
                return [
                    'invoice' => $exact,
                    'status' => 'suggested',
                    'confidence' => 92,
                    'reason' => "Mitgliedsnummer {$num} und Betrag stimmen mit offener Rechnung {$exact->number} überein.",
                ];
            }

            $oldest = $userInvoices->sortBy('due_date')->first();

            return [
                'invoice' => $oldest,
                'status' => 'suggested',
                'confidence' => 80,
                'reason' => "Mitgliedsnummer {$num} erkannt – älteste offene Rechnung {$oldest->number} vorgeschlagen.",
            ];
        }

        return null;
    }

    private function guardianMatchesDebtor(?int $childUserId, string $debtorName): bool
    {
        if (! $childUserId || trim($debtorName) === '' || ! Schema::hasTable('guardian_child_relationships')) {
            return false;
        }

        $guardianIds = DB::table('guardian_child_relationships')
            ->where('child_user_id', $childUserId)
            ->pluck('guardian_user_id');

        if ($guardianIds->isEmpty()) {
            return false;
        }

        $guardianNames = User::query()->whereIn('id', $guardianIds)->pluck('name');
        foreach ($guardianNames as $name) {
            if ($this->nameLooksSimilar($name, $debtorName)) {
                return true;
            }
        }

        return false;
    }

    public function matchLearnedRule(Club $club, array $transaction): ?array
    {
        if (! Schema::hasTable('club_bank_reconciliation_rules')) {
            return null;
        }

        $amount = (float) ($transaction['amount'] ?? 0);
        $dir = $amount < 0 ? 'expense' : 'income';
        $rules = ClubBankReconciliationRule::query()
            ->where('club_id', $club->id)
            ->whereIn('direction', ['both', $dir])
            ->orderByDesc('hits_count')
            ->get();

        $iban = strtoupper((string) ($transaction['debtor_iban'] ?? ''));
        $name = mb_strtolower((string) ($transaction['debtor_name'] ?? ''));
        $purpose = mb_strtolower((string) ($transaction['purpose'] ?? ''));

        foreach ($rules as $rule) {
            $needle = mb_strtolower(trim((string) $rule->match_value));
            if ($needle === '') {
                continue;
            }
            $hit = match ($rule->match_field) {
                'debtor_iban' => $iban !== '' && $iban === strtoupper($needle),
                'debtor_name' => $name !== '' && str_contains($name, $needle),
                'purpose_keyword' => $purpose !== '' && str_contains($purpose, $needle),
                default => false,
            };
            if ($hit) {
                return [
                    'invoice' => null,
                    'status' => 'suggested',
                    'confidence' => 88,
                    'reason' => "Gelernte Regel: {$rule->category}".($rule->tax_sphere ? " ({$rule->tax_sphere})" : ''),
                    'suggested_action' => $rule->action,
                    'rule_id' => $rule->id,
                    'suggested_category' => $rule->category,
                    'suggested_tax_sphere' => $rule->tax_sphere,
                ];
            }
        }

        return null;
    }

    public function matchDonation(array $transaction): ?array
    {
        if ((float) ($transaction['amount'] ?? 0) <= 0) {
            return null;
        }
        $purpose = (string) ($transaction['purpose'] ?? '');
        if (! preg_match('/\b(spende|spenden|donation|f(ö|oe)rderspende|schenkung|zuwendung)\b/i', $purpose)) {
            return null;
        }

        return [
            'invoice' => null,
            'status' => 'suggested',
            'confidence' => 90,
            'reason' => 'Spende im Verwendungszweck erkannt – als Spende (Ideeller Bereich) verbuchen.',
            'suggested_action' => 'donation',
            'suggested_category' => 'Spende',
            'suggested_tax_sphere' => 'ideell',
        ];
    }

    public function matchSepaBatch(Club $club, array $transaction): ?array
    {
        if ((float) ($transaction['amount'] ?? 0) <= 0 || ! Schema::hasTable('sepa_batches')) {
            return null;
        }
        $amount = round((float) $transaction['amount'], 2);
        $batch = DB::table('sepa_batches')
            ->where('club_id', $club->id)
            ->whereIn('status', ['generated', 'submitted', 'pending'])
            ->whereRaw('ROUND(total_amount, 2) = ?', [$amount])
            ->orderByDesc('id')
            ->first();

        if (! $batch) {
            return null;
        }

        return [
            'invoice' => null,
            'status' => 'suggested',
            'confidence' => 95,
            'reason' => "SEPA-Sammler #{$batch->id} mit passendem Gesamtbetrag erkannt.",
            'suggested_action' => 'sepa_batch',
            'sepa_batch_id' => $batch->id,
        ];
    }

    public function matchTransaction(Club $club, array $transaction): array
    {
        $amount = round((float) ($transaction['amount'] ?? 0), 2);
        if ($amount < 0) {
            $negative = $this->matchNegativeTransaction($club, $transaction);
            if ($negative['invoice'] !== null) {
                return $negative;
            }
            if ($rule = $this->matchLearnedRule($club, $transaction)) {
                return $rule;
            }

            return $negative;
        }

        $preview = $this->previewAllocations($club, $transaction);
        if ($preview['allocations'] !== [] && $preview['conflicts'] === []) {
            return [
                'invoice' => $preview['allocations'][0]['invoice'],
                'status' => $preview['status'],
                'confidence' => $preview['confidence'],
                'reason' => $preview['reason'],
                'allocations' => $preview['allocations'],
            ];
        }

        $single = $this->matchInvoice($club, $transaction);
        if ($single['invoice'] !== null) {
            return $single;
        }

        if ($sepa = $this->matchSepaBatch($club, $transaction)) {
            return $sepa;
        }

        if ($donation = $this->matchDonation($transaction)) {
            return $donation;
        }

        if ($rule = $this->matchLearnedRule($club, $transaction)) {
            return $rule;
        }

        return $single;
    }

    private function matchNegativeTransaction(Club $club, array $transaction): array
    {
        $purpose = strtoupper((string) ($transaction['purpose'] ?? ''));
        $absAmountCents = (int) round(abs((float) ($transaction['amount'] ?? 0)) * 100);
        $isChargebackKeyword = (bool) preg_match('/R(UE|Ü)CKLASTSCHRIFT|CHARGEBACK|RETURN\s*DEBIT|STORNO|MD06|AC04|AM04|MS02|MS03/i', $purpose);

        $paidInvoices = Invoice::query()
            ->where('club_id', $club->id)
            ->where('status', 'paid')
            ->whereNotNull('user_id')
            ->with('user:id,name,email')
            ->latest('id')
            ->limit(250)
            ->get();

        $numberMatch = $paidInvoices->first(fn (Invoice $inv) => str_contains($purpose, strtoupper($inv->number)));
        if ($numberMatch) {
            return [
                'invoice' => $numberMatch,
                'status' => 'suggested',
                'confidence' => $isChargebackKeyword ? 95 : 80,
                'reason' => 'Mögliche SEPA-Rücklastschrift zu Rechnung '.$numberMatch->number.' erkannt.',
                'is_chargeback' => true,
            ];
        }

        if ($isChargebackKeyword) {
            $amountMatch = $paidInvoices->filter(fn (Invoice $inv) => (int) round((float) $inv->amount * 100) === $absAmountCents)->values();
            if ($amountMatch->count() === 1) {
                return [
                    'invoice' => $amountMatch->first(),
                    'status' => 'suggested',
                    'confidence' => 80,
                    'reason' => 'Mögliche SEPA-Rücklastschrift (Betrag & Stichwort passend).',
                    'is_chargeback' => true,
                ];
            }
        }

        return [
            'invoice' => null,
            'status' => 'unmatched',
            'confidence' => 0,
            'reason' => $isChargebackKeyword
                ? 'Rücklastschrift erkannt – bitte Rechnung zuordnen oder als Ausgabe verbuchen.'
                : 'Ausgabe / Lastschrift – als Finanzbuchung verbuchen oder ignorieren.',
            'is_chargeback' => $isChargebackKeyword,
        ];
    }

    public function allocateExistingTransaction(
        BankTransaction $bankTransaction,
        array $allocations,
        ?array $overpaymentFinanceEntry = null,
        ?User $actor = null
    ): array {
        return DB::transaction(function () use ($bankTransaction, $allocations, $overpaymentFinanceEntry, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if(
                $bankTransaction->status === 'matched' || $bankTransaction->payment_id !== null || $bankTransaction->finance_entry_id !== null,
                422,
                __('organization.club.bank_transaction_already_booked')
            );
            abort_if((float) $bankTransaction->amount <= 0, 422, 'Negative Umsätze können nicht als Beitragszahlung zugeordnet werden.');

            $club = $bankTransaction->club;
            $txAmountCents = (int) round((float) $bankTransaction->amount * 100);
            $allocatedCents = 0;
            $payments = [];
            $storedAllocations = [];

            foreach ($allocations as $item) {
                $invoiceId = (int) ($item['invoice_id'] ?? 0);
                $cents = (int) round((float) ($item['amount'] ?? 0) * 100);
                abort_if($invoiceId <= 0 || $cents <= 0, 422, 'Ungültige Zuordnungszeile.');

                /** @var Invoice $invoice */
                $invoice = Invoice::query()
                    ->where('club_id', $club->id)
                    ->lockForUpdate()
                    ->findOrFail($invoiceId);

                abort_if(in_array($invoice->status, ['paid', 'cancelled'], true), 422, 'Rechnung ist bereits bezahlt oder storniert.');

                $outstanding = $invoice->outstandingCents();
                $allocatedCents += $cents;

                $payment = app(ClubInvoicePaymentService::class)->record($invoice, [
                    'amount' => number_format($cents / 100, 2, '.', ''),
                    'method' => 'bank_import',
                    'reference' => $bankTransaction->purpose,
                    'paid_at' => $bankTransaction->booking_date?->toDateString() ?? now(),
                    'notes' => 'Per Bankabgleich zugeordnet.',
                    'club_money_account_id' => $bankTransaction->club_money_account_id,
                    'idempotency_key' => 'bank:'.$bankTransaction->transaction_hash.':invoice:'.$invoice->id.':alloc',
                ], $actor ?? request()->user(), $cents > $outstanding);

                $payments[] = $payment;
                $storedAllocations[] = [
                    'invoice_id' => $invoice->id,
                    'payment_id' => $payment->id,
                    'amount_cents' => $cents,
                ];
            }

            abort_if($allocatedCents > $txAmountCents, 422, 'Die Summe der Zuordnungen überschreitet den Umsatzbetrag.');

            $remainderCents = $txAmountCents - $allocatedCents;
            $financeEntry = null;

            if ($remainderCents > 0 && $overpaymentFinanceEntry !== null) {
                $financeEntry = ClubFinanceEntry::query()->create([
                    'club_id' => $club->id,
                    'club_money_account_id' => $bankTransaction->club_money_account_id,
                    'type' => 'income',
                    'category' => trim((string) ($overpaymentFinanceEntry['category'] ?? 'Spende / Überzahlung')) ?: 'Spende / Überzahlung',
                    'title' => trim((string) ($overpaymentFinanceEntry['title'] ?? ('Überzahlung '.($bankTransaction->debtor_name ?: 'Bankabgleich')))),
                    'amount' => number_format($remainderCents / 100, 2, '.', ''),
                    'booked_at' => $bankTransaction->booking_date?->toDateString() ?? now()->toDateString(),
                    'notes' => 'Restbetrag aus Bankabgleich #'.$bankTransaction->id,
                    'created_by' => ($actor ?? request()->user())?->id,
                ]);
            }

            $rawData = is_array($bankTransaction->raw_data) ? $bankTransaction->raw_data : [];
            $rawData['allocations'] = $storedAllocations;
            $rawData['allocation_payment_ids'] = collect($payments)->pluck('id')->all();

            $update = [
                'invoice_id' => $storedAllocations[0]['invoice_id'] ?? null,
                'payment_id' => $payments[0]?->id,
                'status' => 'matched',
                'match_confidence' => 100,
                'match_reason' => count($storedAllocations) > 1
                    ? 'Manuell als Sammelzahlung zugeordnet ('.count($storedAllocations).' Rechnungen).'
                    : 'Manuell zugeordnet.',
                'raw_data' => $rawData,
            ];
            if ($financeEntry && Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $update['finance_entry_id'] = $financeEntry->id;
            }
            $bankTransaction->update($update);

            return [
                'transaction' => $bankTransaction->fresh(),
                'payments' => $payments,
                'finance_entry' => $financeEntry,
            ];
        });
    }

    public function bookAsFinanceEntry(BankTransaction $bankTransaction, array $data, ?User $actor = null): ClubFinanceEntry
    {
        return DB::transaction(function () use ($bankTransaction, $data, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if(
                $bankTransaction->status === 'matched' || $bankTransaction->payment_id !== null || $bankTransaction->finance_entry_id !== null,
                422,
                __('organization.club.bank_transaction_already_booked')
            );

            $amount = abs((float) $bankTransaction->amount);
            $type = (float) $bankTransaction->amount < 0 ? 'expense' : 'income';
            $taxSphere = trim((string) ($data['tax_sphere'] ?? ''));

            $entryAttrs = [
                'club_id' => $bankTransaction->club_id,
                'club_money_account_id' => $bankTransaction->club_money_account_id,
                'type' => $data['type'] ?? $type,
                'category' => trim((string) ($data['category'] ?? ($type === 'expense' ? 'Sonstige Ausgaben' : 'Sonstige Einnahmen'))),
                'title' => trim((string) ($data['title'] ?? ($bankTransaction->debtor_name ?: $bankTransaction->purpose ?: 'Bankumsatz'))),
                'amount' => number_format($amount, 2, '.', ''),
                'booked_at' => $bankTransaction->booking_date?->toDateString() ?? now()->toDateString(),
                'notes' => trim((string) ($data['notes'] ?? ($bankTransaction->purpose ?? ''))),
                'created_by' => ($actor ?? request()->user())?->id,
            ];
            if ($taxSphere !== '' && Schema::hasColumn('club_finance_entries', 'tax_sphere')) {
                $entryAttrs['tax_sphere'] = $taxSphere;
            }
            $entry = ClubFinanceEntry::query()->create($entryAttrs);

            // Optionally learn a reusable rule for future imports
            if (! empty($data['save_rule']) && Schema::hasTable('club_bank_reconciliation_rules')) {
                $matchField = $bankTransaction->debtor_iban ? 'debtor_iban' : 'debtor_name';
                $matchValue = $bankTransaction->debtor_iban ?: $bankTransaction->debtor_name;
                if (filled($matchValue)) {
                    ClubBankReconciliationRule::query()->updateOrCreate(
                        [
                            'club_id' => $bankTransaction->club_id,
                            'match_field' => $matchField,
                            'match_value' => $matchValue,
                            'direction' => $entry->type,
                        ],
                        [
                            'action' => 'finance_entry',
                            'category' => $entry->category,
                            'tax_sphere' => $taxSphere ?: null,
                            'title_template' => $entry->title,
                            'created_by' => ($actor ?? request()->user())?->id,
                        ]
                    );
                }
            }

            $rawData = is_array($bankTransaction->raw_data) ? $bankTransaction->raw_data : [];
            if ($taxSphere !== '') {
                $rawData['tax_sphere'] = $taxSphere;
            }
            $rawData['finance_category'] = $entry->category;

            $update = [
                'status' => 'matched',
                'match_confidence' => 100,
                'match_reason' => 'Als Finanzbuchung ('.($entry->type === 'expense' ? 'Ausgabe' : 'Einnahme').($taxSphere ? ' · '.$taxSphere : '').') verbucht.',
                'raw_data' => $rawData,
            ];
            if (Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $update['finance_entry_id'] = $entry->id;
            }
            $bankTransaction->update($update);

            return $entry;
        });
    }

    public function settleSepaBatch(BankTransaction $bankTransaction, int $sepaBatchId, ?User $actor = null): array
    {
        return DB::transaction(function () use ($bankTransaction, $sepaBatchId, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if($bankTransaction->status === 'matched', 422, __('organization.club.bank_transaction_already_booked'));
            abort_if(! Schema::hasTable('sepa_batches') || ! Schema::hasTable('sepa_batch_items'), 503, 'SEPA-Sammler sind nicht verfügbar.');

            $batch = DB::table('sepa_batches')
                ->where('club_id', $bankTransaction->club_id)
                ->where('id', $sepaBatchId)
                ->first();
            abort_unless($batch, 404, 'SEPA-Sammler nicht gefunden.');

            $items = DB::table('sepa_batch_items')
                ->where('sepa_batch_id', $sepaBatchId)
                ->whereNotNull('invoice_id')
                ->get();
            abort_if($items->isEmpty(), 422, 'SEPA-Sammler enthält keine Rechnungen.');

            $allocations = $items->map(fn ($item) => [
                'invoice_id' => (int) $item->invoice_id,
                'amount' => (float) $item->amount,
            ])->all();

            $result = $this->allocateExistingTransaction($bankTransaction, $allocations, null, $actor);

            DB::table('sepa_batches')
                ->where('id', $sepaBatchId)
                ->update(['status' => 'settled', 'updated_at' => now()]);

            return $result;
        });
    }

    public function donationReceiptData(BankTransaction $bankTransaction): array
    {
        $club = $bankTransaction->club;
        $entry = $bankTransaction->financeEntry;

        return [
            'receipt_number' => 'SP-'.$club->id.'-'.$bankTransaction->id,
            'issued_at' => now()->toDateString(),
            'club_name' => $club->name,
            'club_city' => $club->city,
            'donor_name' => $bankTransaction->debtor_name ?: 'Spender/in',
            'amount' => abs((float) $bankTransaction->amount),
            'currency' => $bankTransaction->currency ?: 'EUR',
            'booking_date' => $bankTransaction->booking_date?->toDateString(),
            'purpose' => $bankTransaction->purpose ?: ($entry?->title ?? 'Spende'),
            'category' => $entry?->category ?? 'Spende',
        ];
    }

    public function bookChargeback(BankTransaction $bankTransaction, Invoice $invoice, float $feeAmount = 0.0, ?User $actor = null): array
    {
        return DB::transaction(function () use ($bankTransaction, $invoice, $feeAmount, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if($bankTransaction->status === 'matched', 422, __('organization.club.bank_transaction_already_booked'));
            abort_if((float) $bankTransaction->amount >= 0, 422, 'Rücklastschriften müssen einen negativen Betrag haben.');

            $invoice = Invoice::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            $invoice->update(['status' => 'overdue', 'paid_at' => null]);

            $feeEntry = null;
            if ($feeAmount > 0) {
                $feeEntry = ClubFinanceEntry::query()->create([
                    'club_id' => $bankTransaction->club_id,
                    'club_money_account_id' => $bankTransaction->club_money_account_id,
                    'type' => 'expense',
                    'category' => 'Bankgebühren / Rücklastschrift',
                    'title' => 'Rücklastschriftgebühr '.$invoice->number,
                    'amount' => number_format($feeAmount, 2, '.', ''),
                    'booked_at' => $bankTransaction->booking_date?->toDateString() ?? now()->toDateString(),
                    'notes' => $bankTransaction->purpose,
                    'created_by' => ($actor ?? request()->user())?->id,
                ]);
            }

            $rawData = is_array($bankTransaction->raw_data) ? $bankTransaction->raw_data : [];
            $rawData['chargeback'] = [
                'invoice_id' => $invoice->id,
                'fee_amount' => $feeAmount,
                'fee_entry_id' => $feeEntry?->id,
            ];

            $update = [
                'invoice_id' => $invoice->id,
                'status' => 'matched',
                'match_confidence' => 100,
                'match_reason' => 'SEPA-Rücklastschrift zu '.$invoice->number.' verbucht.',
                'raw_data' => $rawData,
            ];
            if ($feeEntry && Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $update['finance_entry_id'] = $feeEntry->id;
            }
            $bankTransaction->update($update);

            return ['transaction' => $bankTransaction->fresh(), 'invoice' => $invoice->fresh(), 'fee_entry' => $feeEntry];
        });
    }

    public function ignoreTransaction(BankTransaction $bankTransaction, ?string $reason = null, ?User $actor = null): BankTransaction
    {
        return DB::transaction(function () use ($bankTransaction, $reason, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if(
                $bankTransaction->status === 'matched' || $bankTransaction->payment_id !== null || $bankTransaction->finance_entry_id !== null,
                422,
                __('organization.club.bank_transaction_already_booked')
            );

            $rawData = is_array($bankTransaction->raw_data) ? $bankTransaction->raw_data : [];
            $rawData['ignored_by'] = ($actor ?? request()->user())?->id;
            $rawData['ignored_at'] = now()->toIso8601String();
            $rawData['ignored_reason'] = $reason ?: 'Nicht beitragsrelevant';

            $bankTransaction->update([
                'status' => 'ignored',
                'match_reason' => $reason ?: 'Als nicht beitragsrelevant ignoriert.',
                'raw_data' => $rawData,
            ]);

            return $bankTransaction->fresh();
        });
    }

    public function reverseTransaction(BankTransaction $bankTransaction, string $reason, ?User $actor = null): BankTransaction
    {
        return DB::transaction(function () use ($bankTransaction, $reason, $actor) {
            $bankTransaction = BankTransaction::query()
                ->where('club_id', $bankTransaction->club_id)
                ->with('businessYearPeriod')
                ->lockForUpdate()
                ->findOrFail($bankTransaction->id);

            abort_if(! in_array($bankTransaction->status, ['matched', 'ignored'], true), 422, 'Nur verbuchte oder ignorierte Umsätze können zurückgesetzt werden.');

            $period = $bankTransaction->businessYearPeriod;
            if ($period && ($period->status === 'closed' || $period->closed_at !== null)) {
                abort(422, 'Das zugehörige Geschäftsjahr ist bereits abgeschlossen. Eine Stornierung ist nicht mehr möglich.');
            }

            $rawData = is_array($bankTransaction->raw_data) ? $bankTransaction->raw_data : [];
            $paymentIds = collect($rawData['allocation_payment_ids'] ?? [])
                ->push($bankTransaction->payment_id)
                ->filter()
                ->unique()
                ->values();

            foreach ($paymentIds as $paymentId) {
                $payment = Payment::query()->lockForUpdate()->find($paymentId);
                if (! $payment) {
                    continue;
                }
                $invoice = $payment->invoice()->lockForUpdate()->first();
                $payment->delete();
                if ($invoice && $invoice->status === 'paid') {
                    $invoice->update(['status' => 'open', 'paid_at' => null]);
                }
            }

            if (Schema::hasColumn('bank_transactions', 'finance_entry_id') && $bankTransaction->finance_entry_id) {
                ClubFinanceEntry::query()
                    ->where('club_id', $bankTransaction->club_id)
                    ->where('id', $bankTransaction->finance_entry_id)
                    ->delete();
            }

            $reversals = is_array($rawData['reversals'] ?? null) ? $rawData['reversals'] : [];
            $reversals[] = [
                'reason' => $reason,
                'by' => ($actor ?? request()->user())?->id,
                'at' => now()->toIso8601String(),
            ];
            $rawData['reversals'] = $reversals;
            unset($rawData['allocations'], $rawData['allocation_payment_ids']);

            $update = [
                'payment_id' => null,
                'status' => 'unmatched',
                'match_confidence' => 0,
                'match_reason' => 'Storniert: '.$reason,
                'raw_data' => $rawData,
            ];
            if (Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $update['finance_entry_id'] = null;
            }
            $bankTransaction->update($update);

            return $bankTransaction->fresh();
        });
    }

    public function bulkConfirmSuggested(Club $club, int $minConfidence = 100, ?User $actor = null): array
    {
        $candidates = BankTransaction::query()
            ->where('club_id', $club->id)
            ->where('status', 'suggested')
            ->where('match_confidence', '>=', $minConfidence)
            ->whereNotNull('invoice_id')
            ->whereNull('payment_id')
            ->where('amount', '>', 0)
            ->get();

        $confirmed = 0;
        $skipped = 0;

        foreach ($candidates as $tx) {
            try {
                $this->allocateExistingTransaction($tx, [[
                    'invoice_id' => $tx->invoice_id,
                    'amount' => (float) $tx->amount,
                ]], null, $actor);
                $confirmed++;
            } catch (\Throwable) {
                $skipped++;
            }
        }

        return ['confirmed' => $confirmed, 'skipped' => $skipped];
    }

    public function recordMatchedPayment(Invoice $invoice, array $transaction): Payment
    {
        $payment = app(ClubInvoicePaymentService::class)->record($invoice, [
            'amount' => $transaction['amount'] ?? null,
            'method' => 'bank_import',
            'reference' => $transaction['purpose'] ?? null,
            'paid_at' => $transaction['booking_date'] ?? now(),
            'notes' => 'Automatisch per Bankabgleich zugeordnet.',
            'idempotency_key' => 'bank:'.($transaction['transaction_hash'] ?? hash('sha256', json_encode($transaction))).':invoice:'.$invoice->id,
        ], request()->user());

        if ($invoice->user_id) {
            AppNotification::send((int) $invoice->user_id, 'invoice.paid', [
                'title' => 'Zahlung eingegangen',
                'body' => 'Deine Zahlung für '.$invoice->number.' wurde per Bankabgleich erkannt.',
                'url' => route('auth.settings'),
                'invoice_id' => $invoice->id,
            ]);
        }

        return $payment;
    }

    public function previewAllocations(Club $club, array $transaction, ?array $manualAllocations = null): array
    {
        $amountCents = (int) round((float) ($transaction['amount'] ?? 0) * 100);
        if ($amountCents <= 0 || blank($transaction['booking_date'] ?? null)) {
            return [
                'status' => 'invalid',
                'confidence' => 0,
                'reason' => 'Ungueltiger Bankumsatz.',
                'allocations' => [],
                'allocated_cents' => 0,
                'unallocated_cents' => max(0, $amountCents),
                'overpaid_cents' => 0,
                'conflicts' => ['invalid_transaction'],
            ];
        }

        if ($manualAllocations !== null) {
            return $this->manualAllocationPreview($club, $transaction, $manualAllocations);
        }

        $invoices = Invoice::query()
            ->where('club_id', $club->id)
            ->whereIn('status', ['open', 'overdue'])
            ->whereNotNull('user_id')
            ->with('user:id,name,email')
            ->withSum('settledPayments', 'amount')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->outstandingCents() > 0)
            ->values();

        $purpose = strtoupper((string) ($transaction['purpose'] ?? ''));
        $referenced = $invoices
            ->filter(fn (Invoice $invoice) => str_contains($purpose, strtoupper($invoice->number)))
            ->values();

        if ($referenced->isEmpty()) {
            $single = $this->matchInvoice($club, $transaction);

            return [
                'status' => $single['status'],
                'confidence' => $single['confidence'],
                'reason' => $single['reason'],
                'allocations' => $single['invoice'] ? [[
                    'invoice' => $single['invoice'],
                    'amount_cents' => $amountCents,
                    'outstanding_cents' => $single['invoice']->outstandingCents(),
                    'overpaid_cents' => max(0, $amountCents - $single['invoice']->outstandingCents()),
                    'mode' => $amountCents >= $single['invoice']->outstandingCents() ? 'full' : 'partial',
                ]] : [],
                'allocated_cents' => $single['invoice'] ? $amountCents : 0,
                'unallocated_cents' => $single['invoice'] ? 0 : $amountCents,
                'overpaid_cents' => $single['invoice'] ? max(0, $amountCents - $single['invoice']->outstandingCents()) : 0,
                'conflicts' => $single['invoice'] ? [] : ['no_unique_invoice'],
            ];
        }

        $remaining = $amountCents;
        $allocations = [];
        $overpaid = 0;

        foreach ($referenced as $index => $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $outstanding = $invoice->outstandingCents();
            $isLast = $index === $referenced->count() - 1;
            $amount = $isLast ? $remaining : min($remaining, $outstanding);
            $remaining -= $amount;
            $over = max(0, $amount - $outstanding);
            $overpaid += $over;
            $allocations[] = [
                'invoice' => $invoice,
                'amount_cents' => $amount,
                'outstanding_cents' => $outstanding,
                'overpaid_cents' => $over,
                'mode' => $amount >= $outstanding ? ($over > 0 ? 'overpayment' : 'full') : 'partial',
            ];
        }

        $conflicts = [];
        if ($remaining > 0) {
            $conflicts[] = 'unallocated_amount';
        }

        return [
            'status' => $conflicts === [] ? 'matched' : 'suggested',
            'confidence' => $conflicts === [] ? 100 : 85,
            'reason' => $referenced->count() > 1 ? 'Sammelzahlung anhand mehrerer Rechnungsnummern erkannt.' : 'Rechnungsnummer erkannt.',
            'allocations' => $allocations,
            'allocated_cents' => array_sum(array_column($allocations, 'amount_cents')),
            'unallocated_cents' => $remaining,
            'overpaid_cents' => $overpaid,
            'conflicts' => $conflicts,
        ];
    }

    public function recordTransactionAllocations(Club $club, array $transaction, ?array $manualAllocations = null): array
    {
        return DB::transaction(function () use ($club, $transaction, $manualAllocations) {
            $existing = BankTransaction::query()
                ->where('club_id', $club->id)
                ->where('transaction_hash', $transaction['transaction_hash'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return ['transaction' => $existing, 'payments' => [], 'duplicate' => true, 'preview' => null];
            }

            $preview = $this->previewAllocations($club, $transaction, $manualAllocations);
            if ($preview['allocations'] === [] || $preview['conflicts'] !== []) {
                $bankTransaction = BankTransaction::query()->create($this->bankTransactionAttributes($club, $transaction, null, null, 'unmatched', $preview));

                return ['transaction' => $bankTransaction, 'payments' => [], 'duplicate' => false, 'preview' => $preview];
            }

            $bankTransaction = BankTransaction::query()->create($this->bankTransactionAttributes($club, $transaction, $preview['allocations'][0]['invoice'], null, 'matched', $preview));
            $payments = [];

            foreach ($preview['allocations'] as $allocation) {
                /** @var Invoice $lockedInvoice */
                $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($allocation['invoice']->id);
                abort_unless((int) $lockedInvoice->club_id === (int) $club->id, 422, 'Die Zuordnung enthaelt eine fremde Rechnung.');
                abort_if($lockedInvoice->status === 'cancelled', 422, __('organization.club.cancelled_invoice_payment_forbidden'));
                $payments[] = app(ClubInvoicePaymentService::class)->record($lockedInvoice, [
                    'amount' => number_format($allocation['amount_cents'] / 100, 2, '.', ''),
                    'method' => 'bank_import',
                    'reference' => $transaction['purpose'] ?? null,
                    'paid_at' => $transaction['booking_date'] ?? now(),
                    'notes' => 'Per Sammelzahlung/Bankabgleich zugeordnet.',
                    'source' => 'bank_transaction_allocation',
                ], request()->user(), $allocation['overpaid_cents'] > 0);
            }

            $firstPayment = $payments[0] ?? null;
            $bankTransaction->update([
                'payment_id' => $firstPayment?->id,
                'raw_data' => [
                    ...($bankTransaction->raw_data ?? []),
                    'allocation_payment_ids' => collect($payments)->pluck('id')->all(),
                ],
            ]);

            return ['transaction' => $bankTransaction->fresh(), 'payments' => $payments, 'duplicate' => false, 'preview' => $preview];
        });
    }

    private function manualAllocationPreview(Club $club, array $transaction, array $manualAllocations): array
    {
        $amountCents = (int) round((float) ($transaction['amount'] ?? 0) * 100);
        $invoiceIds = collect($manualAllocations)->pluck('invoice_id')->filter()->map(fn ($id) => (int) $id)->all();
        $invoices = Invoice::query()
            ->where('club_id', $club->id)
            ->whereIn('id', $invoiceIds)
            ->withSum('settledPayments', 'amount')
            ->get()
            ->keyBy('id');
        $allocations = [];
        $conflicts = [];

        foreach ($manualAllocations as $allocation) {
            $invoice = $invoices->get((int) ($allocation['invoice_id'] ?? 0));
            $cents = (int) round((float) ($allocation['amount'] ?? 0) * 100);
            if (! $invoice || $cents <= 0 || in_array($invoice->status, ['paid', 'cancelled'], true)) {
                $conflicts[] = 'invalid_manual_allocation';
                continue;
            }
            $outstanding = $invoice->outstandingCents();
            $allocations[] = [
                'invoice' => $invoice,
                'amount_cents' => $cents,
                'outstanding_cents' => $outstanding,
                'overpaid_cents' => max(0, $cents - $outstanding),
                'mode' => $cents >= $outstanding ? ($cents > $outstanding ? 'overpayment' : 'full') : 'partial',
            ];
        }

        $allocated = array_sum(array_column($allocations, 'amount_cents'));
        if ($allocated !== $amountCents) {
            $conflicts[] = 'allocation_total_mismatch';
        }

        return [
            'status' => $conflicts === [] ? 'matched' : 'conflict',
            'confidence' => $conflicts === [] ? 100 : 0,
            'reason' => $conflicts === [] ? 'Manuelle Zuordnung bestätigt.' : 'Manuelle Zuordnung enthält Konflikte.',
            'allocations' => $allocations,
            'allocated_cents' => $allocated,
            'unallocated_cents' => max(0, $amountCents - $allocated),
            'overpaid_cents' => array_sum(array_column($allocations, 'overpaid_cents')),
            'conflicts' => array_values(array_unique($conflicts)),
        ];
    }

    private function bankTransactionAttributes(Club $club, array $transaction, ?Invoice $invoice, ?Payment $payment, string $status, array $preview): array
    {
        return [
            'club_id' => $club->id,
            'invoice_id' => $invoice?->id,
            'payment_id' => $payment?->id,
            'imported_by' => request()->user()?->id,
            'transaction_hash' => $transaction['transaction_hash'],
            'booking_date' => $transaction['booking_date'],
            'amount' => $transaction['amount'],
            'currency' => $transaction['currency'] ?? 'EUR',
            'debtor_name' => $transaction['debtor_name'] ?? null,
            'debtor_iban' => $transaction['debtor_iban'] ?? null,
            'purpose' => $transaction['purpose'] ?? null,
            'status' => $status,
            'match_confidence' => $preview['confidence'],
            'match_reason' => $preview['reason'],
            'raw_data' => [
                'source' => $transaction['raw_data'] ?? [],
                'allocations' => collect($preview['allocations'])->map(fn (array $allocation) => [
                    'invoice_id' => $allocation['invoice']->id,
                    'amount_cents' => $allocation['amount_cents'],
                    'mode' => $allocation['mode'],
                ])->values()->all(),
                'conflicts' => $preview['conflicts'],
            ],
        ];
    }

    private function nameLooksSimilar(?string $expected, ?string $actual): bool
    {
        $expected = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $expected));
        $actual = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $actual));

        return $expected !== '' && $actual !== '' && (str_contains($actual, $expected) || str_contains($expected, $actual));
    }
}
