<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class ClubOnboardingPreviewService
{
    /**
     * Compute prorated contribution preview and family bundle summary for guided onboarding.
     *
     * @param  array<int, array{name: string, is_minor?: bool, monthly_fee_cents: int}>  $members
     */
    public function buildPreview(string $startDate, array $members, float $familyDiscountPercent = 0.0): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $daysInMonth = $start->daysInMonth;
        $billableDays = max(1, ($daysInMonth - $start->day) + 1);

        $items = [];
        $totalRegularCents = 0;
        $totalProratedCents = 0;
        $requiresGuardianConsent = false;

        foreach ($members as $index => $member) {
            $monthlyFee = max(0, (int) ($member['monthly_fee_cents'] ?? 0));
            $isMinor = (bool) ($member['is_minor'] ?? false);
            if ($isMinor) {
                $requiresGuardianConsent = true;
            }

            $discountFactor = ($index > 0 && $familyDiscountPercent > 0)
                ? max(0.0, 1.0 - ($familyDiscountPercent / 100.0))
                : 1.0;

            $effectiveMonthly = (int) round($monthlyFee * $discountFactor);
            $prorated = (int) round(($effectiveMonthly * $billableDays) / $daysInMonth);

            $totalRegularCents += $effectiveMonthly;
            $totalProratedCents += $prorated;

            $items[] = [
                'name' => (string) ($member['name'] ?? 'Mitglied'),
                'is_minor' => $isMinor,
                'monthly_fee_cents' => $monthlyFee,
                'effective_monthly_fee_cents' => $effectiveMonthly,
                'prorated_first_month_cents' => $prorated,
                'billable_days' => $billableDays,
                'days_in_month' => $daysInMonth,
            ];
        }

        return [
            'start_date' => $start->toDateString(),
            'is_family_bundle' => count($members) > 1,
            'family_discount_percent' => $familyDiscountPercent,
            'requires_guardian_consent' => $requiresGuardianConsent,
            'total_regular_monthly_cents' => $totalRegularCents,
            'total_prorated_first_month_cents' => $totalProratedCents,
            'members' => $items,
        ];
    }
}
