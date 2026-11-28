<?php

namespace App\Services;

use App\Models\CommerceWarehouse;
use App\Models\MarketplaceProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplaceLogisticsService
{
    public function save(MarketplaceProduct $product, array $data): void
    {
        DB::transaction(function () use ($product, $data) {
            $product = MarketplaceProduct::query()->lockForUpdate()->findOrFail($product->id);
            $active = [];
            $locations = [];
            foreach ($data['inventories'] as $row) {
                $key = $row['variant_key'] ?? '';
                $product->forVariant($key);
                $owned = CommerceWarehouse::query()->where('user_id', $product->user_id)->where('club_id', $product->club_id);
                if (! empty($row['commerce_warehouse_id'])) {
                    $warehouse = $owned->lockForUpdate()->find($row['commerce_warehouse_id']);
                    abort_unless($warehouse, 403);
                } else {
                    $warehouse = $owned->firstOrCreate([
                        'name' => trim($row['warehouse_name']),
                        'country_code' => strtoupper($row['country_code']),
                    ], ['user_id' => $product->user_id, 'club_id' => $product->club_id]);
                }
                $location = [
                    'name' => trim($row['warehouse_name']),
                    'country_code' => strtoupper($row['country_code']),
                    'type' => $row['warehouse_type'],
                    'delivery_countries' => array_values(array_unique(array_map('strtoupper', $row['delivery_countries']))),
                    'is_active' => true,
                ];
                sort($location['delivery_countries']);
                if (isset($locations[$warehouse->id]) && $locations[$warehouse->id] !== $location) {
                    throw ValidationException::withMessages(['inventories' => 'Alle Zeilen desselben Standorts müssen dieselben Standortdaten und Lieferländer verwenden.']);
                }
                $locations[$warehouse->id] = $location;
                $warehouse->update($location);
                $inventory = $product->inventories()->firstOrNew(['commerce_warehouse_id' => $warehouse->id, 'variant_key' => $key]);
                if (in_array($inventory->id ?? 'new-'.$warehouse->id.'-'.$key, $active, true)) {
                    throw ValidationException::withMessages(['inventories' => 'Jede Variante darf pro Standort nur einmal vorkommen.']);
                }
                if ($row['stock_quantity'] < (int) $inventory->reserved_quantity) {
                    throw ValidationException::withMessages(['inventories' => 'Bestand darf reservierte Mengen nicht unterschreiten.']);
                }
                $inventory->fill([
                    'country_code' => $warehouse->country_code,
                    'stock_quantity' => $row['stock_quantity'],
                    'lead_time_days' => $row['lead_time_days'] ?? null,
                    'is_active' => true,
                ])->save();
                $active[] = $inventory->id;
            }
            $removed = $product->inventories()->whereNotIn('id', $active);
            if ((clone $removed)->where('reserved_quantity', '>', 0)->exists()) {
                throw ValidationException::withMessages(['inventories' => 'Standorte mit reservierten Beständen können nicht entfernt werden.']);
            }
            $removed->update(['is_active' => false]);
            $product->update([
                'shipping_rules' => array_map(fn ($rule) => [...$rule, 'countries' => array_values(array_unique(array_map('strtoupper', $rule['countries'])))], $data['shipping_rules']),
                'manages_stock' => true,
                'stock_quantity' => $product->inventories()->where('is_active', true)->sum('stock_quantity'),
                'available_countries' => null,
            ]);
        });
    }

    public static function rules(): array
    {
        return [
            'inventories' => ['present', 'array', 'min:1', 'max:200'],
            'inventories.*.commerce_warehouse_id' => ['nullable', 'integer'],
            'inventories.*.warehouse_name' => ['required', 'string', 'max:120'],
            'inventories.*.warehouse_type' => ['required', 'in:warehouse,branch'],
            'inventories.*.country_code' => ['required', 'regex:/^[a-zA-Z]{2}$/'],
            'inventories.*.delivery_countries' => ['required', 'array', 'min:1', 'max:100'],
            'inventories.*.delivery_countries.*' => ['required', 'regex:/^[a-zA-Z]{2}$/'],
            'inventories.*.variant_key' => ['nullable', 'string', 'max:64'],
            'inventories.*.stock_quantity' => ['required', 'integer', 'min:0', 'max:100000000'],
            'inventories.*.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'shipping_rules' => ['present', 'array', 'max:100'],
            'shipping_rules.*.name' => ['required', 'string', 'max:120'],
            'shipping_rules.*.countries' => ['required', 'array', 'min:1', 'max:100'],
            'shipping_rules.*.countries.*' => ['required', 'regex:/^[a-zA-Z]{2}$/'],
            'shipping_rules.*.amount_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
        ];
    }
}
