<?php

namespace Tests\Fixtures;

use App\Models\CommerceAuditLog;
use App\Models\CommerceWarehouse;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use App\Models\User;

final class AdminMarketReportSamples
{
    /** Synthetic records for the two report lists, never use a real payment or order. */
    public static function create(string $key): array
    {
        $seller = User::factory()->create([
            'name' => 'Anbieter Süd '.$key, 'email' => "seller-$key@airmius.test",
        ]);
        $warehouse = CommerceWarehouse::create(['name' => 'Lager Nord '.$key, 'country_code' => 'DE']);
        $oldest = 'Schläger 🏓 '.$key.' '.str_repeat('Lang', 15);
        $note = "Prüfung $key abgeschlossen";
        foreach (range(0, 100) as $n) {
            $product = MarketplaceProduct::create([
                'user_id' => $seller->id, 'title' => $n ? "Angebot $key $n" : $oldest,
                'status' => $n ? 'published' : 'archived', 'manages_stock' => true,
                'stock_quantity' => 12, 'low_stock_threshold' => 2,
            ]);
            if (! $n) {
                foreach (['DE', 'AT'] as $country) {
                    $location = $country === 'DE' ? $warehouse : CommerceWarehouse::create([
                        'name' => 'Inaktives Lager '.$key, 'country_code' => 'AT',
                    ]);
                    MarketplaceProductInventory::create([
                        'marketplace_product_id' => $product->id, 'commerce_warehouse_id' => $location->id,
                        'country_code' => $country, 'is_active' => $country === 'DE',
                        'stock_quantity' => 7, 'reserved_quantity' => 6, 'low_stock_threshold' => 2,
                    ]);
                }
            }
            CommerceAuditLog::create([
                'user_id' => $seller->id, 'auditable_id' => $product->id,
                'action' => $n ? 'product.updated' : 'payout.prepared',
                'note' => $n ? "Korrektur $key $n" : $note,
                'before' => ['tracking_number' => 'PRIVATE-BEFORE-'.$key],
                'after' => [
                    'manual_payment' => ['private' => 'PRIVATE-AFTER-'.$key],
                    'reference' => 'REF-'.$key, 'amount_cents' => 8900, 'currency' => 'EUR',
                ],
            ]);
        }

        return compact('key', 'oldest', 'note');
    }
}
