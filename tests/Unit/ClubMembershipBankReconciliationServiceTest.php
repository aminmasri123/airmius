<?php

namespace Tests\Unit;

use App\Services\ClubMembershipBankReconciliationService;
use PHPUnit\Framework\TestCase;

class ClubMembershipBankReconciliationServiceTest extends TestCase
{
    public function test_bank_transaction_rows_are_read_and_normalized(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'airmius-bank-test-');
        file_put_contents($path, implode("\n", [
            'Datum;Betrag;Waehrung;Auftraggeber;IBAN;Verwendungszweck',
            '2026-06-03;1.234,56;EUR;Mira Muster;DE89 3704 0044 0532 0130 00;AIR-42-0001 Mitgliedsbeitrag',
        ]));

        try {
            $service = new ClubMembershipBankReconciliationService();
            $rows = $service->readRows($path);

            $this->assertCount(1, $rows);

            $transaction = $service->transactionFromRow($rows[0]);

            $this->assertSame('2026-06-03', $transaction['booking_date']);
            $this->assertSame(1234.56, $transaction['amount']);
            $this->assertSame('EUR', $transaction['currency']);
            $this->assertSame('Mira Muster', $transaction['debtor_name']);
            $this->assertSame('DE89370400440532013000', $transaction['debtor_iban']);
            $this->assertSame('AIR-42-0001 Mitgliedsbeitrag', $transaction['purpose']);
            $this->assertNotEmpty($transaction['transaction_hash']);
        } finally {
            @unlink($path);
        }
    }

    public function test_csv_with_metadata_headers_and_windows1252_umlauts_is_parsed(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'airmius-bank-win1252-');
        $raw = implode("\r\n", [
            'Sparkasse Umsatzexport',
            'Konto: DE89370400440532013000',
            '',
            'Buchungstag;Betrag;Waehrung;Auftraggeber;IBAN;Verwendungszweck',
            '2026-06-05;45,00;EUR;Jürgen Müller;DE89 3704 0044 0532 0130 00;Beitrag Frühjahr',
        ]);
        file_put_contents($path, mb_convert_encoding($raw, 'Windows-1252', 'UTF-8'));

        try {
            $parsed = (new \App\Services\BankCsvMapper())->inspect($path);
            $this->assertSame('csv', $parsed['format']);
            $this->assertFalse($parsed['needs_mapping']);
            $this->assertCount(1, $parsed['rows']);

            $tx = (new ClubMembershipBankReconciliationService())->transactionFromRow($parsed['rows'][0]);
            $this->assertSame('Jürgen Müller', $tx['debtor_name']);
            $this->assertSame('Beitrag Frühjahr', $tx['purpose']);
            $this->assertSame(45.0, $tx['amount']);
        } finally {
            @unlink($path);
        }
    }

    public function test_camt053_xml_parses_credit_and_debit_entries(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'airmius-bank-camt-');
        file_put_contents($path, <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02">
  <BkToCstmrStmt>
    <Stmt>
      <Ntry>
        <Amt Ccy="EUR">24.50</Amt>
        <CdtDbtInd>CRDT</CdtDbtInd>
        <BookgDt><Dt>2026-07-01</Dt></BookgDt>
        <NtryDtls>
          <TxDtls>
            <RltdPties>
              <Dbtr><Nm>Anna Sportler</Nm></Dbtr>
              <DbtrAcct><Id><IBAN>DE89370400440532013000</IBAN></Id></DbtrAcct>
            </RltdPties>
            <RmtInf><Ustrd>INV-2026-001 Monatsbeitrag</Ustrd></RmtInf>
          </TxDtls>
        </NtryDtls>
      </Ntry>
      <Ntry>
        <Amt Ccy="EUR">120.00</Amt>
        <CdtDbtInd>DBIT</CdtDbtInd>
        <BookgDt><Dt>2026-07-02</Dt></BookgDt>
        <NtryDtls>
          <TxDtls>
            <RltdPties>
              <Cdtr><Nm>Stadtwerke Halle</Nm></Cdtr>
            </RltdPties>
            <RmtInf><Ustrd>Hallenmiete Juli</Ustrd></RmtInf>
          </TxDtls>
        </NtryDtls>
      </Ntry>
    </Stmt>
  </BkToCstmrStmt>
</Document>
XML);

        try {
            $parsed = (new \App\Services\BankCsvMapper())->inspect($path);
            $this->assertSame('camt053', $parsed['format']);
            $this->assertFalse($parsed['needs_mapping']);
            $this->assertCount(2, $parsed['rows']);

            $service = new ClubMembershipBankReconciliationService();
            $credit = $service->transactionFromRow($parsed['rows'][0]);
            $debit = $service->transactionFromRow($parsed['rows'][1]);

            $this->assertSame(24.5, $credit['amount']);
            $this->assertSame('Anna Sportler', $credit['debtor_name']);
            $this->assertSame(-120.0, $debit['amount']);
            $this->assertSame('Stadtwerke Halle', $debit['debtor_name']);
        } finally {
            @unlink($path);
        }
    }

    public function test_mt940_parses_credit_and_debit_entries(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'airmius-bank-mt940-');
        file_put_contents($path, implode("\n", [
            ':20:STARTUMS',
            ':60F:C260701EUR1000,00',
            ':61:2607030703C35,50NMSC',
            ':86:166?20INV-2026-010 Beitrag?31DE89370400440532013000?32Max Mustermann',
            ':61:2607040704D15,00NMSC',
            ':86:166?20Ruecklastschrift?32Bank Gebuehr',
            ':62F:C260704EUR1020,50',
        ]));

        try {
            $parsed = (new \App\Services\BankCsvMapper())->inspect($path);
            $this->assertSame('mt940', $parsed['format']);
            $this->assertFalse($parsed['needs_mapping']);
            $this->assertCount(2, $parsed['rows']);

            $service = new ClubMembershipBankReconciliationService();
            $credit = $service->transactionFromRow($parsed['rows'][0]);
            $debit = $service->transactionFromRow($parsed['rows'][1]);

            $this->assertSame('2026-07-03', $credit['booking_date']);
            $this->assertSame(35.5, $credit['amount']);
            $this->assertSame('Max Mustermann', $credit['debtor_name']);
            $this->assertSame(-15.0, $debit['amount']);
        } finally {
            @unlink($path);
        }
    }
}
