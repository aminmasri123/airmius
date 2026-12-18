<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Invoice;
use App\Support\UploadStorage;
use Illuminate\Support\Facades\Storage;

class ClubMembershipInvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['club', 'user', 'membershipUser', 'externalMember', 'settledPayments']);
        $club = $invoice->club;
        $balance = $invoice->balancePayload();

        $primaryColor = $this->parseHexColor($club?->brand_primary_color, AirmiusPdfDocument::BLUE);
        $accentColor = $this->parseHexColor($club?->brand_accent_color, $primaryColor);
        $letterhead = is_array($club?->letterhead_settings) ? $club->letterhead_settings : [];
        $invoiceTemplate = $this->resolveInvoiceTemplate($club);

        $headerSubtitle = trim((string) ($invoiceTemplate['header'] ?? $letterhead['header'] ?? ''));
        $addressLine = trim((string) ($letterhead['address_line'] ?? ''));
        if ($addressLine === '' && $club) {
            $addressLine = $this->formatClubAddress($club);
        }

        $footerNote = trim((string) ($invoiceTemplate['footer'] ?? $letterhead['footer'] ?? ''));
        if ($footerNote === '') {
            $footerNote = 'Bitte geben Sie bei Rückfragen oder Überweisungen die Rechnungsnummer '.$invoice->number.' an.';
        }

        $pdf = new AirmiusPdfDocument;

        // Modern certificate-style crisp white canvas with subtle double border & brand accent bar.
        $pdf->fillColor(255, 255, 255)->rect(0, 0, AirmiusPdfDocument::PAGE_WIDTH, AirmiusPdfDocument::PAGE_HEIGHT, true)
            ->strokeColor(...AirmiusPdfDocument::NAVY)->rect(24, 24, 547, 794)
            ->strokeColor(...AirmiusPdfDocument::BORDER)->rect(31, 31, 533, 780)
            ->fillColor(...$primaryColor)->rect(58, 807, 96, 4, true);

        // Optional club logo (respects letterhead_settings.show_logo).
        $showLogo = ($letterhead['show_logo'] ?? true) !== false;
        $logoBytes = $showLogo ? $this->loadClubLogoBytes($club) : null;
        if ($logoBytes !== null) {
            $pdf->image($logoBytes, 447, 732, 90, 50);
        }

        // Club header & letterhead metadata.
        $headerMaxWidth = $logoBytes !== null ? 375 : 479;
        $pdf->fitText($club?->name ?: 'Verein', 58, 766, $headerMaxWidth, 22, true, AirmiusPdfDocument::NAVY);
        if ($headerSubtitle !== '') {
            $pdf->fitText($headerSubtitle, 58, 746, $headerMaxWidth, 10, false, AirmiusPdfDocument::SLATE);
        }
        if ($addressLine !== '') {
            $pdf->fitText($addressLine, 58, $headerSubtitle !== '' ? 730 : 746, $headerMaxWidth, 9, false, AirmiusPdfDocument::MUTED);
        }

        $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(58, 714, 537, 714);

        // Document title, invoice number & status pill.
        $pdf->fitText('Rechnung', 58, 676, 260, 26, true, AirmiusPdfDocument::NAVY)
            ->fillColor(...$accentColor)->rect(58, 662, 64, 3, true)
            ->text('RECHNUNGSNUMMER', 350, 692, 8, true, AirmiusPdfDocument::MUTED)
            ->fitText($invoice->number, 350, 675, 187, 12, true, $primaryColor)
            ->statusPill($invoice->statusLabel(), (string) $invoice->status, 421, 646, 116);

        // Two-column metadata: Recipient (left) & Invoice Details (right).
        $recipientName = $invoice->user?->name ?: $invoice->externalMember?->name ?: $invoice->membershipUser?->name ?: '-';
        $recipientEmail = $invoice->user?->email ?: $invoice->externalMember?->email ?: '';

        $pdf->text('RECHNUNGSEMPFÄNGER', 58, 622, 8, true, $primaryColor)
            ->strokeColor(...AirmiusPdfDocument::BORDER)->line(58, 616, 275, 616)
            ->fitText($recipientName, 58, 597, 217, 12, true, AirmiusPdfDocument::NAVY);
        if ($recipientEmail !== '') {
            $pdf->fitText($recipientEmail, 58, 580, 217, 9, false, AirmiusPdfDocument::SLATE);
        }

        $issuedAt = ($invoice->issued_at ?? $invoice->created_at)?->format('d.m.Y') ?? '-';
        $dueDate = $invoice->due_date?->format('d.m.Y') ?? '-';
        $period = ($invoice->billing_period_start?->format('d.m.Y') ?? '-').' - '.($invoice->billing_period_end?->format('d.m.Y') ?? '-');

        $pdf->text('RECHNUNGSDATEN', 300, 622, 8, true, $primaryColor)
            ->strokeColor(...AirmiusPdfDocument::BORDER)->line(300, 616, 537, 616)
            ->text('Ausgestellt am', 300, 598, 8, true, AirmiusPdfDocument::MUTED)
            ->text($issuedAt, 405, 598, 9, false, AirmiusPdfDocument::NAVY)
            ->text('Fällig am', 300, 581, 8, true, AirmiusPdfDocument::MUTED)
            ->text($dueDate, 405, 581, 9, false, AirmiusPdfDocument::NAVY)
            ->text('Zeitraum', 300, 564, 8, true, AirmiusPdfDocument::MUTED)
            ->fitText($period, 405, 564, 132, 9, false, AirmiusPdfDocument::NAVY);

        // Highlighted item / contribution card (certificate-inspired accent stripe).
        $pdf->fillColor(...AirmiusPdfDocument::SURFACE)->rect(58, 468, 479, 72, true)
            ->fillColor(...$accentColor)->rect(58, 468, 3, 72, true)
            ->text('LEISTUNG / BEITRAG', 76, 520, 8, true, AirmiusPdfDocument::MUTED)
            ->fitText($invoice->title ?: 'Mitgliedsbeitrag', 76, 495, 443, 15, true, AirmiusPdfDocument::NAVY)
            ->fitText('Abrechnungszeitraum: '.$period, 76, 478, 443, 9, false, AirmiusPdfDocument::SLATE);

        // Summary KPI cards (Rechnungsbetrag, Erhalten, Restbetrag).
        $pdf->card(58, 382, 151, 64, 'Rechnungsbetrag', $pdf->money((int) round((float) $invoice->amount * 100), 'EUR'))
            ->card(222, 382, 151, 64, 'Erhalten', $pdf->money((int) round((float) $balance['received_amount'] * 100), 'EUR'))
            ->card(386, 382, 151, 64, 'Restbetrag', $pdf->money((int) round((float) $balance['outstanding_amount'] * 100), 'EUR'), true);

        // Payment history (left) & optional club bank details (right).
        $pdf->text('ZAHLUNGSEINGÄNGE', 58, 350, 8, true, $primaryColor)
            ->strokeColor(...AirmiusPdfDocument::BORDER)->line(58, 344, 275, 344);

        $payments = $invoice->settledPayments->sortBy('paid_at')->take(5)->values();
        if ($payments->isEmpty()) {
            $pdf->text('Noch keine Zahlungseingänge verbucht.', 58, 324, 9, false, AirmiusPdfDocument::MUTED);
        } else {
            foreach ($payments as $index => $payment) {
                $pdf->text(
                    ($payment->paid_at?->format('d.m.Y') ?? '-').'   '.$pdf->money((int) round((float) $payment->amount * 100), 'EUR'),
                    58,
                    324 - $index * 18,
                    9,
                    false,
                    AirmiusPdfDocument::NAVY
                );
            }
            if ($invoice->settledPayments->count() > 5) {
                $pdf->text('Auszug: 5 von '.$invoice->settledPayments->count().' Zahlungseingängen.', 58, 228, 8, false, AirmiusPdfDocument::MUTED);
            }
        }

        if ($club && filled($club->sepa_iban)) {
            $pdf->text('BANKVERBINDUNG', 300, 350, 8, true, $primaryColor)
                ->strokeColor(...AirmiusPdfDocument::BORDER)->line(300, 344, 537, 344);
            $bankY = 324;
            if (filled($club->sepa_account_holder)) {
                $pdf->fitText('Kontoinhaber: '.$club->sepa_account_holder, 300, $bankY, 237, 9, false, AirmiusPdfDocument::NAVY);
                $bankY -= 16;
            }
            $pdf->fitText('IBAN: '.$club->sepa_iban, 300, $bankY, 237, 9, true, AirmiusPdfDocument::NAVY);
            $bankY -= 16;
            if (filled($club->sepa_bic)) {
                $pdf->fitText('BIC: '.$club->sepa_bic, 300, $bankY, 237, 9, false, AirmiusPdfDocument::SLATE);
                $bankY -= 16;
            }
            $pdf->fitText('Verwendungszweck: '.$invoice->number, 300, $bankY, 237, 9, false, AirmiusPdfDocument::SLATE);
        }

        // Personalized footer band.
        $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(58, 126, 537, 126);
        foreach (array_slice(explode("\n", wordwrap($footerNote, 85, "\n", true)), 0, 2) as $index => $line) {
            $pdf->fitText($line, 58, 106 - $index * 14, 479, 9, false, AirmiusPdfDocument::SLATE);
        }

        $metaParts = array_values(array_filter([
            $club?->contact_email ?: null,
            $club?->contact_phone ?: null,
            $club?->website_url ?: null,
            filled($club?->tax_number) ? 'St.-Nr.: '.$club->tax_number : null,
            filled($club?->vat_id) ? 'USt-IdNr.: '.$club->vat_id : null,
            filled($club?->registry_number) ? 'Reg.-Nr.: '.$club->registry_number : null,
        ]));
        if ($metaParts !== []) {
            $pdf->fitText(implode('  |  ', $metaParts), 58, 66, 479, 8, false, AirmiusPdfDocument::MUTED);
        }

        return $pdf->render();
    }

    private function resolveInvoiceTemplate(?Club $club): array
    {
        $templates = is_array($club?->document_templates) ? $club->document_templates : [];
        $invoiceTemplates = array_values(array_filter(
            $templates,
            fn ($template) => is_array($template) && ($template['type'] ?? null) === 'invoice'
        ));

        foreach ($invoiceTemplates as $template) {
            if (! empty($template['is_default'])) {
                return $template;
            }
        }

        return $invoiceTemplates[0] ?? [];
    }

    private function formatClubAddress(Club $club): string
    {
        $street = trim(implode(' ', array_filter([$club->street, $club->house_number])));
        $city = trim(implode(' ', array_filter([$club->postal_code, $club->city])));

        return implode(', ', array_filter([$street, $city, $club->country]));
    }

    private function parseHexColor(?string $hex, array $fallback): array
    {
        if (! is_string($hex) || ! preg_match('/^#?([0-9a-fA-F]{6})$/', trim($hex), $matches)) {
            return $fallback;
        }

        return [
            hexdec(substr($matches[1], 0, 2)),
            hexdec(substr($matches[1], 2, 2)),
            hexdec(substr($matches[1], 4, 2)),
        ];
    }

    private function loadClubLogoBytes(?Club $club): ?string
    {
        $logo = trim((string) ($club?->logo ?? ''));
        if ($logo === '' || str_starts_with($logo, 'http://') || str_starts_with($logo, 'https://')) {
            return null;
        }

        try {
            $disk = Storage::disk(UploadStorage::disk());
            if ($disk->exists($logo)) {
                return $disk->get($logo);
            }
        } catch (\Throwable) {
            // Fall through to local public path check.
        }

        $publicFile = public_path(ltrim($logo, '/'));

        return is_file($publicFile) ? (@file_get_contents($publicFile) ?: null) : null;
    }
}
