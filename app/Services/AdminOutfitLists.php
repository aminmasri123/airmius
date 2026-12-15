<?php

namespace App\Services;

use App\Models\OutfitDelivery;
use App\Models\OutfitSubscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class AdminOutfitLists
{
    public static function pages(Request $request, bool $mobile = false): array
    {
        $input = $request->validate([
            'subscriptions_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'deliveries_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        // Existing mobile clients request neither page nor page size. Preserve their first batch.
        $size = $mobile ? ($input['per_page'] ?? null) : 25;
        $subscriptions = self::page(OutfitSubscription::query()
            ->with(['user:id,name,email', 'plan:id,name', 'sponsor:id,name', 'latestDelivery'])
            ->withCount('deliveries'), 'subscriptions_page', $input, $size ?? 100);
        $deliveries = self::page(OutfitDelivery::query()
            ->with(['subscription.user:id,name,email', 'subscription.plan:id,name']),
            'deliveries_page', $input, $size ?? 150);

        return [$subscriptions->getCollection(), $deliveries->getCollection(), [
            'subscriptions' => self::meta($subscriptions),
            'deliveries' => self::meta($deliveries),
        ]];
    }

    private static function page(Builder $query, string $key, array $input, int $size): LengthAwarePaginator
    {
        $page = (int) ($input[$key] ?? 1);
        $query->latest('id');
        $result = (clone $query)->paginate($size, ['*'], $key, $page);

        return $page > $result->lastPage()
            ? $query->paginate($size, ['*'], $key, $result->lastPage())
            : $result;
    }

    private static function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
