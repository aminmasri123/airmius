<?php

namespace App\Services;

use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ClubFinanceSecurityService
{
    public const DEFAULT_FOUR_EYES_THRESHOLD_CENTS = 50000; // 500.00 EUR

    public const STEP_UP_TTL_SECONDS = 900; // 15 minutes

    public const SENSITIVE_ACTIONS = [
        'sepa_xml_export',
        'bank_account_update',
        'invoice_void_or_credit',
        'payout_approve',
        'finance_year_close',
    ];

    public function fourEyesThresholdCents(): int
    {
        return max(0, (int) config('airmius.finance_four_eyes_threshold_cents', self::DEFAULT_FOUR_EYES_THRESHOLD_CENTS));
    }

    public function requiresFourEyes(int $amountCents, string $action): bool
    {
        if (in_array($action, ['bank_account_update', 'finance_year_close'], true)) {
            return true;
        }

        return abs($amountCents) >= $this->fourEyesThresholdCents();
    }

    public function canApproveFourEyes(User $initiator, User $approver): bool
    {
        return (int) $initiator->getKey() !== (int) $approver->getKey();
    }

    public function verifyStepUpPassword(User $user, Club $club, string $password, string $action): array
    {
        if (! Hash::check($password, (string) $user->password)) {
            Log::warning('club.finance.step_up_failed', [
                'club_id' => $club->getKey(),
                'user_id' => $user->getKey(),
                'action' => $action,
            ]);

            return [
                'verified' => false,
                'expires_at' => null,
            ];
        }

        $expiresAt = now()->addSeconds(self::STEP_UP_TTL_SECONDS);
        Cache::put($this->stepUpCacheKey($user, $club), [
            'action' => $action,
            'verified_at' => now()->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
        ], self::STEP_UP_TTL_SECONDS);

        Log::info('club.finance.step_up_verified', [
            'club_id' => $club->getKey(),
            'user_id' => $user->getKey(),
            'action' => $action,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return [
            'verified' => true,
            'expires_at' => $expiresAt->toIso8601String(),
            'ttl_seconds' => self::STEP_UP_TTL_SECONDS,
        ];
    }

    public function hasActiveStepUp(User $user, Club $club): bool
    {
        return Cache::has($this->stepUpCacheKey($user, $club));
    }

    public function revokeStepUp(User $user, Club $club): void
    {
        Cache::forget($this->stepUpCacheKey($user, $club));
    }

    public function policySummary(User $user, Club $club): array
    {
        $cached = Cache::get($this->stepUpCacheKey($user, $club));

        return [
            'four_eyes_threshold_cents' => $this->fourEyesThresholdCents(),
            'sensitive_actions' => self::SENSITIVE_ACTIONS,
            'step_up_active' => is_array($cached),
            'step_up_expires_at' => is_array($cached) ? ($cached['expires_at'] ?? null) : null,
            'step_up_ttl_seconds' => self::STEP_UP_TTL_SECONDS,
        ];
    }

    private function stepUpCacheKey(User $user, Club $club): string
    {
        return sprintf('airmius:finance_step_up:club_%d:user_%d', $club->getKey(), $user->getKey());
    }
}
