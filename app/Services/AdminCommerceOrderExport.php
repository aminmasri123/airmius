<?php

namespace App\Services;

use App\Models\CommerceOrder;
use App\Support\AdminListPages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminCommerceOrderExport
{
    public const COLUMNS = [
        'order_id', 'invoice_number', 'credit_note_number', 'date', 'customer_email', 'country', 'net_cents', 'tax_cents', 'gross_cents', 'currency', 'status', 'shipping_status', 'tracking_number',
    ];

    public static function row(CommerceOrder $order): array
    {
        return [
            'order_id' => $order->id,
            'invoice_number' => $order->invoice_number,
            'credit_note_number' => $order->credit_note_number,
            'date' => $order->created_at?->toDateString(),
            'customer_email' => $order->user?->email ?: $order->guest_email,
            'country' => $order->tax_country,
            'net_cents' => $order->net_cents,
            'tax_cents' => $order->tax_cents,
            'gross_cents' => $order->amount_cents,
            'currency' => $order->currency,
            'status' => $order->status,
            'shipping_status' => $order->shipping_status,
            'tracking_number' => $order->tracking_number,
        ];
    }

    public static function orders(Request $request): Builder
    {
        $input = $request->validate([
            'orders_search' => ['nullable', 'string', 'max:200'],
            'orders_status' => ['nullable', 'string', 'max:80'],
            'orders_page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $query = CommerceOrder::query()->with('user:id,name,email')->latest('id');
        $search = trim($input['orders_search'] ?? '');
        if ($search !== '') {
            AdminListPages::search($query, ['invoice_number', 'guest_email', 'user.email', 'tracking_number'], $search);
        }
        if (($input['orders_status'] ?? '') !== '') {
            $query->where('status', $input['orders_status']);
        }

        return $query;
    }

    public static function csv(Builder $query): StreamedResponse
    {
        $lastId = (clone $query)->max('id') ?? 0;

        return response()->streamDownload(function () use ($query, $lastId) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, self::COLUMNS, ';', '"', '', "\r\n");
            foreach ($query->where('id', '<=', $lastId)->lazyByIdDesc(500) as $order) {
                $cells = array_map(function ($value) {
                    // Quoting alone does not prevent spreadsheet formulas.
                    if (is_string($value) && preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/u', $value)) {
                        return "'".$value;
                    }

                    return $value;
                }, array_values(self::row($order)));
                fputcsv($stream, $cells, ';', '"', '', "\r\n");
            }
            fclose($stream);
        }, 'airmius-commerce-export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
