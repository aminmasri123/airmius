<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\User;
use App\Services\AdminCommerceDashboardPayloadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class AdminCommerceOssReportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));

        return $manager;
    }

    private function order(?string $country, string $currency, string $status = 'completed'): void
    {
        CommerceOrder::create([
            'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'status' => $status,
            'tax_country' => $country, 'currency' => $currency,
            'net_cents' => 1005, 'tax_cents' => 191, 'amount_cents' => 1196,
            'guest_email' => 'private@example.test',
        ]);
    }

    public function test_both_channels_show_distinct_country_and_currency_totals_without_order_details(): void
    {
        $manager = $this->admin();
        $this->order('FR', 'EUR');
        $this->order('DE', 'USD');
        $this->order('DE', 'EUR');
        $this->order('de', 'eur');
        $this->order('DE', 'EUR', 'pending');
        $this->order(null, 'EUR');
        $expected = [
            ['country' => 'DE', 'currency' => 'EUR', 'orders_count' => 2, 'net_cents' => 2010, 'tax_cents' => 382, 'gross_cents' => 2392],
            ['country' => 'DE', 'currency' => 'USD', 'orders_count' => 1, 'net_cents' => 1005, 'tax_cents' => 191, 'gross_cents' => 1196],
            ['country' => 'FR', 'currency' => 'EUR', 'orders_count' => 1, 'net_cents' => 1005, 'tax_cents' => 191, 'gross_cents' => 1196],
        ];
        $this->withoutVite()->actingAs($manager)->get('/admin/commerce')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('ossReport', $expected));

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/admin/commerce/catalog')->assertOk()
            ->assertJsonPath('data.can_view_commerce_reports', true)->assertJsonMissingPath('data.oss_report');
        $result = $this->getJson('/api/v1/admin/commerce/oss-report')
            ->assertOk()->assertExactJson(['data' => $expected])->assertDontSee('private@example.test');
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $this->head('/api/v1/admin/commerce/oss-report')->assertOk()->assertContent('');
    }

    public function test_report_is_grouped_in_the_database_even_for_a_large_order_history(): void
    {
        foreach (range(1, 10) as $batch) {
            DB::table('commerce_orders')->insert(array_fill(0, 100, [
                'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'status' => 'completed',
                'tax_country' => 'FR', 'currency' => 'EUR', 'amount_cents' => 115,
                'net_cents' => 100, 'tax_cents' => 15,
            ]));
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = app(AdminCommerceDashboardPayloadService::class)->ossReport();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('group by', strtolower($queries[0]['query']));
        $this->assertCount(1, $rows);
        $this->assertSame(1000, $rows[0]['orders_count']);
        $this->assertSame(115000, $rows[0]['gross_cents']);
    }

    public function test_additional_admin_sections_follow_web_permissions_and_revocation(): void
    {
        $url = '/api/v1/admin/commerce/';
        $this->getJson($url.'oss-report')->assertUnauthorized();
        $manager = $this->admin();
        $manager->givePermissionTo(Permission::findOrCreate('marketplace.manage', 'web'));
        Sanctum::actingAs($manager);
        $this->getJson($url.'oss-report')->assertOk()->assertExactJson(['data' => []]);
        $manager->revokePermissionTo('subscriptions.manage');
        $this->getJson($url.'catalog')->assertOk()->assertJsonMissingPath('data.can_view_commerce_reports');
        foreach (['oss-report', 'locations', 'ad-report', 'club-payouts'] as $path) {
            $this->getJson($url.$path)->assertForbidden();
        }
    }
}
