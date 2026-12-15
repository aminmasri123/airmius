<?php

namespace App\Services\Subscriptions;

use App\Models\PaymentCheckout;
use App\Models\SubscriptionCoupon;
use Illuminate\Validation\ValidationException;

final class SubscriptionCheckoutDiscount
{
    /**
     * Call first inside the transaction that creates the checkout.
     *
     * @return array{0: ?SubscriptionCoupon, 1: int, 2: int}
     */
    public static function calculate(?string $code, int $amountCents): array
    {
        if (blank($code)) {
            return [null, 0, $amountCents];
        }

        $coupon = SubscriptionCoupon::query()
            ->where('scope', 'subscription')
            ->where('code', strtoupper(trim($code)))
            ->lockForUpdate()
            ->first();
        if (! $coupon || ! $coupon->isRedeemable()) {
            throw ValidationException::withMessages(['checkout' => __('subscription.validation.coupon_invalid')]);
        }

        // Open orders already promise the discount. Only a completed order
        // increments redeemed_count, while cancellation or failure frees the slot.
        if ($coupon->max_redemptions) {
            $open = PaymentCheckout::query()
                ->where('subscription_coupon_id', $coupon->id)
                ->whereIn('status', ['pending', 'awaiting_transfer'])
                ->count();
            if ($coupon->redeemed_count + $open >= $coupon->max_redemptions) {
                throw ValidationException::withMessages(['checkout' => __('subscription.validation.coupon_unavailable')]);
            }
        }

        $discount = $coupon->discountFor($amountCents);
        if ($discount >= $amountCents) {
            throw ValidationException::withMessages(['checkout' => __('subscription.validation.discount_full')]);
        }

        return [$coupon, $discount, $amountCents - $discount];
    }
}
