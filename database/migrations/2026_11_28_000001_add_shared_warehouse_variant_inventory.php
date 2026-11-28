<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_warehouses', function (Blueprint $table) {
            $table->string('type', 20)->default('warehouse');
            $table->json('delivery_countries')->nullable();
        });
        foreach (DB::table('commerce_warehouses')->get() as $warehouse) {
            $countries = DB::table('marketplace_product_inventories')->where('commerce_warehouse_id', $warehouse->id)->pluck('country_code')->push($warehouse->country_code)->unique()->values()->all();
            DB::table('commerce_warehouses')->where('id', $warehouse->id)->update(['delivery_countries' => json_encode($countries)]);
        }
        Schema::table('marketplace_products', fn (Blueprint $table) => $table->json('shipping_rules')->nullable());
        Schema::table('marketplace_product_inventories', function (Blueprint $table) {
            $table->string('variant_key', 64)->default('');
            $table->dropUnique('mpi_product_warehouse_country_unique');
        });
        // Legacy destination rows become one physical stock pool per warehouse.
        foreach (DB::table('marketplace_product_inventories')->select('marketplace_product_id', 'commerce_warehouse_id')->groupBy('marketplace_product_id', 'commerce_warehouse_id')->get() as $group) {
            $rows = DB::table('marketplace_product_inventories')->where('marketplace_product_id', $group->marketplace_product_id)->where('commerce_warehouse_id', $group->commerce_warehouse_id)->orderBy('id')->get();
            if ($rows->count() > 1) {
                DB::table('marketplace_product_inventories')->where('id', $rows->first()->id)->update(['stock_quantity' => $rows->sum('stock_quantity'), 'reserved_quantity' => $rows->sum('reserved_quantity')]);
                DB::table('marketplace_product_inventories')->whereIn('id', $rows->skip(1)->pluck('id'))->delete();
            }
        }
        Schema::table('marketplace_product_inventories', fn (Blueprint $table) => $table->unique(['marketplace_product_id', 'commerce_warehouse_id', 'variant_key'], 'mpi_product_warehouse_variant_unique'));
        Schema::table('commerce_cart_items', function (Blueprint $table) {
            $table->string('variant_key', 64)->default('');
            // InnoDB needs a cart-id index throughout the foreign-key lifetime.
            $table->unique(['commerce_cart_id', 'marketplace_product_id', 'variant_key'], 'commerce_cart_product_variant_unique');
            $table->dropUnique('commerce_cart_product_unique');
        });
        Schema::table('commerce_order_items', function (Blueprint $table) {
            $table->string('variant_key', 64)->default('');
            $table->boolean('stock_reserved')->default(false);
            $table->string('shipping_status', 20)->default('open');
            $table->string('shipping_carrier', 80)->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->text('tracking_url')->nullable();
            $table->text('shipping_label_url')->nullable();
            $table->foreignId('marketplace_product_inventory_id')->nullable()->constrained()->nullOnDelete();
        });
        DB::table('commerce_order_items')->join('commerce_orders', 'commerce_orders.id', '=', 'commerce_order_items.commerce_order_id')
            ->where('commerce_order_items.is_shippable', true)
            ->whereIn('commerce_orders.shipping_status', ['prepared', 'shipped', 'delivered'])
            ->select('commerce_order_items.id', 'commerce_orders.shipping_status', 'commerce_orders.shipping_carrier', 'commerce_orders.tracking_number', 'commerce_orders.tracking_url', 'commerce_orders.shipping_label_url')
            ->orderBy('commerce_order_items.id')->chunkById(200, function ($items) {
                foreach ($items as $item) {
                    $data = (array) $item;
                    unset($data['id']);
                    DB::table('commerce_order_items')->where('id', $item->id)->update($data);
                }
            }, 'commerce_order_items.id', 'id');
    }

    public function down(): void
    {
        // Keep inventory and variant identities: removing them would merge sold variants.
        throw new RuntimeException('This inventory migration requires a reviewed data migration to roll back.');
    }
};
