<?php

namespace Tests\Feature;

use App\Models\AccountWarning;
use App\Models\CommerceOrder;
use App\Models\ContentReport;
use App\Models\MailDelivery;
use App\Models\MarketplaceProduct;
use App\Models\ModerationFlag;
use App\Models\PaymentCheckout;
use App\Models\Permission;
use App\Models\Post;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebsiteRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminListParityTest extends TestCase
{
    use RefreshDatabase;

    private function manager(string $permission): User
    {
        $this->withoutVite();
        Permission::findOrCreate($permission, 'web');
        $manager = User::factory()->create();
        $manager->givePermissionTo($permission);

        return $manager;
    }

    public function test_support_focus_preserves_the_page_boundary_and_respects_the_filtered_inbox(): void
    {
        $admin = $this->manager('support.tickets');
        $user = User::factory()->create();
        foreach (range(0, 101) as $index) {
            $ticket = SupportTicket::create([
                'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'subject' => 'Ticket '.$index, 'message' => 'Example', 'priority' => 'normal',
                'status' => $index ? 'open' : 'closed', 'category' => $index === 101 ? 'safety' : 'technical',
                'is_confidential' => $index === 101,
            ]);
            $ids[] = $ticket->id;
        }
        Sanctum::actingAs($admin);
        $url = '/api/v1/admin/support/tickets?per_page=25';
        $this->getJson($url.'&focus_ticket_id='.$ids[0])->assertOk()
            ->assertJsonPath('data.pagination.current_page', 5)->assertJsonPath('data.pagination.total', 101)
            ->assertJsonCount(1, 'data.tickets')->assertJsonPath('data.tickets.0.id', $ids[0]);
        $this->getJson($url.'&page=4')->assertOk()->assertJsonCount(25, 'data.tickets')
            ->assertJsonPath('data.tickets.24.id', $ids[1]);
        $this->getJson($url.'&focus_ticket_id='.$ids[101])->assertOk()
            ->assertJsonPath('data.pagination.current_page', 1)->assertJsonPath('data.tickets.0.id', $ids[100]);
        $this->getJson($url.'&page=5&status=open')->assertOk()
            ->assertJsonPath('data.pagination.current_page', 4)->assertJsonPath('data.pagination.total', 100)
            ->assertJsonPath('data.tickets.24.id', $ids[1]);
        $this->getJson($url.'&page=0')->assertUnprocessable();
        Sanctum::actingAs($user);
        $this->getJson($url.'&page=5')->assertForbidden();
    }

    public function test_moderation_counters_and_category_filter_include_all_pages(): void
    {
        $admin = $this->manager('moderation.manage');
        $post = Post::factory()->create(['user_id' => $admin->id]);
        foreach (range(0, 100) as $index) {
            $flag = ModerationFlag::create([
                'flaggable_type' => Post::class, 'flaggable_id' => $post->id, 'user_id' => $admin->id,
                'status' => 'open', 'severity' => 'high', 'categories' => [$index ? 'general' : 'older'],
            ]);
            $report = ContentReport::create([
                'reportable_type' => Post::class, 'reportable_id' => $post->id, 'reporter_id' => $admin->id,
                'reason' => 'spam', 'status' => $index ? 'open' : 'dismissed',
            ]);
            $warning = AccountWarning::create([
                'user_id' => $admin->id, 'moderation_flag_id' => $flag->id,
                'severity' => 'high', 'points' => 3, 'reason' => 'QA Warning '.$index,
            ]);
            $first ??= [$flag->id, $report->id, $warning->id];
        }
        $url = '/admin/moderation?flags_page=5&reports_page=5&warnings_page=5';
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->where('flags.0.id', $first[0])->where('reports.0.id', $first[1])->where('warnings.0.id', $first[2])
            ->where('warningSummary.open_flags', 101)->where('warningSummary.open_reports', 100)
            ->where('warningCategories', ['general', 'older']));
        $this->get($url.'&warnings_category=older&reports_status=open')->assertOk()->assertInertia(fn ($page) => $page
            ->where('pagination.warnings.total', 1)->where('pagination.warnings.current_page', 1)
            ->where('warnings.0.id', $first[2])->where('pagination.reports.current_page', 4)
            ->where('pagination.flags.current_page', 5));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_subscription_lists_keep_independent_pages_and_respect_the_user_context(): void
    {
        $admin = $this->manager('subscriptions.manage');
        $plan = SubscriptionPlan::firstOrFail();
        foreach (range(0, 100) as $index) {
            $user = User::factory()->create(['email' => "qa-account-{$index}@example.test"]);
            $subscription = $user->subscriptions()->create(['subscription_plan_id' => $plan->id, 'status' => 'active']);
            if ($index <= 50) {
                PaymentCheckout::create([
                    'user_id' => $user->id, 'subscription_plan_id' => $plan->id, 'provider' => 'bank_transfer',
                    'billing_interval' => 'monthly', 'amount_cents' => 1000, 'currency' => 'EUR',
                    'status' => 'awaiting_transfer', 'payment_reference' => 'QA-BANK-'.$index,
                ]);
            }
            $first ??= $subscription;
        }
        $url = '/admin/subscriptions?users_page=5&user_subscriptions_page=5&pending_transfers_page=3';
        $this->actingAs($admin)->get($url.'&user_query=qa-account-')->assertOk()->assertInertia(fn ($page) => $page
            ->where('pagination.users.total', 101)->has('users', 1)->where('pagination.user_subscriptions.total', 101)
            ->where('userSubscriptions.0.id', $first->id)->where('pagination.pending_transfers.total', 51)
            ->where('pendingBankTransfers.0.payment_reference', 'QA-BANK-0'));
        $this->get($url.'&user_id='.$first->user_id.'&pending_transfers_search=QA-BANK-50')->assertOk()
            ->assertInertia(fn ($page) => $page->where('pagination.users.total', 1)
                ->where('users.0.id', $first->user_id)->where('userSubscriptions.0.id', $first->id)
                ->where('pagination.user_subscriptions.total', 1)->where('pagination.pending_transfers.total', 1)
                ->where('pendingBankTransfers.0.payment_reference', 'QA-BANK-50'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_commerce_reaches_items_beyond_the_old_limits_and_exports_the_filtered_list(): void
    {
        $admin = $this->manager('subscriptions.manage');
        foreach (range(0, 100) as $index) {
            $product = MarketplaceProduct::create([
                'title' => 'Product '.$index, 'status' => $index ? 'published' : 'draft',
                'user_id' => $admin->id,
            ]);
            $oldProduct ??= $product;
            if ($index > 60) {
                continue;
            }
            $order = CommerceOrder::create([
                'invoice_number' => 'QA-ORDER-'.$index, 'status' => $index ? 'completed' : 'pending',
                'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'amount_cents' => 100,
                'currency' => 'EUR', 'guest_email' => 'qa-order@example.test',
            ]);
            $oldOrder ??= $order;
            $project = WebsiteRequest::create(['club_name' => 'QA-Web-'.$index, 'status' => 'new']);
            $oldProject ??= $project;
        }
        WebsiteRequest::create(['club_name' => 'QA-Private', 'status' => 'draft']);
        $query = '?products_page=6&orders_page=4&website_requests_page=4&seller_reports_page=6';
        $this->actingAs($admin)->get('/admin/commerce'.$query)->assertOk()
            ->assertInertia(fn ($page) => $page->where('products.0.id', $oldProduct->id)
                ->where('sellerReports.0.product_id', $oldProduct->id)
                ->where('orders.0.id', $oldOrder->id)->where('websiteRequests.0.id', $oldProject->id)
                ->where('pagination.products.total', 101)->where('pagination.website_requests.total', 61));
        $this->get('/admin/commerce?orders_search=QA-ORDER&orders_status=pending&products_page=6')
            ->assertOk()->assertInertia(fn ($page) => $page->where('pagination.orders.total', 1)
                ->where('orders.0.id', $oldOrder->id)->where('pagination.products.current_page', 6));
        $export = '?orders_search=QA-ORDER&orders_status=completed&orders_page=4';
        $web = $this->get('/admin/commerce/export.csv'.$export)->assertOk()->streamedContent();
        $this->assertStringContainsString('QA-ORDER-60', $web);
        $this->assertStringContainsString('QA-ORDER-1;', $web);
        $this->assertStringNotContainsString('QA-ORDER-0;', $web);
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/commerce'.$query)->assertOk()
            ->assertJsonPath('data.products.data.0.id', $oldProduct->id)
            ->assertJsonPath('data.orders.data.0.id', $oldOrder->id);
        $this->getJson('/api/v1/admin/commerce/catalog'.$query)->assertOk()
            ->assertJsonPath('data.website_requests.0.id', $oldProject->id);
        $csv = $this->get('/api/v1/admin/commerce/export'.$export.'&format=csv')->assertOk()->streamedContent();
        $this->assertSame($web, $csv);
    }

    public function test_mail_delivery_page_six_matches_the_web_result_and_filters_reset_the_page(): void
    {
        $manager = $this->manager('system.manage');
        foreach (range(0, 100) as $index) {
            $item = MailDelivery::create([
                'dedupe_key' => 'qa-list-'.$index, 'mail_type' => $index ? 'invoice.created' : 'invoice.status_updated',
                'recipient_email' => 'recipient-'.$index.'@example.test', 'status' => $index ? 'sent' : 'failed',
                'primary_category' => 'billing', 'context' => ['token' => 'placeholder-only'],
            ]);
            $first ??= $item;
        }
        $this->actingAs($manager)->get('/admin/mail-center?page=6')->assertOk()
            ->assertInertia(fn ($page) => $page->where('deliveries.total', 101)
                ->where('deliveries.data.0.id', $first->id)->has('deliveries.data', 1));
        Sanctum::actingAs($manager);
        $url = '/api/v1/admin/mail';
        $this->getJson($url)->assertOk()->assertJsonCount(100, 'data.deliveries')
            ->assertJsonPath('data.pagination.total', 101);
        $this->getJson($url.'?page=6&per_page=20')->assertOk()->assertJsonCount(1, 'data.deliveries')
            ->assertJsonPath('data.deliveries.0.id', $first->id)->assertDontSee('placeholder-only');
        $this->getJson($url.'?page=6&per_page=20&status=failed&type=invoice.status_updated')
            ->assertOk()->assertJsonPath('data.pagination.current_page', 1)
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.summary.total', 101)
            ->assertJsonPath('data.deliveries.0.id', $first->id);
        $this->getJson($url.'?page=0')->assertUnprocessable();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url.'?page=6')->assertForbidden();
    }
}
