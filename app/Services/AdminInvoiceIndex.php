<?php

namespace App\Services;

use App\Models\CommerceOrder;
use App\Models\Invoice;
use App\Models\OutfitSubscription;
use App\Models\SubscriptionInvoice;
use App\Support\SupportedLocale;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Shared index for the web and mobile billing inbox. Only the current page needs models. */
final class AdminInvoiceIndex
{
    public const PAGE_SIZE = 25;

    public function window(int $requestedPage): array
    {
        $rows = DB::query()->fromSub($this->sources(), 'documents');
        $summary = $this->summary(clone $rows);
        $lastPage = max(1, (int) ceil($summary['count'] / self::PAGE_SIZE));
        $page = max(1, min($lastPage, $requestedPage));

        $keys = $rows->select('kind', 'id')
            ->orderByDesc('sort_date')
            ->orderBy('priority')
            ->orderByDesc('issued')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->forPage($page, self::PAGE_SIZE)->get();

        return compact('keys', 'summary', 'page');
    }

    private function sources(): Builder
    {
        $membership = Invoice::query()->toBase()
            ->selectRaw("id, 'membership' AS kind, 1 AS priority, COALESCE(issued_at, created_at) AS sort_date,
                issued_at AS issued, created_at, status, 'EUR' AS currency, ROUND(amount * 100) AS cents");
        $subscriptions = SubscriptionInvoice::query()->toBase()
            ->selectRaw("id, 'subscription', 2, COALESCE(issued_at, created_at), issued_at, created_at, status, currency, amount_cents");
        $commerce = CommerceOrder::query()->toBase()
            ->selectRaw("id, 'commerce', 3, COALESCE(completed_at, created_at), completed_at, created_at, status, currency, amount_cents");
        $outfits = $this->uninvoicedOutfits()
            ->selectRaw("id, 'outfit', 4, COALESCE(payment_due_at, created_at), created_at, created_at, payment_status, currency,
                CASE WHEN monthly_price_cents > 0 THEN monthly_price_cents ELSE 0 END");

        return $membership->unionAll($subscriptions)->unionAll($commerce)->unionAll($outfits);
    }

    private function uninvoicedOutfits(): Builder
    {
        // Match OutfitInvoiceService's real number even when the subscription has
        // no reference. Older installations also used the localized display text.
        $driver = DB::connection()->getDriverName();
        $canonical = match ($driver) {
            'sqlite' => "printf('AIR-OUT-%s-%06d', strftime('%Y', created_at), id)",
            'pgsql' => "CONCAT('AIR-OUT-', to_char(created_at, 'YYYY'), '-', LPAD(id::text, GREATEST(6, LENGTH(id::text)), '0'))",
            'sqlsrv' => "CONCAT('AIR-OUT-', YEAR(created_at), '-', FORMAT(id, '000000'))",
            default => "CONCAT('AIR-OUT-', COALESCE(YEAR(created_at), ''), '-', LPAD(id, GREATEST(6, CHAR_LENGTH(id)), '0'))",
        };
        $legacy = match ($driver) {
            'sqlite' => '(? || id)',
            'pgsql' => '(CAST(? AS text) || id::text)',
            default => 'CONCAT(?, id)',
        };
        $hasReference = "(payment_reference IS NOT NULL AND payment_reference NOT IN ('', '0'))";
        $number = "CASE WHEN $hasReference THEN payment_reference ELSE $canonical END";
        $existing = Invoice::query()->where('source', 'outfit_subscription')->whereNotNull('number')->toBase();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // Keep the former case-sensitive reference comparison on MariaDB.
            $number = "CAST(($number) AS BINARY)";
            $legacy = "CAST($legacy AS BINARY)";
            $existing->selectRaw('CAST(number AS BINARY)');
        } else {
            $existing->select('number');
        }

        return OutfitSubscription::query()->toBase()
            ->whereNotIn(DB::raw($number), $existing)
            ->where(fn (Builder $q) => $q->whereRaw($hasReference)
                ->orWhere(function (Builder $missing) use ($legacy, $existing) {
                    // A legacy invoice may have been issued in a different account language.
                    foreach (SupportedLocale::ALL as $locale) {
                        $prefix = str_replace(':id', '', __('invoices.fallbacks.outfit_number', [], $locale));
                        $missing->whereRaw("$legacy NOT IN (".$existing->toSql().')', [$prefix, ...$existing->getBindings()]);
                    }
                }));
    }

    private function summary(Builder $rows): array
    {
        $groups = $rows->select('kind', 'status', 'currency')
            ->selectRaw('COUNT(*) AS quantity, SUM(cents) AS total_cents')
            ->groupBy('kind', 'status', 'currency')->get();
        $totals = ['count' => 0, 'open' => 0, 'paid' => 0, 'overdue' => 0];
        $paid = [];
        foreach ($groups as $group) {
            $status = self::status($group->kind, $group->status);
            $count = (int) $group->quantity;
            $totals['count'] += $count;
            if (in_array($status, ['open', 'pending', 'awaiting_transfer', 'overdue'], true)) {
                $totals['open'] += $count;
            }
            if ($status === 'overdue') {
                $totals['overdue'] += $count;
            }
            if ($status === 'paid') {
                $totals['paid'] += $count;
                $currency = $group->currency ?: 'EUR';
                $paid[$currency] = ($paid[$currency] ?? 0) + (int) $group->total_cents;
            }
        }

        ksort($paid);
        $totals['revenue'] = collect($paid ?: ['EUR' => 0])
            ->map(fn (int $cents, $currency) => number_format($cents / 100, 2, ',', '.').' '.$currency)
            ->implode(' · ');

        return $totals;
    }

    public static function status(string $kind, ?string $status): ?string
    {
        return match ($kind) {
            'commerce' => match ($status) {
                'completed' => 'paid',
                'refunded' => 'cancelled',
                default => $status ?: 'pending',
            },
            'outfit' => $status === 'active' ? 'paid' : ($status ?: 'pending'),
            default => $status,
        };
    }
}
