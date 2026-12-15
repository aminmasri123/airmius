<?php

namespace App\Services\Subscriptions;

use App\Models\PaymentCheckout;
use App\Models\UserSubscription;
use App\Support\AdminListPages;
use Illuminate\Support\Collection;

final class AdminSubscriptionLists
{
    public static function users(AdminListPages $lists, int $userId = 0): Collection
    {
        return $lists->items(
            UserSubscription::query()
                ->with(['user:id,name,email', 'plan:id,name,target_actor'])
                ->when($userId, fn ($query) => $query->where('user_id', $userId)),
            'user_subscriptions',
            ['user.name', 'user.first_name', 'user.last_name', 'user.email', 'plan.name'],
            'status',
            25,
        );
    }

    public static function pendingTransfers(AdminListPages $lists): Collection
    {
        return $lists->items(
            PaymentCheckout::query()
                ->with(['user:id,name,email', 'club:id,name', 'plan:id,name'])
                ->where('provider', 'bank_transfer')
                ->where('status', 'awaiting_transfer')
                ->latest(),
            'pending_transfers',
            ['payment_reference', 'user.name', 'user.email', 'club.name', 'plan.name'],
            null,
            25,
        );
    }
}
