<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Club;
use App\Models\CommerceOrder;
use App\Models\Invoice;
use App\Models\OutfitSubscription;
use App\Models\Permission;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\OutfitInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\AdminInvoiceWindow;
use Tests\TestCase;

final class AdminInvoiceWindowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['language' => 'de']);
        $this->admin->givePermissionTo(Permission::findOrCreate('billing.manage', 'web'));
        $this->actingAs($this->admin);
        Sanctum::actingAs($this->admin);
        $this->headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/admin/invoices')),
        ];
    }

    private function web(int $page): array
    {
        return $this->get('/admin/invoices?page='.$page, $this->headers)->assertOk()->json('props');
    }

    private function api(int $page): array
    {
        return $this->getJson('/api/v1/admin/backoffice?include_directory=0&page='.$page)->assertOk()->json('data');
    }

    public function test_results_and_totals_survive_ties_across_page_boundaries_and_last_page_removal(): void
    {
        AdminInvoiceWindow::insert($this->admin, 51);
        $expected = [
            'count' => 204, 'open' => 127, 'paid' => 77, 'overdue' => 25, 'revenue' => '373,37 EUR',
        ];
        $seen = [];
        for ($page = 1; $page <= 9; $page++) {
            $web = $this->web($page);
            $app = $this->api($page);
            $this->assertSame($expected, $web['summary']);
            $this->assertSame($expected, $app['billing_summary']);
            $ids = array_column($web['invoices']['data'], 'id');
            $this->assertSame($ids, array_column($app['invoices'], 'id'));
            $this->assertCount($page === 9 ? 4 : 25, $ids);
            $this->assertEmpty(array_intersect($ids, $seen));
            array_push($seen, ...$ids);
        }
        $this->assertCount(204, array_unique($seen));
        $this->assertSame(9, $this->web(999)['invoices']['current_page']);
        $this->assertSame(9, $this->api(999)['pagination']['invoices']['current_page']);
        foreach (['invoices', 'subscription_invoices', 'commerce_orders', 'outfit_subscriptions'] as $table) {
            DB::table($table)->where('id', 1)->delete();
        }
        $this->assertSame(8, $this->web(9)['invoices']['current_page']);
        $this->assertCount(25, $this->api(9)['invoices']);
    }

    public function test_real_outfit_invoice_without_explicit_reference_is_counted_only_once(): void
    {
        $subscription = OutfitSubscription::create([
            'user_id' => $this->admin->id, 'monthly_price_cents' => 1234, 'payment_status' => 'paid',
        ]);
        $invoice = app(OutfitInvoiceService::class)->createPaidInvoice($subscription);
        $this->assertStringStartsWith('AIR-OUT-', $invoice->number);
        $this->assertSame(['membership-'.$invoice->id], array_column($this->web(1)['invoices']['data'], 'id'));
        $this->assertSame('12,34 EUR', $this->api(1)['billing_summary']['revenue']);
        $this->assertSame(1, $this->api(1)['billing_summary']['count']);
    }

    public function test_empty_billing_lists_keep_the_first_page_and_zero_revenue(): void
    {
        $web = $this->web(88);
        $app = $this->api(88);
        $this->assertSame(['count' => 0, 'open' => 0, 'paid' => 0, 'overdue' => 0, 'revenue' => '0,00 EUR'], $web['summary']);
        $this->assertSame($web['summary'], $app['billing_summary']);
        $this->assertSame(1, $web['invoices']['current_page']);
        $this->assertSame(1, $app['pagination']['invoices']['current_page']);
        $this->assertSame([], $app['invoices']);
    }

    public function test_outfit_duplicates_match_real_and_legacy_numbers_without_truncating_ids_or_folding_case(): void
    {
        $service = app(OutfitInvoiceService::class);
        $attributes = ['user_id' => $this->admin->id, 'monthly_price_cents' => 100, 'payment_status' => 'paid'];
        $first = OutfitSubscription::create($attributes + ['payment_reference' => '0']);
        DB::table('outfit_subscriptions')->where('id', $first->id)->update(['id' => 1234567]);
        $long = $service->createPaidInvoice(OutfitSubscription::findOrFail(1234567));
        $this->assertStringEndsWith('-1234567', $long->number);

        $legacy = OutfitSubscription::create($attributes);
        $service->createPaidInvoice($legacy)->update(['number' => 'Outfit-Abo #'.$legacy->id]);
        $foreign = OutfitSubscription::create($attributes);
        $service->createPaidInvoice($foreign)->update(['number' => 'Outfit subscription #'.$foreign->id]);
        $lower = OutfitSubscription::create($attributes + ['payment_reference' => 'ref-case']);
        $service->createPaidInvoice($lower);
        OutfitSubscription::create($attributes + ['payment_reference' => 'REF-CASE']);
        $web = $this->web(1);
        $this->assertSame(5, $web['summary']['count']);
        $this->assertSame('5,00 EUR', $web['summary']['revenue']);
        $this->assertSame($web['summary'], $this->api(1)['billing_summary']);
    }

    public function test_summaries_do_not_add_different_currencies_or_count_refunds(): void
    {
        AdminInvoiceWindow::insert($this->admin, 2);
        DB::table('commerce_orders')->where('invoice_number', 'COM-1')->update(['currency' => 'USD']);
        DB::table('commerce_orders')->where('invoice_number', 'COM-2')->update(['status' => 'refunded']);
        $web = $this->web(1);
        $this->assertSame('12,34 EUR · 1,03 USD', $web['summary']['revenue']);
        $this->assertSame(2, $web['summary']['paid']);
        $this->assertSame($web['summary'], $this->api(1)['billing_summary']);
    }

    public function test_app_lookup_mode_does_not_send_unrelated_accounts_and_keeps_old_clients_working(): void
    {
        $external = User::factory()->create(['email' => 'third-party@example.test']);
        $club = Club::factory()->create(['owner_id' => $external->id]);
        $legacy = $this->getJson('/api/v1/admin/backoffice')->assertOk()->json('data');
        $this->assertContains($external->email, array_column($legacy['users'], 'email'));
        $this->assertContains($club->id, array_column($legacy['clubs'], 'id'));
        $current = $this->api(1);
        $this->assertSame([], $current['users']);
        $this->assertSame([], $current['clubs']);
        $this->assertStringNotContainsString($external->email, json_encode($current));
        $this->getJson('/api/v1/admin/backoffice?lookup=users&q=third-party')->assertOk()
            ->assertJsonPath('data.0.id', $external->id);
        $this->getJson('/api/v1/admin/backoffice?include_directory=nonsense')->assertUnprocessable();
    }

    public function test_reading_one_page_loads_only_the_visible_records_and_the_separate_subscription_page(): void
    {
        $sampling = getenv('QA_INVOICE_METRICS') === '1';
        $groups = $sampling ? 500 : 50;
        AdminInvoiceWindow::insert($this->admin, $groups);
        $this->web(1);
        $this->api(1);
        $loaded = 0;
        foreach ([Invoice::class, SubscriptionInvoice::class, CommerceOrder::class, OutfitSubscription::class] as $model) {
            $model::retrieved(function () use (&$loaded) {
                $loaded++;
            });
        }
        $peakRows = [];
        foreach (['web', 'api'] as $client) {
            $samples = [];
            for ($i = 0; $i < ($sampling ? 20 : 2); $i++) {
                $page = $i % 2 ? (int) ceil(4 * $groups / 25) : 1;
                $loaded = 0;
                DB::flushQueryLog();
                DB::enableQueryLog();
                $start = hrtime(true);
                try {
                    $data = $this->{$client}($page);
                    $time = (hrtime(true) - $start) / 1e6;
                    $queries = DB::getQueryLog();
                } finally {
                    DB::disableQueryLog();
                }
                $list = $client === 'web' ? $data['invoices']['data'] : $data['invoices'];
                $this->assertCount(25, $list);
                $this->assertEquals($groups * 4, ($data['summary']['count'] ?? $data['billing_summary']['count']));
                $samples[] = [
                    'ms' => round($time, 2), 'db_ms' => round(array_sum(array_column($queries, 'time')), 2),
                    'queries' => count($queries), 'models' => $loaded, 'bytes' => strlen(json_encode($list)),
                ];
            }
            $peakRows[$client] = max(array_column($samples, 'models'));
            if ($sampling) {
                foreach (array_keys($samples[0]) as $field) {
                    $values = array_column($samples, $field);
                    sort($values);
                    fwrite(STDERR, sprintf("%s %s median=%s p95=%s max=%s\n",
                        $client, $field, ($values[9] + $values[10]) / 2, $values[18], $values[19]));
                }
            }
        }
        $this->assertLessThanOrEqual(25, $peakRows['web']);
        $this->assertLessThanOrEqual(75, $peakRows['api']);
    }
}
