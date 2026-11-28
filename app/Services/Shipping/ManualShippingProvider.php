<?php

namespace App\Services\Shipping;

use App\Models\CommerceOrder;
use App\Support\CarrierTracking;

class ManualShippingProvider implements ShippingProvider
{
    public function shipment(CommerceOrder $order, array $input): array
    {
        $carrier = CarrierTracking::normalizeCarrier($input['shipping_carrier'] ?? null);
        $number = CarrierTracking::trackingNumber($input['tracking_number'] ?? null);

        return [
            'shipping_status' => $input['shipping_status'],
            'shipping_carrier' => $carrier,
            'tracking_number' => $number,
            'tracking_url' => CarrierTracking::trackingUrl($carrier, $number, $input['tracking_url'] ?? null),
            'shipping_label_url' => $input['shipping_label_url'] ?? null,
        ];
    }
}
