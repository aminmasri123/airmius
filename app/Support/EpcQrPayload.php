<?php

namespace App\Support;

class EpcQrPayload
{
    /**
     * Build a standard EPC069-12 (SEPA Credit Transfer / GiroCode) payload.
     * Returns null if required fields (IBAN, holder, positive EUR amount) are missing.
     */
    public static function make(
        ?string $accountHolder,
        ?string $iban,
        ?string $bic,
        int $amountCents,
        string $currency = 'EUR',
        ?string $reference = null,
    ): ?string {
        $cleanHolder = trim((string) $accountHolder);
        $cleanIban = strtoupper(preg_replace('/\s+/', '', (string) $iban) ?? '');
        $cleanBic = strtoupper(preg_replace('/\s+/', '', (string) $bic) ?? '');
        $cleanCurrency = strtoupper(trim($currency));

        if ($cleanHolder === '' || $cleanIban === '' || $amountCents <= 0 || $cleanCurrency !== 'EUR') {
            return null;
        }

        $amountFormatted = 'EUR'.number_format($amountCents / 100, 2, '.', '');
        $cleanReference = mb_substr(trim((string) $reference), 0, 140);

        return implode("\n", [
            'BCD',
            '002',
            '1',
            'SCT',
            $cleanBic,
            mb_substr($cleanHolder, 0, 70),
            $cleanIban,
            $amountFormatted,
            '',
            '',
            $cleanReference,
            '',
        ]);
    }
}
