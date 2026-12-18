<?php

namespace App\Services;

class ClubReceiptExtractionService
{
    /**
     * Extract structured receipt fields from OCR/PDF text with fallback to filename heuristics.
     *
     * @param  array<int, array{amount_cents: int, receipt_date: ?string, file_hash: ?string}>  $existingReceipts
     */
    public function analyze(string $contentText, string $filename = '', ?string $fileHash = null, array $existingReceipts = []): array
    {
        $source = trim($contentText) !== '' ? 'ocr_text' : 'filename_fallback';
        $text = trim($contentText) !== '' ? $contentText : $filename;

        $amountCents = $this->extractAmountCents($text);
        $receiptDate = $this->extractDate($text);
        $vatRate = $this->extractVatRate($text);
        $vendor = $this->extractVendor($contentText);

        $confidence = [
            'amount' => $amountCents !== null ? ($source === 'ocr_text' ? 0.92 : 0.65) : 0.0,
            'date' => $receiptDate !== null ? ($source === 'ocr_text' ? 0.90 : 0.60) : 0.0,
            'vendor' => $vendor !== null ? 0.80 : 0.0,
            'vat_rate' => $vatRate !== null ? 0.85 : 0.0,
        ];

        $isDuplicate = false;
        $duplicateReason = null;
        foreach ($existingReceipts as $existing) {
            if ($fileHash !== null && ($existing['file_hash'] ?? null) === $fileHash) {
                $isDuplicate = true;
                $duplicateReason = 'identical_file_hash';
                break;
            }
            if (
                $amountCents !== null
                && $receiptDate !== null
                && (int) ($existing['amount_cents'] ?? -1) === $amountCents
                && ($existing['receipt_date'] ?? null) === $receiptDate
            ) {
                $isDuplicate = true;
                $duplicateReason = 'matching_amount_and_date';
                break;
            }
        }

        return [
            'source' => $source,
            'amount_cents' => $amountCents,
            'receipt_date' => $receiptDate,
            'vendor' => $vendor,
            'vat_rate' => $vatRate,
            'confidence' => $confidence,
            'duplicate' => [
                'detected' => $isDuplicate,
                'reason' => $duplicateReason,
            ],
        ];
    }

    private function extractAmountCents(string $text): ?int
    {
        if (preg_match('/(?:summe|gesamt|betrag|total|eur|€)\s*[:=]?\s*(\d{1,6}[.,]\d{2})/iu', $text, $m)) {
            return $this->toCents($m[1]);
        }

        if (preg_match('/(\d{1,6}[.,]\d{2})\s*(?:€|eur)/iu', $text, $m)) {
            return $this->toCents($m[1]);
        }

        if (preg_match('/(\d{1,6}[.,]\d{2})/u', $text, $m)) {
            return $this->toCents($m[1]);
        }

        return null;
    }

    private function extractDate(string $text): ?string
    {
        if (preg_match('/\b(20\d{2})-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])\b/', $text, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        if (preg_match('/\b(0[1-9]|[12]\d|3[01])\.(0[1-9]|1[0-2])\.(20\d{2})\b/', $text, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }

    private function extractVatRate(string $text): ?float
    {
        if (preg_match('/\b(19|7|0)(?:[.,]0)?\s*%\s*(?:mwst|ust|vat)?/iu', $text, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    private function extractVendor(string $contentText): ?string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $contentText) ?: [])));
        foreach ($lines as $line) {
            if (mb_strlen($line) >= 3 && ! preg_match('/^(rechnung|beleg|quittung|datum|summe)/iu', $line)) {
                return mb_substr($line, 0, 80);
            }
        }

        return null;
    }

    private function toCents(string $raw): int
    {
        $normalized = str_replace(',', '.', $raw);

        return (int) round(((float) $normalized) * 100);
    }
}
