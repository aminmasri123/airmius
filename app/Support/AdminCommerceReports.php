<?php

namespace App\Support;

use App\Models\CommerceAuditLog;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use Illuminate\Support\Arr;

final class AdminCommerceReports
{
    public static function audit(AdminListPages $lists, int $size = 20): array
    {
        return $lists->items(CommerceAuditLog::query()
            ->select(['id', 'action', 'note', 'user_id', 'auditable_id', 'after', 'created_at'])
            ->with('user:id,email'), 'audit_logs', ['action', 'note', 'user.email'], null, $size)
            ->map(function (CommerceAuditLog $log): array {
                // Both clients use only the payment summary, never raw changes or tracking data.
                $payout = in_array($log->action, ['payout.requested', 'payout.prepared', 'payout.paid'], true);

                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'note' => $log->note,
                    'user' => $log->user?->only('email'),
                    'created_at' => $log->created_at?->toJSON(),
                    'auditable_id' => $log->auditable_id,
                    'after' => $payout
                        ? array_filter(Arr::only($log->after ?? [], ['reference', 'amount_cents', 'currency']), 'is_scalar')
                        : null,
                ];
            })->all();
    }

    public static function sellers(AdminListPages $lists, int $size = 20): array
    {
        return $lists->items(MarketplaceProduct::query()
            ->select(['id', 'title', 'user_id', 'status', 'stock_quantity', 'manages_stock', 'low_stock_threshold'])
            ->with(['user:id,name,email', 'inventories' => fn ($rows) => $rows
                ->where('is_active', true)->with('warehouse:id,name')]),
            'seller_reports', ['title', 'user.email', 'user.name'], 'status', $size)
            ->map(function (MarketplaceProduct $product) {
                $activeInventories = $product->inventories;

                return [
                    'product_id' => $product->id,
                    'title' => $product->title,
                    'seller' => $product->user?->name ?: $product->user?->email,
                    'stock_quantity' => $product->stock_quantity,
                    'manages_stock' => $product->manages_stock,
                    'status' => $product->status,
                    'low_stock' => $product->manages_stock && (
                        ((int) $product->low_stock_threshold > 0 && (int) $product->stock_quantity <= (int) $product->low_stock_threshold)
                        || $activeInventories->contains(fn (MarketplaceProductInventory $inventory) => (int) $inventory->low_stock_threshold > 0 && $inventory->availableQuantity() <= (int) $inventory->low_stock_threshold)
                    ),
                    'inventories' => $activeInventories->map(fn (MarketplaceProductInventory $inventory) => [
                        'country_code' => $inventory->country_code,
                        'stock_quantity' => $inventory->stock_quantity,
                        'available_quantity' => $inventory->availableQuantity(),
                        'low_stock_threshold' => $inventory->low_stock_threshold,
                        'warehouse_name' => $inventory->warehouse?->name,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
