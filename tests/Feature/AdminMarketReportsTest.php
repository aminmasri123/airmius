<?php

namespace Tests\Feature;

use App\Models\CommerceAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\AdminMarketReportSamples;
use Tests\TestCase;

final class AdminMarketReportsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/commerce/catalog';

    private const WEB = '/admin/commerce?tab=reports';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
    }

    private function manager(string $permission = 'subscriptions.manage'): User
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate($permission, 'web'));

        return $manager;
    }

    public function test_both_reports_reach_an_older_entry_without_disclosing_raw_audit_snapshots(): void
    {
        $sample = AdminMarketReportSamples::create('older');
        $this->actingAs($this->manager());
        $query = 'seller_reports_page=6&audit_logs_page=6';
        $web = $this->get(self::WEB.'&'.$query)->assertOk();
        $web->assertInertia(fn ($page) => $page
            ->where('pagination.seller_reports.total', 101)->where('pagination.audit_logs.total', 101)
            ->where('sellerReports.0.title', $sample['oldest'])->where('sellerReports.0.low_stock', true)
            ->has('sellerReports.0.inventories', 1)->where('sellerReports.0.inventories.0.available_quantity', 1)
            ->where('sellerReports.0.inventories.0.warehouse_name', 'Lager Nord older')
            ->where('auditLogs.0.note', $sample['note'])->where('auditLogs.0.after.reference', 'REF-older')
            ->missing('auditLogs.0.before')->missing('auditLogs.0.after.manual_payment'));
        $api = $this->getJson(self::API.'?'.$query)->assertOk()
            ->assertJsonPath('data.pagination.seller_reports.total', 101)
            ->assertJsonPath('data.pagination.audit_logs.total', 101)
            ->assertJsonPath('data.audit_logs.0.after.amount_cents', 8900)
            ->assertJsonPath('data.audit_logs.0.after.currency', 'EUR')
            ->assertJsonMissingPath('data.audit_logs.0.before')
            ->assertJsonMissingPath('data.audit_logs.0.after.manual_payment');
        $this->assertSame($web->viewData('page')['props']['sellerReports'], $api->json('data.seller_reports'));
        $this->assertSame($web->viewData('page')['props']['auditLogs'], $api->json('data.audit_logs'));
        $this->assertSame('PRIVATE-BEFORE-older', CommerceAuditLog::oldest('id')->first()->before['tracking_number']);
    }

    public function test_report_filters_are_independent_and_clamp_stale_pages(): void
    {
        $sample = AdminMarketReportSamples::create('filter');
        $this->actingAs($this->manager());
        $query = http_build_query([
            'seller_reports_search' => 'Anbieter Süd', 'seller_reports_status' => 'archived',
            'seller_reports_page' => 6, 'audit_logs_search' => 'Prüfung', 'audit_logs_page' => 6,
        ]);
        $this->get(self::WEB.'&'.$query)->assertOk()->assertInertia(fn ($page) => $page
            ->where('pagination.seller_reports.current_page', 1)->where('pagination.audit_logs.total', 1)
            ->where('sellerReports.0.title', $sample['oldest'])->where('auditLogs.0.note', $sample['note']));
        $this->getJson(self::API.'?'.$query)->assertOk()
            ->assertJsonPath('data.pagination.seller_reports.total', 1)
            ->assertJsonPath('data.pagination.seller_reports.current_page', 1)
            ->assertJsonPath('data.pagination.audit_logs.current_page', 1)
            ->assertJsonPath('data.audit_logs.0.note', $sample['note'])
            ->assertJsonPath('data.seller_reports.0.title', $sample['oldest']);
        $this->getJson(self::API.'?seller_reports_search=absent&audit_logs_search=product.updated&per_page=3')
            ->assertOk()->assertJsonCount(0, 'data.seller_reports')->assertJsonCount(3, 'data.audit_logs')
            ->assertJsonMissingPath('data.audit_logs.0.after.reference');
        $this->getJson(self::API.'?seller_reports_search='.str_repeat('a', 201))
            ->assertUnprocessable()->assertJsonValidationErrors('seller_reports_search');
    }

    public function test_report_permissions_follow_the_existing_web_permission_and_revocation(): void
    {
        $limited = $this->manager('marketplace.manage');
        $this->actingAs($limited)->get(self::WEB)->assertForbidden();
        $this->getJson(self::API)->assertOk()->assertJsonMissingPath('data.seller_reports')
            ->assertJsonMissingPath('data.pagination.seller_reports')->assertJsonStructure(['data' => ['audit_logs']]);
        $manager = $this->manager();
        $this->actingAs($manager)->getJson(self::API)->assertOk()->assertJsonStructure(['data' => ['seller_reports']]);
        $manager->revokePermissionTo('subscriptions.manage');
        $this->actingAs($manager->fresh())->getJson(self::API)->assertForbidden();
        $this->get(self::WEB)->assertForbidden();
    }
}
