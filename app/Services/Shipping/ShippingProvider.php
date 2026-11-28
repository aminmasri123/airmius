<?php

namespace App\Services\Shipping;

use App\Models\CommerceOrder;

interface ShippingProvider
{
    /** Return provider-independent shipment fields; implementations own external API calls. */
    public function shipment(CommerceOrder $order, array $input): array;
}
