<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommerceOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'variant_key',
        'shipping_status', 'shipping_carrier', 'tracking_number', 'tracking_url', 'shipping_label_url',
        'marketplace_product_inventory_id',
        'commerce_order_id',
        'shop_club_id',
        'club_commission_cents',
        'commerce_warehouse_id',
        'orderable_type',
        'orderable_id',
        'title',
        'sku',
        'quantity',
        'unit_gross_cents',
        'shipping_cents',
        'net_cents',
        'tax_cents',
        'total_cents',
        'currency',
        'tax_rate_percent',
        'tax_class',
        'is_shippable',
    ];

    protected function casts(): array
    {
        return [
            'stock_reserved' => 'boolean',
            'quantity' => 'integer',
            'unit_gross_cents' => 'integer',
            'shipping_cents' => 'integer',
            'net_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'tax_rate_percent' => 'float',
            'is_shippable' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $item) {
            if ($item->commerce_warehouse_id && ! $item->marketplace_product_inventory_id
                && $item->orderable_type === MarketplaceProduct::class) {
                // Older checkout callers identify the inventory by warehouse and variant.
                $item->marketplace_product_inventory_id = MarketplaceProductInventory::query()
                    ->where('marketplace_product_id', $item->orderable_id)
                    ->where('commerce_warehouse_id', $item->commerce_warehouse_id)
                    ->where('variant_key', $item->variant_key ?? '')
                    ->value('id');
                abort_unless($item->marketplace_product_inventory_id, 422, __('commerce.validation.stock_unavailable'));
            }
            if (! $item->marketplace_product_inventory_id) {
                if ($item->orderable_type !== MarketplaceProduct::class || ! $item->orderable_id
                    || ! $item->order()->whereIn('type', ['marketplace_product', 'marketplace_cart'])
                        ->whereIn('status', ['pending', 'awaiting_transfer'])->exists()) {
                    return;
                }
                // Products without warehouse rows keep their physical stock until payment.
                // Serialize competing checkouts before accounting for other held lines.
                $product = MarketplaceProduct::query()->lockForUpdate()->findOrFail($item->orderable_id);
                if (! $product->manages_stock || $product->isDigitalDelivery() || $product->offer_type === 'service') {
                    return;
                }
                $available = $product->forVariant($item->variant_key)->availableDirectStock(forUpdate: true);
                abort_if($product->inventories()->exists() || $available < $item->quantity, 422, __('commerce.validation.stock_unavailable'));
                $item->stock_reserved = true;
                return;
            }
            $inventory = MarketplaceProductInventory::query()->lockForUpdate()->findOrFail($item->marketplace_product_inventory_id);
            abort_unless($inventory->is_active && $inventory->availableQuantity() >= $item->quantity, 422, 'Nicht ausreichend Bestand am ausgewählten Standort.');
            $inventory->increment('reserved_quantity', $item->quantity);
            $item->stock_reserved = true;
        });
    }

    public function order()
    {
        return $this->belongsTo(CommerceOrder::class, 'commerce_order_id');
    }

    public function orderable()
    {
        return $this->morphTo();
    }

    public function warehouse()
    {
        return $this->belongsTo(CommerceWarehouse::class, 'commerce_warehouse_id');
    }
}
