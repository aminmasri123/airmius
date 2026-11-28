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
            if (! $item->marketplace_product_inventory_id) {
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
