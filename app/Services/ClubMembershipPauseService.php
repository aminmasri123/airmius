<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubMembershipPause;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ClubMembershipPauseService
{
    public const DAYS_PER_MONTH_ALLOWANCE = 31;

    public function maxMonths(Club $club): int
    {
        return min(6, max(1, (int) ($club->member_pause_max_months ?: 1)));
    }

    public function maxDaysPerCalendarYear(Club $club): int
    {
        return $this->maxMonths($club) * self::DAYS_PER_MONTH_ALLOWANCE;
    }

    /**
     * @return Collection<int, array{id:int|null, paused_from:string, paused_until:string, reason:string|null}>
     */
    public function pausesForMember(Club $club, ?int $userId = null, ?int $externalMemberId = null): Collection
    {
        if (! Schema::hasTable('club_membership_pauses')) {
            return collect();
        }

        if (! $userId && ! $externalMemberId) {
            return collect();
        }

        return ClubMembershipPause::query()
            ->where('club_id', $club->id)
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->when(! $userId && $externalMemberId, fn ($query) => $query->where('club_external_member_id', $externalMemberId))
            ->orderByDesc('paused_from')
            ->get()
            ->map(fn (ClubMembershipPause $pause) => [
                'id' => $pause->id,
                'paused_from' => $pause->paused_from->toDateString(),
                'paused_until' => $pause->paused_until->toDateString(),
                'reason' => $pause->reason,
            ]);
    }

    public function assertWithinAnnualLimit(
        Club $club,
        CarbonInterface $pauseFrom,
        CarbonInterface $pauseUntil,
        ?int $userId = null,
        ?int $externalMemberId = null,
    ): void {
        $from = Carbon::parse($pauseFrom)->startOfDay();
        $until = Carbon::parse($pauseUntil)->startOfDay();
        $maxMonths = $this->maxMonths($club);
        $maxDays = $this->maxDaysPerCalendarYear($club);

        if ($until->lessThan($from)) {
            throw ValidationException::withMessages([
                'requested_pause_until' => 'Das Enddatum der Pause darf nicht vor dem Startdatum liegen.',
            ]);
        }

        $existing = $this->pausesForMember($club, $userId, $externalMemberId)
            ->map(fn (array $item) => [
                Carbon::parse($item['paused_from'])->startOfDay(),
                Carbon::parse($item['paused_until'])->startOfDay(),
            ])
            ->all();

        $allIntervals = [...$existing, [$from, $until]];

        for ($year = $from->year; $year <= $until->year; $year++) {
            $yearStart = Carbon::create($year, 1, 1)->startOfDay();
            $yearEnd = Carbon::create($year, 12, 31)->startOfDay();
            $usedDays = $this->overlappingDays($allIntervals, $yearStart, $yearEnd);

            if ($usedDays > $maxDays) {
                $alreadyUsed = $this->overlappingDays($existing, $yearStart, $yearEnd);
                $remaining = max(0, $maxDays - $alreadyUsed);
                throw ValidationException::withMessages([
                    'requested_pause_until' => "Das jährliche Pausen-Limit von {$maxMonths} Monat(en) für {$year} wäre überschritten (verbleibend: {$remaining} Tage).",
                ]);
            }
        }
    }

    public function recordPause(
        Club $club,
        CarbonInterface $pauseFrom,
        CarbonInterface $pauseUntil,
        ?int $userId = null,
        ?int $externalMemberId = null,
        ?int $membershipRequestId = null,
        ?string $reason = null,
        ?int $createdBy = null,
    ): ?ClubMembershipPause {
        if (! Schema::hasTable('club_membership_pauses')) {
            return null;
        }

        $from = Carbon::parse($pauseFrom)->toDateString();
        $until = Carbon::parse($pauseUntil)->toDateString();

        return ClubMembershipPause::query()->updateOrCreate(
            [
                'club_id' => $club->id,
                'user_id' => $userId,
                'club_external_member_id' => $externalMemberId,
                'paused_from' => $from,
                'paused_until' => $until,
            ],
            [
                'membership_request_id' => $membershipRequestId,
                'reason' => filled($reason) ? trim($reason) : null,
                'created_by' => $createdBy,
            ],
        );
    }

    /**
     * @return array{amount:float, paused_days:int, billable_days:int, total_days:int, note:string|null}
     */
    public function deductPausedDaysFromAmount(
        Club $club,
        float $baseAmount,
        CarbonInterface $periodStart,
        CarbonInterface $periodEnd,
        ?int $userId = null,
        ?int $externalMemberId = null,
    ): array {
        $start = Carbon::parse($periodStart)->startOfDay();
        $end = Carbon::parse($periodEnd)->startOfDay();
        $totalDays = $end->lessThan($start) ? 0 : (int) $start->diffInDays($end) + 1;

        if (! $club->member_pause_requests_enabled || $baseAmount <= 0 || $totalDays <= 0) {
            return [
                'amount' => round($baseAmount, 2),
                'paused_days' => 0,
                'billable_days' => $totalDays,
                'total_days' => $totalDays,
                'note' => null,
            ];
        }

        $intervals = $this->pausesForMember($club, $userId, $externalMemberId)
            ->map(fn (array $item) => [
                Carbon::parse($item['paused_from'])->startOfDay(),
                Carbon::parse($item['paused_until'])->startOfDay(),
            ])
            ->all();

        $pausedDays = $this->overlappingDays($intervals, $start, $end);
        if ($pausedDays <= 0) {
            return [
                'amount' => round($baseAmount, 2),
                'paused_days' => 0,
                'billable_days' => $totalDays,
                'total_days' => $totalDays,
                'note' => null,
            ];
        }

        $billableDays = max(0, $totalDays - $pausedDays);
        $adjustedCents = (int) round((int) round($baseAmount * 100) * $billableDays / $totalDays);
        $adjustedAmount = round($adjustedCents / 100, 2);

        return [
            'amount' => $adjustedAmount,
            'paused_days' => $pausedDays,
            'billable_days' => $billableDays,
            'total_days' => $totalDays,
            'note' => "Abzüglich {$pausedDays} Pausentage ({$billableDays} von {$totalDays} Tagen berechnet).",
        ];
    }

    /**
     * @param array<int, array{0:Carbon, 1:Carbon}> $intervals
     */
    public function overlappingDays(array $intervals, Carbon $windowStart, Carbon $windowEnd): int
    {
        $clipped = [];
        foreach ($intervals as [$start, $end]) {
            if ($end->lessThan($windowStart) || $start->greaterThan($windowEnd)) {
                continue;
            }
            $clipped[] = [
                $start->greaterThan($windowStart) ? $start->copy() : $windowStart->copy(),
                $end->lessThan($windowEnd) ? $end->copy() : $windowEnd->copy(),
            ];
        }

        if ($clipped === []) {
            return 0;
        }

        usort($clipped, fn (array $a, array $b) => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());

        $merged = [$clipped[0]];
        for ($i = 1, $count = count($clipped); $i < $count; $i++) {
            $lastIndex = count($merged) - 1;
            [$prevStart, $prevEnd] = $merged[$lastIndex];
            [$curStart, $curEnd] = $clipped[$i];
            if ($curStart->lessThanOrEqualTo($prevEnd->copy()->addDay())) {
                if ($curEnd->greaterThan($prevEnd)) {
                    $merged[$lastIndex][1] = $curEnd;
                }
            } else {
                $merged[] = [$curStart, $curEnd];
            }
        }

        $days = 0;
        foreach ($merged as [$start, $end]) {
            $days += (int) $start->diffInDays($end) + 1;
        }

        return $days;
    }
}
