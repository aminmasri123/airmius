<?php

namespace App\Services;

use App\Models\User;
use App\Support\Roles;

class NutritionPremiumFeatureService
{
    public function capabilities(?User $user): array
    {
        $available = $user ? $this->canViewMicronutrients($user) : false;

        return [
            'micronutrients' => [
                'available' => $available,
                'requires_premium' => ! $available,
                'access_reason' => $available
                    ? null
                    : 'Vitamine und Mineralstoffe sind ab dem ersten Premium-Modell für Sportler, Coaches und Vereine verfügbar.',
            ],
        ];
    }

    public function canViewMicronutrients(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        $hasPaidUserPlan = $user->subscriptions()
            ->grantingAccess()
            ->whereHas('plan', fn ($query) => $query
                ->where(function ($priceQuery): void {
                    $priceQuery
                        ->where('monthly_price_cents', '>', 0)
                        ->orWhere('yearly_price_cents', '>', 0);
                }))
            ->exists();

        if ($hasPaidUserPlan) {
            return true;
        }

        return $user->clubs()
            ->whereHas('currentSubscription', fn ($query) => $query
                ->grantingAccess()
                ->whereHas('plan', fn ($planQuery) => $planQuery
                    ->where(function ($priceQuery): void {
                        $priceQuery
                            ->where('monthly_price_cents', '>', 0)
                            ->orWhere('yearly_price_cents', '>', 0);
                    })))
            ->exists();
    }

    // A non-premium edit never received the stored micronutrients. Preserve
    // unambiguous matches, scaling only a single measured product in the same unit.
    public function restoreHiddenNutrients(array $items, array $original, User $user): array
    {
        if (! $items || ! array_filter(array_column($original, 'micronutrients'))
            || $this->canViewMicronutrients($user)) {
            return $items;
        }

        foreach ($items as $index => $item) {
            $previous = $original[$index] ?? null;
            if (empty($previous['micronutrients']) || $item['name'] === ''
                || $item['name'] !== ($previous['name'] ?? null)) {
                continue;
            }

            $from = (string) ($previous['amount'] ?? '');
            if ($from === $item['amount']) {
                $items[$index]['micronutrients'] = $previous['micronutrients'];

                continue;
            }

            $pattern = '/^(\d+(?:[.,]\d+)?)\s*(g|ml)$/iD';
            if (count($items) !== 1 || count($original) !== 1
                || ! preg_match($pattern, $from, $before)
                || ! preg_match($pattern, $item['amount'], $after)
                || strcasecmp($before[2], $after[2]) !== 0) {
                continue;
            }
            $oldAmount = (float) str_replace(',', '.', $before[1]);
            $newAmount = (float) str_replace(',', '.', $after[1]);
            if ($oldAmount <= 0 || $newAmount <= 0) {
                continue;
            }
            $scaled = [];
            foreach ($previous['micronutrients'] as $nutrient) {
                $amount = round((float) ($nutrient['amount'] ?? 0) * $newAmount / $oldAmount, 2);
                if ($amount > 0 && $amount <= 1000000) {
                    $scaled[] = ['amount' => $amount] + $nutrient;
                }
            }
            $items[$index]['micronutrients'] = $scaled;
        }

        return $items;
    }

    public function filterProduct(array $product, ?User $user): array
    {
        if ($this->canViewMicronutrients($user)) {
            return $product;
        }

        unset($product['micronutrients']);

        return $product;
    }

    public function filterItems(array $items, ?User $user): array
    {
        return $items === [] ? [] : self::visibleItems($items, $this->canViewMicronutrients($user));
    }

    public static function visibleItems(array $items, bool $visible): array
    {
        if ($visible) {
            return $items;
        }

        return collect($items)
            ->map(function ($item) {
                if (is_array($item)) {
                    unset($item['micronutrients']);
                }

                return $item;
            })
            ->values()
            ->all();
    }
}
