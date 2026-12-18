<?php

namespace App\Services;

class ClubSepaDryRunService
{
    /**
     * Analyze candidate invoices before SEPA XML generation or dunning run.
     *
     * @param  array<int, array{
     *     invoice_id: int,
     *     invoice_number?: string,
     *     member_name?: string,
     *     amount_cents: int,
     *     paid_amount_cents?: int,
     *     has_mandate?: bool,
     *     iban?: ?string,
     *     member_terminated?: bool,
     *     excluded?: bool
     * }>  $candidates
     */
    public function evaluate(array $candidates): array
    {
        $ready = [];
        $conflicts = [
            'missing_mandate' => [],
            'invalid_iban' => [],
            'partial_payment_open' => [],
            'member_terminated' => [],
            'excluded' => [],
        ];

        $readyTotalCents = 0;

        foreach ($candidates as $item) {
            $amount = max(0, (int) ($item['amount_cents'] ?? 0));
            $paid = max(0, (int) ($item['paid_amount_cents'] ?? 0));
            $remaining = max(0, $amount - $paid);

            $entry = [
                'invoice_id' => (int) ($item['invoice_id'] ?? 0),
                'invoice_number' => (string) ($item['invoice_number'] ?? ''),
                'member_name' => (string) ($item['member_name'] ?? ''),
                'remaining_cents' => $remaining,
            ];

            if (! empty($item['excluded'])) {
                $conflicts['excluded'][] = $entry + ['hint' => 'Manuell vom Lauf ausgeschlossen.'];

                continue;
            }

            if (! empty($item['member_terminated'])) {
                $conflicts['member_terminated'][] = $entry + ['hint' => 'Mitgliedschaft beendet – bitte manuell prüfen.'];

                continue;
            }

            if (empty($item['has_mandate'])) {
                $conflicts['missing_mandate'][] = $entry + ['hint' => 'SEPA-Mandat anfordern oder Rechnung aus dem Lauf entfernen.'];

                continue;
            }

            if (! $this->isPlausibleIban((string) ($item['iban'] ?? ''))) {
                $conflicts['invalid_iban'][] = $entry + ['hint' => 'IBAN korrigieren, bevor die SEPA-XML erstellt wird.'];

                continue;
            }

            if ($paid > 0 && $remaining > 0) {
                $conflicts['partial_payment_open'][] = $entry + ['hint' => 'Teilzahlung vorhanden – nur Restbetrag einziehen.'];
            }

            $ready[] = $entry;
            $readyTotalCents += $remaining;
        }

        $blockingCount = count($conflicts['missing_mandate'])
            + count($conflicts['invalid_iban'])
            + count($conflicts['member_terminated']);

        $trafficLight = $blockingCount > 0
            ? 'red'
            : (count($conflicts['partial_payment_open']) > 0 ? 'yellow' : 'green');

        return [
            'traffic_light' => $trafficLight,
            'can_proceed_without_exclusions' => $blockingCount === 0,
            'ready_count' => count($ready),
            'ready_total_cents' => $readyTotalCents,
            'blocking_conflicts_count' => $blockingCount,
            'conflicts' => $conflicts,
            'ready' => $ready,
        ];
    }

    private function isPlausibleIban(string $iban): bool
    {
        $normalized = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');

        return (bool) preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $normalized);
    }
}
