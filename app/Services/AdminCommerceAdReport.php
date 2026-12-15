<?php

namespace App\Services;

use App\Models\AdCampaign;
use App\Models\AdEvent;
use App\Support\AdminListPages;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class AdminCommerceAdReport
{
    public function __construct(private readonly AdminCommerceDashboardPayloadService $dashboard) {}

    public function data(Request $request): array
    {
        $lists = new AdminListPages($request);
        $campaigns = $lists->items(
            AdCampaign::query()
                ->select(['id', 'name', 'status', 'objective', 'placement', 'budget_cents', 'spent_cents',
                    'daily_budget_cents', 'clicks', 'impressions', 'starts_at', 'ends_at',
                    'is_internal', 'force_priority', 'audience'])
                ->with(['stats' => fn ($query) => $query->latest('date')->limit(30)]),
            'campaigns', ['name', 'headline'], 'status'
        );

        return [
            'report' => $this->dashboard->adReport(),
            'placements' => $this->placements(),
            'diagnostics' => $this->diagnostics($campaigns, includeStats: true),
            'pagination' => $lists->pages['campaigns'],
        ];
    }

    public function placements(): array
    {
        $now = now();

        return AdEvent::query()
            ->selectRaw("CASE WHEN placement IN ('feed', 'sidebar', 'marketplace_card', 'sponsor_section') THEN placement ELSE 'unknown' END AS surface")
            ->selectRaw("COUNT(CASE WHEN event_type = 'impression' THEN 1 END) AS impressions")
            ->selectRaw("COUNT(CASE WHEN event_type = 'click' THEN 1 END) AS clicks")
            ->selectRaw("COUNT(CASE WHEN event_type = 'lead' THEN 1 END) AS leads")
            ->selectRaw("COUNT(CASE WHEN event_type = 'sale' THEN 1 END) AS sales")
            ->selectRaw('SUM(cost_cents) AS cost_cents, SUM(value_cents) AS value_cents')
            ->whereBetween('occurred_at', [$now->copy()->subDays(30), $now])
            ->groupBy('surface')->orderBy('surface')
            ->get()
            ->map(fn ($row) => [
                'placement' => $row->surface,
                'impressions' => (int) $row->impressions,
                'clicks' => (int) $row->clicks,
                'leads' => (int) $row->leads,
                'sales' => (int) $row->sales,
                'ctr' => $row->impressions > 0 ? round($row->clicks * 100 / $row->impressions, 2) : 0,
                'cost_cents' => (int) $row->cost_cents,
                'value_cents' => (int) $row->value_cents,
            ])->all();
    }

    /** The paged campaigns already include their most recent daily stats. */
    public function diagnostics(Collection $campaigns, bool $includeStats = false): array
    {
        if ($campaigns->isEmpty()) {
            return [];
        }

        $now = now();
        $today = $now->copy()->startOfDay();
        $conversions = AdEvent::query()
            ->selectRaw('ad_campaign_id, COUNT(*) AS total')
            ->whereIn('ad_campaign_id', $campaigns->pluck('id'))
            ->whereBetween('occurred_at', [$now->copy()->subDays(14), $now])
            ->whereIn('event_type', ['lead', 'sale'])
            ->groupBy('ad_campaign_id')
            ->pluck('total', 'ad_campaign_id');

        return $campaigns->map(function (AdCampaign $campaign) use ($now, $today, $conversions, $includeStats) {
            $todaySpent = (int) $campaign->stats->first(fn ($stat) => $stat->date->isSameDay($today))?->spent_cents;
            $daily = (int) $campaign->daily_budget_cents;
            $allowed = null;
            $reasons = [];
            if ($campaign->status !== 'active') {
                $reasons[] = 'inactive';
            }
            if (! $campaign->is_internal && (int) $campaign->spent_cents >= (int) $campaign->budget_cents) {
                $reasons[] = 'budget_exhausted';
            }
            // Match CommerceCheckoutController::campaignPassesBudgetPacing.
            if (! $campaign->is_internal && $daily > 0) {
                $elapsed = max(1, $today->diffInMinutes($now));
                $allowed = (int) round($daily * min(1, $elapsed / 1440)) + max(100, (int) round($daily * 0.12));
                if ($todaySpent > $allowed) {
                    $reasons[] = 'throttled';
                }
            }
            if ($campaign->starts_at?->gt($now)) {
                $reasons[] = 'scheduled';
            }
            if ($campaign->ends_at?->lte($now)) {
                $reasons[] = 'ended';
            }

            // Only expose which types of audience criteria apply, never their values.
            $audience = $campaign->audience ?? [];
            foreach (['locations', 'excluded_locations', 'interests', 'excluded_interests', 'devices', 'languages', 'hours'] as $key) {
                if (filled($audience[$key] ?? null)) {
                    $reasons[] = 'filter_'.$key;
                }
            }
            if (filled($audience['age_min'] ?? null) || filled($audience['age_max'] ?? null)) {
                $reasons[] = 'filter_age';
            }

            $recent = (int) ($conversions[$campaign->id] ?? 0);
            if (in_array($campaign->objective, ['leads', 'sales'], true)) {
                $reasons[] = $recent ? 'conversions' : 'no_conversions';
            }
            if ($campaign->is_internal && $campaign->force_priority) {
                $reasons[] = 'internal_priority';
            }

            $row = [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'placement' => $campaign->placement ?: 'unknown',
                'status' => $campaign->status,
                'is_internal' => (bool) $campaign->is_internal,
                'force_priority' => (bool) $campaign->force_priority,
                'today_spent_cents' => $todaySpent,
                'daily_budget_cents' => $daily,
                'allowed_spend_cents' => $allowed,
                'reasons' => $reasons ?: ['no_restrictions'],
                'scheduled_for' => $campaign->starts_at?->gt($now) ? $campaign->starts_at->format('Y-m-d H:i T') : null,
                'conversions_14d' => $recent,
            ];
            if ($includeStats) {
                $row += [
                    'impressions' => (int) $campaign->impressions,
                    'clicks' => (int) $campaign->clicks,
                    'spent_cents' => (int) $campaign->spent_cents,
                    'budget_cents' => (int) $campaign->budget_cents,
                    'stats' => $campaign->stats->map(fn ($stat) => [
                        'date' => $stat->date->toDateString(),
                        'impressions' => (int) $stat->impressions,
                        'clicks' => (int) $stat->clicks,
                        'spent_cents' => (int) $stat->spent_cents,
                    ])->values()->all(),
                ];
            }

            return $row;
        })->values()->all();
    }
}
