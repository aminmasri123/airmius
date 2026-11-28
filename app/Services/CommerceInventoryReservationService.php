<?php

namespace App\Services;

use App\Models\CommerceOrder;
use App\Models\MarketplaceProductInventory;
use Illuminate\Support\Facades\DB;

class CommerceInventoryReservationService
{
    public function release(CommerceOrder $order): void
    {
        DB::transaction(function () use ($order) {
            foreach ($order->items()->where('stock_reserved', true)->lockForUpdate()->get() as $item) {
                $inventory = MarketplaceProductInventory::query()->lockForUpdate()->find($item->marketplace_product_inventory_id);
                if ($inventory) {
                    $inventory->decrement('reserved_quantity', min($inventory->reserved_quantity, $item->quantity));
                }
                $item->forceFill(['stock_reserved' => false])->save();
            }
        });
    }
}
