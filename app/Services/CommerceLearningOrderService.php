<?php

namespace App\Services;

use App\Models\CommerceOrder;
use App\Models\CommerceOrderItem;
use App\Models\LearningCoupon;
use App\Models\LearningEnrollment;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Services\Learning\LearningEnrollmentService;
use Illuminate\Validation\ValidationException;

class CommerceLearningOrderService
{
    public function __construct(private readonly LearningEnrollmentService $learningEnrollment) {}

    public function applyCoupon(MarketplaceProduct $product, array $quote, ?string $code): array
    {
        if (! $product->learning_course_id || blank($code)) {
            return $quote;
        }

        $coupon = LearningCoupon::query()
            ->where('learning_course_id', $product->learning_course_id)
            ->where('code', strtoupper(trim($code)))
            ->first();

        if (! $coupon || ! $coupon->isRedeemable()) {
            throw ValidationException::withMessages(['coupon_code' => __('learning.errors.coupon_invalid')]);
        }

        $oldItemGross = max(0, (int) ($quote['item_gross_cents'] ?? $quote['gross_cents'] ?? 0));
        $discount = $coupon->discountFor($oldItemGross);
        $newItemGross = max(0, $oldItemGross - $discount);
        $ratio = $oldItemGross > 0 ? $newItemGross / $oldItemGross : 1;

        $quote['item_gross_cents'] = $newItemGross;
        $quote['item_net_cents'] = (int) round((int) ($quote['item_net_cents'] ?? $quote['net_cents'] ?? 0) * $ratio);
        $quote['item_tax_cents'] = max(0, $newItemGross - $quote['item_net_cents']);
        $quote['gross_cents'] = $newItemGross + (int) ($quote['shipping_gross_cents'] ?? 0);
        // The payment checkout requires a positive total. Reject it before the order is persisted.
        if ($quote['gross_cents'] <= 0) {
            throw ValidationException::withMessages(['coupon_code' => __('commerce.validation.free_checkout')]);
        }
        $quote['net_cents'] = $quote['item_net_cents'] + (int) ($quote['shipping_net_cents'] ?? 0);
        $quote['tax_cents'] = $quote['item_tax_cents'] + (int) ($quote['shipping_tax_cents'] ?? 0);
        $quote['learning_coupon'] = [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'discount_cents' => $discount,
        ];

        return $quote;
    }

    public function grantAccessForOrder(CommerceOrder $order): void
    {
        $user = $order->user_id
            ? User::query()->find($order->user_id)
            : User::query()->where('email', strtolower((string) $order->guest_email))->first();

        if (! $user) {
            return;
        }

        $order->loadMissing('items.orderable');

        foreach ($order->items as $item) {
            if (! $item->orderable instanceof MarketplaceProduct || ! $item->orderable->learning_course_id) {
                continue;
            }

            $item->orderable->loadMissing('learningCourse');
            if ($item->orderable->learningCourse) {
                $this->learningEnrollment->activate($user, $item->orderable->learningCourse, 'commerce', true);
            }
        }

        $couponId = data_get($order->payload, 'pricing.learning_coupon.id');
        if ($couponId) {
            LearningCoupon::query()->whereKey($couponId)->increment('redeemed_count');
        }
    }

    public function revokeAccessForOrder(CommerceOrder $order, string $previousStatus, string $status): void
    {
        // Unpaid orders granted no access. A later refund must not revoke it a second time.
        if ($previousStatus !== 'completed') {
            return;
        }

        $userId = $order->user_id ?: User::query()
            ->where('email', strtolower((string) $order->guest_email))
            ->value('id');

        if (! $userId) {
            return;
        }

        $courseIds = $this->productsForOrder($order)
            ->pluck('learning_course_id')
            ->filter()
            ->unique()
            ->values();

        if ($courseIds->isEmpty()) {
            return;
        }

        // One enrollment can be backed by multiple listings and cart purchases.
        // Match each course separately so unrelated items in the same cart are still revoked.
        $otherPurchases = CommerceOrder::query()
            ->where('user_id', $userId)
            ->whereKeyNot($order->getKey())
            ->whereIn('type', ['marketplace_product', 'marketplace_cart'])
            ->where('status', 'completed');

        $purchasedCourses = MarketplaceProduct::query()
            ->select('learning_course_id')
            ->whereIn('learning_course_id', $courseIds)
            ->where(function ($query) use ($otherPurchases) {
                $query->whereIn('id', (clone $otherPurchases)
                    ->where('orderable_type', MarketplaceProduct::class)
                    ->select('orderable_id'))
                    ->orWhereIn('id', CommerceOrderItem::query()
                        ->where('orderable_type', MarketplaceProduct::class)
                        ->whereIn('commerce_order_id', (clone $otherPurchases)->select('id'))
                        ->select('orderable_id'));
            });

        LearningEnrollment::query()
            ->where('user_id', $userId)
            ->whereIn('status', ['active', 'left'])
            ->whereIn('learning_course_id', $courseIds)
            ->whereNotIn('learning_course_id', $purchasedCourses)
            ->update([
                'status' => $status,
                'completed_at' => null,
            ]);
    }

    public function productsForOrder(CommerceOrder $order)
    {
        $order->loadMissing('items.orderable');

        return collect([$order->orderable])
            ->concat($order->items->pluck('orderable'))
            ->filter(fn ($item) => $item instanceof MarketplaceProduct && $item->learning_course_id)
            ->values();
    }
}
