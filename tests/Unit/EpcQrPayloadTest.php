<?php

namespace Tests\Unit;

use App\Support\EpcQrPayload;
use PHPUnit\Framework\TestCase;

class EpcQrPayloadTest extends TestCase
{
    public function test_builds_standard_epc069_12_sepa_payload(): void
    {
        $payload = EpcQrPayload::make(
            'Airmius Sport e.V.',
            'de89 3704 0044 0532 0130 00',
            'cobadeffxxx',
            4990,
            'eur',
            'ORD-2026-0042',
        );

        self::assertSame(
            "BCD\n002\n1\nSCT\nCOBADEFFXXX\nAirmius Sport e.V.\nDE89370400440532013000\nEUR49.90\n\n\nORD-2026-0042\n",
            $payload,
        );
    }

    public function test_returns_null_for_non_eur_or_missing_iban(): void
    {
        self::assertNull(EpcQrPayload::make('Airmius', '', 'COBADEFFXXX', 1000, 'EUR', 'REF'));
        self::assertNull(EpcQrPayload::make('Airmius', 'DE89370400440532013000', 'COBADEFFXXX', 1000, 'USD', 'REF'));
        self::assertNull(EpcQrPayload::make('Airmius', 'DE89370400440532013000', 'COBADEFFXXX', 0, 'EUR', 'REF'));
    }
}
