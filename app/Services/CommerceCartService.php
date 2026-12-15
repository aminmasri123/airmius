<?php

namespace App\Services;

use App\Models\CommerceCart;
use App\Models\CommerceCartItem;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductInventory;
use App\Models\SubscriptionCoupon;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CommerceCartService
{
    public function __construct(private MarketplacePricingService $pricing) {}

    public function cartFor(User $user): CommerceCart
    {
        return CommerceCart::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => 'EUR'],
        );
    }

    public function resourceFor(User $user, array $shippingAddress, array $customer = [], ?string $couponCode = null): array
    {
        $cart = $this->cartFor($user)->load('items.product');

        return $this->resourceForCart($cart, $shippingAddress, $customer, $couponCode);
    }

    public function resourceForCart(CommerceCart $cart, array $shippingAddress, array $customer = [], ?string $couponCode = null): array
    {
        $summary = $cart->items->isNotEmpty()
            ? $this->quote($cart, $shippingAddress, $customer)
            : [
                'item_gross_cents' => 0,
                'shipping_cents' => 0,
                'net_cents' => 0,
                'tax_cents' => 0,
                'amount_cents' => 0,
                'currency' => 'EUR',
                'items' => [],
            ];
        $summary = $this->applyCoupon($summary, $couponCode);
        return $this->resourceFromSummary($cart, $summary);
    }

    public function quoteToken(CommerceCart $cart, array $summary): string
    {
        $lines = [];
        foreach ($summary['items'] as $item) {
            $quote = $item['quote'];
            $lines[] = [
                $item['cart_item']->id, $item['product']->id, $item['cart_item']->variant_key ?? '',
                $item['quantity'], $item['product']->price_cents, $quote['currency'],
                $quote['item_gross_cents'], $quote['shipping_gross_cents'] ?? 0, $quote['tax_cents'],
            ];
        }
        sort($lines);

        return hash_hmac('sha256', json_encode([
            $cart->id, $cart->items->count(), $lines, $summary['currency'],
            $summary['coupon_code'] ?? null, $summary['discount_cents'] ?? 0,
            $summary['shipping_cents'], $summary['tax_cents'], $summary['amount_cents'],
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function resourceFromSummary(CommerceCart $cart, array $summary): array
    {
        $summaryForClient = $summary;
        unset($summaryForClient['items']);

        // Keep unavailable rows removable without adding them to the quote.
        $quoted = array_column($summary['items'], 'cart_item');
        $unavailable = $cart->items
            ->reject(fn (CommerceCartItem $item) => in_array($item, $quoted, true))
            ->map(fn (CommerceCartItem $item) => [
                'id' => $item->id,
                'quantity' => (int) $item->quantity,
                'available' => false,
                'product' => ['title' => $item->product?->status === 'published' && $item->product->moderation_status === 'approved'
                    ? $item->product->title : null],
            ]);

        return [
            'id' => $cart->id,
            'items_count' => $cart->items->count(),
            'quote_token' => $this->quoteToken($cart, $summary),
            'items' => collect($summary['items'] ?? [])->map(function (array $summaryItem) {
                /** @var CommerceCartItem $item */
                $item = $summaryItem['cart_item'];
                /** @var MarketplaceProduct $product */
                $product = $summaryItem['product'];
                $quote = $summaryItem['quote'];

                return [
                    'id' => $item->id,
                    'quantity' => (int) $summaryItem['quantity'],
                    'variant_key' => $item->variant_key,
                    'line_total_cents' => (int) ($quote['item_gross_cents'] ?? ((int) $product->price_cents * (int) $summaryItem['quantity'])),
                    'product' => [
                        'id' => $product->id,
                        'title' => $product->title,
                        'description' => $product->description,
                        'category' => $product->category,
                        'sku' => $product->sku,
                        'image_url' => $product->image_url,
                        'price_cents' => $product->price_cents,
                        'currency' => $product->currency,
                        'stock_quantity' => $summaryItem['max_quantity'],
                        'show_url' => route('auth.commerce.products.show', $product),
                    ],
                ];
            })->concat($unavailable)->values(),
            'summary' => $summaryForClient,
        ];
    }

    public function quote(CommerceCart $cart, array $shippingAddress, array $customer): array
    {
        $items = [];
        $currency = 'EUR';
        $itemGross = 0;
        $shipping = 0;
        $net = 0;
        $tax = 0;
        $commission = 0;
        $country = strtoupper((string) ($shippingAddress['country'] ?? 'DE'));
        $taxRate = 0.0;

        foreach ($cart->items as $cartItem) {
            try {
                $product = $cartItem->product?->forVariant($cartItem->variant_key);
            } catch (ValidationException $exception) {
                if (! isset($exception->errors()['variant_key'])) {
                    throw $exception;
                }
                continue;
            }
            $quantity = max(1, (int) $cartItem->quantity);
            if (! $product || $product->status !== 'published' || $product->moderation_status !== 'approved' || ! $this->hasSellableStock($product, $country, $quantity)) {
                continue;
            }

            $inventories = $this->availableInventories($product, $country);
            $fulfillmentInventory = $inventories->first(fn ($row) => $row->availableQuantity() >= $quantity);
            $maxQuantity = $product->manages_stock && ! $product->isDigitalDelivery() && $product->offer_type !== 'service'
                ? ($inventories->max(fn ($row) => $row->availableQuantity()) ?? $product->availableDirectStock())
                : null;
            $quote = $this->pricing->quote($product, $country, 'cart', [
                ...$shippingAddress,
                'origin_country' => $fulfillmentInventory?->warehouse?->country_code,
            ], $customer);
            $quote['variant_key'] = $cartItem->variant_key ?? '';
            $quote['item_gross_cents'] *= $quantity;
            $quote['item_net_cents'] *= $quantity;
            $quote['item_tax_cents'] *= $quantity;
            $quote['gross_cents'] = ($quote['item_gross_cents'] ?? 0) + ($quote['shipping_gross_cents'] ?? 0);
            $quote['net_cents'] = ($quote['item_net_cents'] ?? 0) + ($quote['shipping_net_cents'] ?? 0);
            $quote['tax_cents'] = ($quote['item_tax_cents'] ?? 0) + ($quote['shipping_tax_cents'] ?? 0);
            $quote['fulfillment_inventory'] = $fulfillmentInventory ? [
                'id' => $fulfillmentInventory->id,
                'variant_key' => $cartItem->variant_key,
                'commerce_warehouse_id' => $fulfillmentInventory->commerce_warehouse_id,
                'country_code' => $fulfillmentInventory->country_code,
            ] : null;
            $currency = $quote['currency'] ?? $currency;
            $taxRate = max($taxRate, (float) ($quote['tax_rate'] ?? 0));

            $itemGross += (int) $quote['item_gross_cents'];
            $shipping += (int) ($quote['shipping_gross_cents'] ?? 0);
            $net += (int) ($quote['net_cents'] ?? 0);
            $tax += (int) ($quote['tax_cents'] ?? 0);
            $commission += $this->pricing->commissionCents($product, (int) $quote['item_gross_cents']);
            $items[] = ['max_quantity' => $maxQuantity, 'cart_item' => $cartItem, 'product' => $product, 'quantity' => $quantity, 'quote' => $quote];
        }

        return [
            'items' => $items,
            'currency' => $currency,
            'tax_country' => $country,
            'tax_rate_percent' => $taxRate,
            'item_gross_cents' => $itemGross,
            'shipping_cents' => $shipping,
            'shipping_gross_cents' => $shipping,
            'net_cents' => $net,
            'tax_cents' => $tax,
            'amount_cents' => $itemGross + $shipping,
            'gross_cents' => $itemGross + $shipping,
            'commission_cents' => $commission,
        ];
    }

    public function quoteWithQuantity(array $quote, int $quantity): array
    {
        $quantity = max(1, $quantity);

        $quote['item_gross_cents'] = (int) ($quote['item_gross_cents'] ?? $quote['gross_cents'] ?? 0) * $quantity;
        $quote['item_net_cents'] = (int) ($quote['item_net_cents'] ?? $quote['net_cents'] ?? 0) * $quantity;
        $quote['item_tax_cents'] = (int) ($quote['item_tax_cents'] ?? $quote['tax_cents'] ?? 0) * $quantity;
        $quote['gross_cents'] = $quote['item_gross_cents'] + (int) ($quote['shipping_gross_cents'] ?? 0);
        $quote['net_cents'] = $quote['item_net_cents'] + (int) ($quote['shipping_net_cents'] ?? 0);
        $quote['tax_cents'] = $quote['item_tax_cents'] + (int) ($quote['shipping_tax_cents'] ?? 0);

        return $quote;
    }

    public function applyCoupon(array $summary, ?string $code, bool $reserve = false): array
    {
        if (blank($code)) {
            return $summary;
        }

        $query = SubscriptionCoupon::query()->where('scope', 'marketplace')
            ->where('code', strtoupper(trim($code)));
        $coupon = ($reserve ? $query->lockForUpdate() : $query)->first();
        $subtotal = (int) $summary['item_gross_cents'];
        $discount = $coupon?->discountFor($subtotal) ?? 0;
        if (! $coupon?->isRedeemable() || $discount <= 0
            || ($coupon->type === 'fixed' && $summary['currency'] !== 'EUR')) {
            throw ValidationException::withMessages(['coupon_code' => __('subscription.validation.coupon_invalid')]);
        }
        if ($discount >= $summary['amount_cents']) {
            throw ValidationException::withMessages(['coupon_code' => __('commerce.validation.free_checkout')]);
        }

        $processed = 0;
        $allocated = 0;
        $summary['commission_cents'] = 0;
        foreach ($summary['items'] as &$item) {
            $quote = &$item['quote'];
            $gross = (int) $quote['item_gross_cents'];
            $processed += $gross;
            $nextAllocation = (int) round($processed * $discount / $subtotal);
            $lineDiscount = $nextAllocation - $allocated;
            $allocated = $nextAllocation;
            $netDiscount = $gross > 0 ? (int) round($lineDiscount * $quote['item_net_cents'] / $gross) : 0;
            $taxDiscount = $lineDiscount - $netDiscount;
            $quote['item_gross_cents'] -= $lineDiscount;
            $quote['item_net_cents'] -= $netDiscount;
            $quote['item_tax_cents'] -= $taxDiscount;
            $quote['gross_cents'] -= $lineDiscount;
            $quote['net_cents'] -= $netDiscount;
            $quote['tax_cents'] -= $taxDiscount;
            $summary['net_cents'] -= $netDiscount;
            $summary['tax_cents'] -= $taxDiscount;
            $summary['commission_cents'] += $this->pricing->commissionCents($item['product'], $quote['item_gross_cents']);
        }
        unset($item, $quote);

        $summary['item_gross_cents'] -= $discount;
        $summary['gross_cents'] -= $discount;
        $summary['amount_cents'] -= $discount;
        $summary['discount_cents'] = $discount;
        $summary['coupon_code'] = $coupon->code;
        if ($reserve) {
            $coupon->increment('redeemed_count');
        }

        return $summary;
    }

    public function hasSellableStock(MarketplaceProduct $product, ?string $country = null, int $quantity = 1): bool
    {
        if (! $product->shopAcceptsOrders()) {
            return false;
        }

        if (in_array($product->offer_type, ['online_course', 'training_plan', 'service'], true) || $product->product_type === 'digital') {
            return true;
        }

        if (! $product->isAvailableForCountry($country)) {
            return false;
        }

        if (! (bool) $product->manages_stock) {
            return true;
        }

        if ($product->inventories()->exists()) {
            return $this->fulfillmentInventoryFor($product, $country, $quantity) !== null;
        }

        return $product->sellableStockForCountry($country) >= max(1, $quantity);
    }

    public function fulfillmentInventoryFor(MarketplaceProduct $product, ?string $country, int $quantity): ?MarketplaceProductInventory
    {
        return $this->availableInventories($product, $country)
            ->first(fn (MarketplaceProductInventory $inventory) => $inventory->availableQuantity() >= max(1, $quantity));
    }

    private function availableInventories(MarketplaceProduct $product, ?string $country): \Illuminate\Support\Collection
    {
        if (! (bool) $product->manages_stock || $product->isDigitalDelivery()) {
            return collect();
        }

        return $product->inventories()
            ->with('warehouse:id,name,country_code,city,postal_code')
            ->availableForCountry(strtoupper((string) ($country ?: 'DE')))
            ->when($product->getAttribute('selected_variant_key') !== null, fn ($q) => $q->where('variant_key', $product->getAttribute('selected_variant_key')))
            ->orderBy('lead_time_days')
            ->orderBy('id')
            ->get();
    }
}
