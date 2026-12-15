<?php

namespace Tests\Feature;

use App\Models\AdCampaign;
use App\Models\AdEvent;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCommerceAdReportTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/commerce/ad-report';

    private function manager(string $permission = 'subscriptions.manage'): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate($permission, 'web'));

        return $manager;
    }

    public function test_both_entrances_require_the_commerce_dashboard_permission(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        foreach ([User::factory()->create(), $this->manager('marketplace.manage')] as $user) {
            $this->actingAs($user, 'web')->get('/admin/commerce')->assertForbidden();
            Sanctum::actingAs($user);
            $this->getJson(self::API)->assertForbidden();
        }
    }

    public function test_no_campaign_and_invalid_filters(): void
    {
        Sanctum::actingAs($this->manager());
        $this->getJson(self::API)->assertOk()
            ->assertJsonPath('data.report.active', 0)
            ->assertJsonPath('data.report.budget_cents', 0)
            ->assertJsonCount(0, 'data.diagnostics')
            ->assertJsonCount(0, 'data.placements')
            ->assertJsonPath('data.pagination.total', 0);
        $this->getJson(self::API.'?campaigns_page=0&campaigns_search='.str_repeat('a', 201))
            ->assertUnprocessable()->assertJsonValidationErrors(['campaigns_page', 'campaigns_search']);
    }

    public function test_web_and_app_show_the_same_old_campaign_with_real_pacing_and_bounded_data(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00'));
        $manager = $this->manager();
        $old = AdCampaign::create([
            'name' => 'Älteste Kampagne', 'headline' => 'Laufgruppe', 'status' => 'active',
            'objective' => 'leads', 'placement' => 'feed', 'daily_budget_cents' => 10000,
            'impressions' => 123, 'clicks' => 4, 'spent_cents' => 5200, 'budget_cents' => 50000,
            'review_note' => 'secret-review', 'target_url' => 'https://example.test/secret-target',
            'audience' => ['locations' => ['secret-region'], 'age_min' => 18],
        ]);
        foreach (range(1, 100) as $index) {
            AdCampaign::create([
                'name' => 'Weitere '.$index, 'status' => 'paused', 'placement' => 'sidebar',
                'budget_cents' => 100, 'impressions' => 1,
            ]);
        }
        foreach (range(0, 30) as $ago) {
            $old->stats()->create(['date' => today()->subDays($ago), 'spent_cents' => 5000 - $ago]);
        }
        foreach ([
            ['impression', 0], ['impression', 29], ['click', 12], ['lead', 13], ['sale', 15],
            ['impression', 31], ['click', -1],
        ] as [$type, $ago]) {
            AdEvent::create([
                'ad_campaign_id' => $old->id, 'event_type' => $type, 'placement' => 'feed',
                'cost_cents' => 25, 'occurred_at' => now()->subDays($ago), 'session_hash' => 'secret-hash',
                'metadata' => ['private' => 'secret-data'], 'user_id' => $manager->id,
            ]);
        }

        $this->actingAs($manager);
        $first = $this->get('/admin/commerce')->assertOk()->viewData('page')['props'];
        $this->assertCount(20, $first['adDiagnostics']);
        $this->assertSame(
            collect($first['campaigns'])->pluck('id')->all(),
            collect($first['adDiagnostics'])->pluck('id')->all()
        );
        $filtered = $this->get('/admin/commerce?campaigns_page=6&campaigns_search=Laufgruppe&campaigns_status=active')
            ->assertOk()->viewData('page')['props'];
        $this->assertSame([$old->id], collect($filtered['adDiagnostics'])->pluck('id')->all());
        $this->assertSame(1, $filtered['pagination']['campaigns']['current_page']);

        $page = '?campaigns_page=6';
        $web = $this->get('/admin/commerce'.$page)
            ->assertOk()->viewData('page')['props'];
        $this->assertSame(6200, $web['adDiagnostics'][0]['allowed_spend_cents']);
        $this->assertSame($old->id, $web['adDiagnostics'][0]['id']);
        Sanctum::actingAs($manager);
        $response = $this->getJson(self::API.$page)->assertOk()
            ->assertJsonPath('data.pagination.total', 101)
            ->assertJsonPath('data.pagination.current_page', 6)
            ->assertJsonPath('data.report.active', 1)
            ->assertJsonPath('data.report.impressions', 223)
            ->assertJsonPath('data.report.clicks', 4)
            ->assertJsonPath('data.report.budget_cents', 60000)
            ->assertJsonPath('data.report.spent_cents', 5200)
            ->assertJsonPath('data.placements.0.ctr', 50)
            ->assertJsonPath('data.placements.0.cost_cents', 125)
            ->assertJsonPath('data.placements.0.sales', 1)
            ->assertJsonPath('data.placements.0.leads', 1)
            ->assertJsonPath('data.diagnostics.0.today_spent_cents', 5000)
            ->assertJsonPath('data.diagnostics.0.conversions_14d', 1)
            ->assertJsonPath('data.diagnostics.0.reasons', ['filter_locations', 'filter_age', 'conversions'])
            ->assertJsonCount(30, 'data.diagnostics.0.stats')
            ->assertJsonPath('data.diagnostics.0.stats.29.date', today()->subDays(29)->toDateString());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertStringNotContainsString('secret-', $response->getContent());
        $this->assertArrayNotHasKey('audience', $response->json('data.diagnostics.0'));
        $this->assertEquals($web['adReport'], $response->json('data.report'));
        $this->assertEquals($web['adPlacementReport'], $response->json('data.placements'));
        $this->assertEquals($web['adDiagnostics'][0], collect($response->json('data.diagnostics.0'))->only(array_keys($web['adDiagnostics'][0]))->all());

        $this->getJson(self::API.'?campaigns_page=6&campaigns_search=Laufgruppe&campaigns_status=active')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 1)->assertJsonPath('data.pagination.total', 1);
        $this->getJson(self::API.'?campaigns_search=Laufgruppe&campaigns_status=paused')->assertOk()
            ->assertJsonCount(0, 'data.diagnostics')->assertJsonPath('data.report.active', 1);

        DB::enableQueryLog();
        $this->getJson(self::API)->assertOk()->assertJsonCount(20, 'data.diagnostics');
        $events = collect(DB::getQueryLog())->filter(fn ($row) => str_contains($row['query'], 'ad_events'));
        DB::disableQueryLog();
        $this->assertCount(2, $events);
    }

    public function test_internal_campaigns_are_exempt_from_pacing_and_real_overruns_are_explained(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 12:00:00'));
        Sanctum::actingAs($this->manager());
        foreach ([false, true] as $internal) {
            $campaign = AdCampaign::create([
                'name' => 'Campaign', 'status' => 'active', 'is_internal' => $internal, 'force_priority' => $internal,
                'daily_budget_cents' => 10000, 'budget_cents' => 8000, 'spent_cents' => 8000,
                'starts_at' => $internal ? null : now()->addDay(),
            ]);
            $campaign->stats()->create(['date' => today(), 'spent_cents' => 8000]);
        }
        $this->getJson(self::API)->assertOk()
            ->assertJsonPath('data.diagnostics.0.allowed_spend_cents', null)
            ->assertJsonPath('data.diagnostics.0.reasons', ['internal_priority'])
            ->assertJsonPath('data.diagnostics.1.reasons', ['budget_exhausted', 'throttled', 'scheduled']);
    }
}
