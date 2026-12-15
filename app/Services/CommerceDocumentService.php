<?php

namespace App\Services;

use App\Models\CommerceOrder;
use Illuminate\Support\Collection;

class CommerceDocumentService
{
    public function __construct(private AirmiusLegalProfile $legalProfile) {}

    public function pdf(CommerceOrder $order, string $type = 'invoice'): string
    {
        $credit = $type === 'credit_note';
        $order->loadMissing(['items', 'user']);
        $refunds = $credit
            ? $order->refunds()->where('status', 'succeeded')->with('returnRequest')->orderBy('id')->get()
            : collect();
        $date = $credit ? $refunds->max('processed_at') : ($order->completed_at ?? $order->created_at);
        $amount = (int) ($credit ? $order->refunded_cents : $order->amount_cents);
        $partial = $credit && $amount !== (int) $order->amount_cents;
        $items = $partial ? $this->creditedItems($order, $refunds, $amount) : $order->items;
        $net = $partial ? $items->sum('net_cents') : $order->net_cents;
        $tax = $partial ? $items->sum('tax_cents') : $order->tax_cents;
        $shipping = $partial ? $items->sum('shipping_cents') : $order->shipping_cents;
        $hasBreakdown = $net !== null && $tax !== null && $net + $tax === $amount && (! $partial || $items->isNotEmpty());
        $discount = $credit ? 0 : (int) data_get($order->payload, 'pricing.discount_cents', 0);
        $number = $credit ? $order->credit_note_number : $order->invoice_number;
        $label = $credit ? 'Gutschrift' : 'Rechnung';
        $profile = $this->legalProfile->data();
        $pdf = new AirmiusPdfDocument();
        $currency = $order->currency ?: 'EUR';
        $rows = $items->map(fn ($item) => [
            'title' => $item->title,
            'quantity' => $item->quantity,
            'rate' => $item->tax_rate_percent,
            'total' => $item->total_cents,
        ]);
        if ($rows->isEmpty()) {
            $rows->push([
                'title' => $credit ? 'Erstattung zur Bestellung #'.$order->id : 'Bestellung #'.$order->id,
                'quantity' => null,
                'rate' => $partial ? null : $order->tax_rate_percent,
                'total' => $amount,
            ]);
        }

        $pages = $this->paginate($rows);
        foreach ($pages as $page => $lines) {
            if ($page > 0) {
                $pdf->nextPage();
            }
            $pdf->fillColor(...AirmiusPdfDocument::NAVY)->rect(0, 742, 595, 100, true);
            $pdf->fillColor(...AirmiusPdfDocument::BLUE)->rect(0, 738, 595, 4, true);
            $pdf->text($profile['brand_name'] ?? 'Airmius', 48, 786, 24, true, [255, 255, 255], 20);
            $pdf->text(strtoupper($label), 337, 795, 17, true, [255, 255, 255]);
            $pdf->text($number ?: $label.'-'.$order->id, 337, 771, 10, true, [232, 241, 255]);
            $pdf->text('Seite '.($page + 1).' / '.count($pages), 48, 757, 9, false, [232, 241, 255]);
            $pdf->card(48, 656, 150, 54, 'Datum', $date?->format('d.m.Y') ?? '-');
            $pdf->card(222, 656, 150, 54, 'Bestellung', '#'.$order->id);
            $pdf->card(396, 656, 150, 54, $credit ? 'Erstattung' : 'Betrag', $this->money($amount, $currency), true);

            $pdf->sectionTitle('Leistungsempfänger', 48, 624);
            $pdf->text($order->customer_company ?: ($order->user?->name ?: $order->guest_name ?: '-'), 48, 601, 11, true, AirmiusPdfDocument::NAVY, 42);
            $email = $order->user?->email ?: $order->guest_email ?: '-';
            $pdf->text(mb_substr($email, 0, 40), 48, 584, 9, false, AirmiusPdfDocument::SLATE);
            if (mb_strlen($email) > 40) {
                $pdf->text(mb_substr($email, 40), 48, 573, 9, false, AirmiusPdfDocument::SLATE, 40);
            }
            if (filled($order->customer_vat_id)) {
                $pdf->text('USt-IdNr.: '.$order->customer_vat_id, 48, 558, 9, false, AirmiusPdfDocument::SLATE);
            }
            $pdf->text('Steuerland: '.($order->tax_country ?: '-'), 48, 542, 9, false, AirmiusPdfDocument::SLATE);
            $pdf->issuerBlock($profile, 308, 624);
            if ($credit) {
                $pdf->text('Zur Rechnung '.($order->invoice_number ?: '#'.$order->id), 48, 513, 10, true, AirmiusPdfDocument::BLUE);
            } elseif ($discount > 0) {
                $pdf->text('Gutschein '.data_get($order->payload, 'pricing.coupon_code').'  ·  Rabatt '.$this->money($discount, $currency).' bereits berücksichtigt', 48, 513, 9, true, AirmiusPdfDocument::BLUE);
            }

            $pdf->fillColor(...AirmiusPdfDocument::SKY)->rect(48, 463, 498, 31, true);
            foreach ([60 => 'Beschreibung', 313 => 'Menge', 366 => 'Steuersatz', 454 => 'Brutto'] as $x => $text) {
                $pdf->text($text, $x, 475, 9, true, AirmiusPdfDocument::NAVY);
            }
            $y = 442;
            foreach ($lines as $row) {
                $pdf->text($row['quantity'] === null ? '-' : (string) $row['quantity'], 317, $y, 9);
                $pdf->text($row['rate'] === null ? '-' : number_format($row['rate'], 2, ',', '.').' %', 366, $y, 9);
                $pdf->text($this->money($row['total'], $currency), 454, $y, 9, true);
                foreach ($row['lines'] as $line) {
                    $pdf->text($line, 60, $y, 9, true);
                    $y -= 12;
                }
                $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(48, $y, 546, $y);
                $y -= 14;
            }

            if ($page === count($pages) - 1) {
                if ($hasBreakdown) {
                    foreach ([203 => ['Netto', $net], 184 => ['Steuer', $tax], 165 => ['davon Versand brutto', $shipping]] as $y => [$text, $cents]) {
                        $pdf->text($text, 326, $y, 9, false, AirmiusPdfDocument::SLATE);
                        $pdf->text($this->money($cents, $currency), 454, $y, 9);
                    }
                } else {
                    $pdf->text('Keine eindeutige Steueraufteilung hinterlegt.', 326, 184, 9, false, AirmiusPdfDocument::SLATE);
                }
                $pdf->fillColor(...AirmiusPdfDocument::SKY)->rect(313, 116, 233, 34, true);
                $pdf->text($credit ? 'Erstattung' : 'Gesamtbetrag', 326, 129, 10, true);
                $pdf->text($this->money($amount, $currency), 454, 129, 10, true);
                foreach ([205 => 'small_business_notice', 156 => 'invoice_note'] as $top => $key) {
                    $note = trim($profile[$key] ?? '');
                    for ($i = 0; $i < 4 && $note !== ''; $i++) {
                        $pdf->text($i === 3 ? $note : mb_substr($note, 0, 30), 48, $top - 11 * $i, 8, false, AirmiusPdfDocument::SLATE, 30);
                        $note = mb_substr($note, 30);
                    }
                }
            }
            $pdf->legalFooter($profile, $credit ? 'Gutschrift zur Bestellung #'.$order->id : 'Danke für deine Bestellung.', $label);
        }

        return $pdf->render();
    }

    /** Use stored line amounts only for whole, unambiguous returns. */
    private function creditedItems(CommerceOrder $order, Collection $refunds, int $amount): Collection
    {
        if ($refunds->sum('amount_cents') !== $amount) {
            return collect();
        }

        $items = collect();
        foreach ($refunds as $refund) {
            $return = $refund->returnRequest;
            $item = $return ? $order->items->firstWhere('id', $return->commerce_order_item_id) : null;
            if (! $item || $items->has($item->id) || (int) $return->commerce_order_id !== $order->id
                || (int) $return->quantity !== $item->quantity || $refund->amount_cents !== $item->total_cents
                || $refund->currency !== $order->currency || $item->currency !== $order->currency) {
                return collect();
            }
            $items->put($item->id, $item);
        }

        return $items;
    }

    private function paginate(Collection $rows): array
    {
        $pages = [[]];
        $remaining = 224;
        foreach ($rows as $row) {
            $row['lines'] = mb_str_split((string) $row['title'], 29) ?: ['-'];
            $height = count($row['lines']) * 12 + 14;
            if ($height > $remaining) {
                $pages[] = [];
                $remaining = 224;
            }
            $pages[array_key_last($pages)][] = $row;
            $remaining -= $height;
        }

        return $pages;
    }

    private function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2, ',', '.').' '.$currency;
    }
}
