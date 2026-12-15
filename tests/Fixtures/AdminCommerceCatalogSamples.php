<?php

namespace Tests\Fixtures;

use App\Models\CommerceShippingRate;
use App\Models\CommerceTaxRate;
use App\Models\PublicContactRequest;
use App\Models\SubscriptionAddon;
use App\Models\SubscriptionCoupon;
use Illuminate\Support\Facades\DB;

final class AdminCommerceCatalogSamples
{
    /** The oldest active record is alone on page six of each filtered list. */
    public static function create(string $key): array
    {
        foreach (range(1, 102) as $i) {
            $label = "$key-$i";
            $common = ['is_active' => $i <= 101];
            $coupon = SubscriptionCoupon::create($common + [
                'name' => "Code $label", 'code' => strtoupper('C'.$label), 'type' => 'percent', 'percent_off' => 10,
            ]);
            $addon = SubscriptionAddon::create($common + [
                'name' => "Extra $label", 'slug' => "extra-$label", 'monthly_price_cents' => 1299,
                'yearly_price_cents' => 12000, 'target_actor' => 'verein', 'features' => ['Route'],
            ]);
            $tax = CommerceTaxRate::create($common + [
                'name' => "Tax $label", 'priority' => 50, 'country_code' => 'NZ', 'tax_label' => 'VAT',
                'currency' => 'NZD', 'rate_percent' => 8,
            ]);
            $shipping = CommerceShippingRate::create($common + [
                'name' => "Post $label", 'priority' => 50, 'country_code' => null, 'origin_country_code' => null,
                'amount_cents' => 490, 'free_from_cents' => null, 'currency' => 'EUR',
            ]);
            $lead = PublicContactRequest::create([
                'name' => "QA $label", 'email' => "$label@example.test", 'subject' => "Kontakt $label",
                'message' => "Frage $label", 'status' => $i <= 101 ? 'new' : 'completed',
                'email_delivery_error' => 'NOT-FOR-CLIENTS',
            ]);
            if ($i === 1) {
                DB::table('subscription_addon_purchases')->insert(['subscription_addon_id' => $addon->id, 'status' => 'active']);
                $sample = [
                    'key' => $key, 'coupon' => $coupon->id, 'addon' => $addon->id,
                    'lead' => $lead->id, 'shipping' => $shipping->id, 'tax' => $tax->id,
                ];
            }
        }

        return $sample;
    }
}
