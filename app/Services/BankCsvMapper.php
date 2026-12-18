<?php

namespace App\Services;

use App\Support\ClubMembershipInput;
use Illuminate\Validation\ValidationException;

class BankCsvMapper
{
    private const ALIASES = [
        'date' => ['datum', 'date', 'booking_date', 'bookingdate', 'buchungsdatum', 'buchungstag', 'umsatzdatum', 'transaction_date', 'value_date', 'valuta'],
        'amount' => ['betrag', 'amount', 'amount_eur', 'betrag_eur', 'umsatz', 'wert', 'credit', 'gutschrift', 'credit_amount', 'eingang', 'einnahme'],
        'purpose' => ['verwendungszweck', 'purpose', 'referenz', 'reference', 'payment_reference', 'paymentreference', 'buchungstext', 'beschreibung', 'description', 'memo', 'mitteilung'],
        'debtor_name' => ['auftraggeber', 'zahler', 'name', 'debtor_name', 'partner_name', 'partner', 'payee', 'counterparty', 'gegenpartei', 'beguenstigter', 'zahlungspflichtiger'],
        'debtor_iban' => ['iban', 'debtor_iban', 'partner_iban', 'counterparty_iban', 'konto', 'gegenkonto', 'kontonummer_iban'],
        'currency' => ['waehrung', 'currency', 'currency_code'],
    ];

    public function decodeMapping(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $mapping = json_decode($json, true);
        if (! is_array($mapping) || ($mapping !== [] && array_is_list($mapping))) {
            throw ValidationException::withMessages(['mapping' => 'Ungültige Spaltenzuordnung.']);
        }

        return $mapping;
    }

    /** @return array{format: string, columns: array<int, string>, mapping: array<string, int>, needs_mapping: bool, rows: array<int, array<string, mixed>>} */
    public function inspect(string $path, array $requestedMapping = [], array $savedMapping = []): array
    {
        $rawContent = @file_get_contents($path);
        if ($rawContent === false || trim($rawContent) === '') {
            return ['format' => 'csv', 'columns' => [], 'mapping' => [], 'needs_mapping' => true, 'rows' => []];
        }

        $content = $this->normalizeEncoding($rawContent);
        $trimmed = ltrim($content);

        if ($this->looksLikeCamt053($trimmed)) {
            return $this->parseCamt053($trimmed);
        }

        if ($this->looksLikeMt940($trimmed)) {
            return $this->parseMt940($trimmed);
        }

        return $this->parseCsv($content, $requestedMapping, $savedMapping);
    }

    private function normalizeEncoding(string $content): string
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', 'Windows-1252, ISO-8859-1');
            if (is_string($converted) && $converted !== '') {
                $content = $converted;
            }
        }

        return str_replace(["\r\n", "\r"], "\n", $content);
    }

    private function looksLikeCamt053(string $content): bool
    {
        return str_starts_with($content, '<')
            && (str_contains($content, 'camt.053') || str_contains($content, '<BkToCstmrStmt') || str_contains($content, '<Ntry>'));
    }

    private function looksLikeMt940(string $content): bool
    {
        return (bool) preg_match('/^:20:/m', $content) && (bool) preg_match('/^:61:/m', $content);
    }

    private function parseCamt053(string $xmlContent): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlContent);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $xml) {
            return ['format' => 'camt053', 'columns' => [], 'mapping' => [], 'needs_mapping' => true, 'rows' => []];
        }

        $rows = [];
        $entries = $xml->xpath('//*[local-name()="Ntry"]') ?: [];

        foreach ($entries as $entry) {
            $amtNodes = $entry->xpath('./*[local-name()="Amt"]') ?: [];
            $amtNode = $amtNodes[0] ?? null;
            if (! $amtNode) {
                continue;
            }

            $rawAmount = trim((string) $amtNode);
            $currency = strtoupper(trim((string) ($amtNode['Ccy'] ?? 'EUR'))) ?: 'EUR';
            $cdtDbt = strtoupper(trim((string) (($entry->xpath('./*[local-name()="CdtDbtInd"]') ?: [])[0] ?? 'CRDT')));
            $signedAmount = ($cdtDbt === 'DBIT' ? '-' : '').ltrim($rawAmount, '+-');

            $bookingDate = trim((string) (($entry->xpath('./*[local-name()="BookgDt"]/*[local-name()="Dt" or local-name()="DtTm"]') ?: [])[0] ?? ''));
            if ($bookingDate === '') {
                $bookingDate = trim((string) (($entry->xpath('./*[local-name()="ValDt"]/*[local-name()="Dt" or local-name()="DtTm"]') ?: [])[0] ?? ''));
            }
            if (strlen($bookingDate) > 10) {
                $bookingDate = substr($bookingDate, 0, 10);
            }

            $txDetails = $entry->xpath('./*[local-name()="NtryDtls"]/*[local-name()="TxDtls"]') ?: [];
            if ($txDetails === []) {
                $txDetails = [$entry];
            }

            foreach ($txDetails as $tx) {
                $partyTag = $cdtDbt === 'DBIT' ? 'Cdtr' : 'Dbtr';
                $acctTag = $cdtDbt === 'DBIT' ? 'CdtrAcct' : 'DbtrAcct';

                $name = trim((string) (($tx->xpath('.//*[local-name()="RltdPties"]/*[local-name()="'.$partyTag.'"]/*[local-name()="Nm"]') ?: [])[0] ?? ''));
                if ($name === '') {
                    $name = trim((string) (($tx->xpath('.//*[local-name()="RltdPties"]/*/*[local-name()="Nm"]') ?: [])[0] ?? ''));
                }

                $iban = trim((string) (($tx->xpath('.//*[local-name()="RltdPties"]/*[local-name()="'.$acctTag.'"]/*[local-name()="Id"]/*[local-name()="IBAN"]') ?: [])[0] ?? ''));
                if ($iban === '') {
                    $iban = trim((string) (($tx->xpath('.//*[local-name()="RltdPties"]/*/*[local-name()="Id"]/*[local-name()="IBAN"]') ?: [])[0] ?? ''));
                }

                $ustrdNodes = $tx->xpath('.//*[local-name()="RmtInf"]/*[local-name()="Ustrd"]') ?: [];
                $purposeParts = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $ustrdNodes)));
                $purpose = implode(' ', $purposeParts);

                if ($purpose === '') {
                    $purpose = trim((string) (($entry->xpath('./*[local-name()="AddtlNtryInf"]') ?: [])[0] ?? ''));
                }

                $txAmtNode = ($tx->xpath('./*[local-name()="Amt"]') ?: [])[0] ?? null;
                $rowAmount = $txAmtNode
                    ? (($cdtDbt === 'DBIT' ? '-' : '').ltrim(trim((string) $txAmtNode), '+-'))
                    : $signedAmount;

                $rows[] = [
                    'booking_date' => $bookingDate,
                    'amount' => $rowAmount,
                    'currency' => $currency,
                    'debtor_name' => $name,
                    'debtor_iban' => $iban,
                    'purpose' => $purpose,
                ];
            }
        }

        $closingBalance = null;
        $balNodes = $xml->xpath('//*[local-name()="Stmt"]/*[local-name()="Bal"]') ?: [];
        foreach ($balNodes as $bal) {
            $code = strtoupper(trim((string) (($bal->xpath('./*[local-name()="Tp"]/*[local-name()="CdOrPrtry"]/*[local-name()="Cd"]') ?: [])[0] ?? '')));
            if ($code === 'CLBD' || $closingBalance === null) {
                $balAmt = ($bal->xpath('./*[local-name()="Amt"]') ?: [])[0] ?? null;
                if ($balAmt) {
                    $ind = strtoupper(trim((string) (($bal->xpath('./*[local-name()="CdtDbtInd"]') ?: [])[0] ?? 'CRDT')));
                    $val = (float) str_replace(',', '.', trim((string) $balAmt));
                    $closingBalance = [
                        'amount' => $ind === 'DBIT' ? -$val : $val,
                        'currency' => strtoupper(trim((string) ($balAmt['Ccy'] ?? 'EUR'))) ?: 'EUR',
                        'date' => trim((string) (($bal->xpath('./*[local-name()="Dt"]/*[local-name()="Dt" or local-name()="DtTm"]') ?: [])[0] ?? '')) ?: null,
                    ];
                }
            }
        }

        return [
            'format' => 'camt053',
            'columns' => [],
            'mapping' => [],
            'needs_mapping' => false,
            'rows' => $rows,
            'statement_balance' => $closingBalance,
        ];
    }

    private function parseMt940(string $content): array
    {
        $lines = explode("\n", $content);
        $blocks = [];
        $current = null;

        foreach ($lines as $line) {
            if (preg_match('/^:61:(.*)$/', $line, $m)) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['61' => trim($m[1]), '86' => ''];
            } elseif ($current !== null && preg_match('/^:86:(.*)$/', $line, $m)) {
                $current['86'] = trim($m[1]);
            } elseif ($current !== null && preg_match('/^:[0-9]{2}[A-Z]?:/', $line)) {
                $blocks[] = $current;
                $current = null;
            } elseif ($current !== null && $current['86'] !== '') {
                $current['86'] .= trim($line);
            }
        }
        if ($current !== null) {
            $blocks[] = $current;
        }

        $currency = 'EUR';
        if (preg_match('/^:60[FM]:[CD]\d{6}([A-Z]{3})/m', $content, $cm)) {
            $currency = $cm[1];
        }

        $rows = [];
        foreach ($blocks as $block) {
            if (! preg_match('/^(\d{6})(\d{4})?(R?[CD])[A-Z]?([0-9,]+)/', $block['61'], $m)) {
                continue;
            }

            $yy = (int) substr($m[1], 0, 2);
            $mm = substr($m[1], 2, 2);
            $dd = substr($m[1], 4, 2);
            $year = $yy >= 70 ? 1900 + $yy : 2000 + $yy;
            $bookingDate = sprintf('%04d-%s-%s', $year, $mm, $dd);

            $indicator = $m[3];
            $isDebit = str_ends_with($indicator, 'D');
            $amountStr = str_replace(',', '.', $m[4]);
            $signedAmount = ($isDebit ? '-' : '').$amountStr;

            $info = $block['86'];
            $purpose = '';
            $name = '';
            $iban = '';

            if (preg_match('/\?\d{2}/', $info)) {
                preg_match_all('/\?(\d{2})([^?]*)/', $info, $subMatches, PREG_SET_ORDER);
                $purposeParts = [];
                $nameParts = [];
                foreach ($subMatches as $sub) {
                    $code = (int) $sub[1];
                    $val = trim($sub[2]);
                    if ($val === '') {
                        continue;
                    }
                    if ($code >= 20 && $code <= 29) {
                        $purposeParts[] = $val;
                    } elseif ($code === 31) {
                        $iban = $val;
                    } elseif ($code === 32 || $code === 33) {
                        $nameParts[] = $val;
                    }
                }
                $purpose = trim(implode(' ', $purposeParts));
                $name = trim(implode(' ', $nameParts));
            } else {
                $purpose = trim($info);
            }

            $rows[] = [
                'booking_date' => $bookingDate,
                'amount' => $signedAmount,
                'currency' => $currency,
                'debtor_name' => $name,
                'debtor_iban' => $iban,
                'purpose' => $purpose,
            ];
        }

        $closingBalance = null;
        if (preg_match('/^:62[FM]:([CD])(\d{6})([A-Z]{3})([0-9,]+)/m', $content, $bm)) {
            $yy = (int) substr($bm[2], 0, 2);
            $val = (float) str_replace(',', '.', $bm[4]);
            $closingBalance = [
                'amount' => $bm[1] === 'D' ? -$val : $val,
                'currency' => $bm[3],
                'date' => sprintf('%04d-%s-%s', $yy >= 70 ? 1900 + $yy : 2000 + $yy, substr($bm[2], 2, 2), substr($bm[2], 4, 2)),
            ];
        }

        return [
            'format' => 'mt940',
            'columns' => [],
            'mapping' => [],
            'needs_mapping' => false,
            'rows' => $rows,
            'statement_balance' => $closingBalance,
        ];
    }

    private function parseCsv(string $content, array $requestedMapping = [], array $savedMapping = []): array
    {
        $lines = array_values(array_filter(explode("\n", $content), fn ($line) => trim($line) !== ''));
        if ($lines === []) {
            return ['format' => 'csv', 'columns' => [], 'mapping' => [], 'needs_mapping' => true, 'rows' => []];
        }

        $sampleLines = array_slice($lines, 0, 20);
        $delimiter = collect([',', ';', "\t"])
            ->sortByDesc(function (string $candidate) use ($sampleLines) {
                $counts = array_map(fn (string $line) => count(str_getcsv($line, $candidate, '"', '')), $sampleLines);

                return max($counts ?: [0]);
            })
            ->first() ?: ';';

        $table = [];
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        while (($values = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($values !== [null]) {
                $table[] = $values;
            }
        }
        fclose($stream);

        $headerIndex = null;
        $columns = [];
        $suggested = [];
        foreach ($table as $index => $values) {
            $candidate = array_map(fn ($value) => $this->key($value), $values);
            $candidateMapping = $this->suggestedMapping($candidate);
            if (isset($candidateMapping['amount'])) {
                $headerIndex = $index;
                $columns = $candidate;
                $suggested = $candidateMapping;
                break;
            }
        }

        if ($headerIndex === null) {
            foreach ($table as $index => $values) {
                $candidate = array_map(fn ($value) => $this->key($value), $values);
                if (count(array_filter($candidate)) >= 2) {
                    $headerIndex = $index;
                    $columns = $candidate;
                    $suggested = $this->suggestedMapping($candidate);
                    break;
                }
            }
        }

        if ($headerIndex === null) {
            return ['format' => 'csv', 'columns' => [], 'mapping' => [], 'needs_mapping' => true, 'rows' => []];
        }

        $effectiveMapping = $requestedMapping;
        if ($effectiveMapping === [] && $savedMapping !== []) {
            $validSaved = [];
            foreach ($savedMapping as $field => $index) {
                if (array_key_exists($field, self::ALIASES)
                    && filter_var($index, FILTER_VALIDATE_INT) !== false
                    && (int) $index >= 0
                    && (int) $index < count($columns)) {
                    $validSaved[$field] = (int) $index;
                }
            }
            if (isset($validSaved['date'], $validSaved['amount']) && $validSaved['date'] !== $validSaved['amount']) {
                $effectiveMapping = $validSaved;
            }
        }

        foreach ($effectiveMapping as $field => $index) {
            if (! array_key_exists($field, self::ALIASES) || filter_var($index, FILTER_VALIDATE_INT) === false
                || (int) $index < 0 || (int) $index >= count($columns)) {
                throw ValidationException::withMessages(['mapping' => 'Ungültige Spaltenzuordnung.']);
            }
            $suggested[$field] = (int) $index;
        }

        if (isset($suggested['date'], $suggested['amount']) && $suggested['date'] === $suggested['amount']) {
            throw ValidationException::withMessages(['mapping' => 'Datum und Betrag müssen verschiedenen Spalten zugeordnet sein.']);
        }

        $needsMapping = ! isset($suggested['date'], $suggested['amount'])
            || ($effectiveMapping === [] && count($columns) > 2
                && ! isset($suggested['purpose']) && ! isset($suggested['debtor_name']));
        $rows = [];
        if (! $needsMapping) {
            foreach (array_slice($table, $headerIndex + 1) as $values) {
                $row = [];
                foreach ($columns as $index => $header) {
                    if ($header !== '') {
                        $row[$header] = $values[$index] ?? null;
                    }
                }
                if (! array_filter($row, fn ($value) => filled($value))) {
                    continue;
                }
                foreach ($suggested as $field => $index) {
                    $row[match ($field) {
                        'date' => 'booking_date',
                        'amount' => 'amount',
                        'purpose' => 'purpose',
                        'debtor_name' => 'debtor_name',
                        'debtor_iban' => 'debtor_iban',
                        'currency' => 'currency',
                    }] = $values[$index] ?? null;
                }
                $rows[] = $row;
            }
        }

        return [
            'format' => 'csv',
            'columns' => array_map(
                fn ($value) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value)),
                $table[$headerIndex],
            ),
            'mapping' => $suggested,
            'needs_mapping' => $needsMapping,
            'rows' => $rows,
            'statement_balance' => null,
        ];
    }

    private function key(mixed $value): string
    {
        return ClubMembershipInput::normalizeKey(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value));
    }

    private function suggestedMapping(array $columns): array
    {
        $mapping = [];
        foreach ($columns as $index => $column) {
            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($mapping[$field]) && in_array($column, $aliases, true)) {
                    $mapping[$field] = $index;
                }
            }
        }

        return $mapping;
    }
}
