<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminSubscriptionInvoiceSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_search_includes_older_invoices_and_preserves_filters_across_pages(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        $buyer = User::factory()->create(['email' => 'similar_a@example.test']);
        $other = User::factory()->create(['email' => 'similarba@example.test']);
        $club = Club::factory()->create(['name' => 'Westverein']);
        $plan = SubscriptionPlan::create([
            'slug' => 'invoice-search', 'target_actor' => 'verein', 'name' => 'QA Verein',
            'monthly_price_cents' => 950, 'yearly_price_cents' => 9500, 'currency' => 'EUR',
            'is_active' => true, 'is_public' => true, 'features' => [],
        ]);
        foreach (range(1, 52) as $index) {
            SubscriptionInvoice::create([
                'user_id' => $index === 1 ? $buyer->id : $other->id,
                'club_id' => $index === 1 ? $club->id : null,
                'subscription_plan_id' => $plan->id,
                'number' => sprintf('QA-%03d', $index), 'title' => 'QA',
                'amount_cents' => 950, 'status' => $index === 52 ? 'paid' : 'open',
                'payment_reference' => $index === 1 ? 'A%7' : 'A57',
            ]);
        }

        $index = 'admin.subscription-invoices.index';
        $this->actingAs($buyer)->get(route($index, ['search' => 'Westverein']))->assertForbidden();
        $this->actingAs($admin);
        foreach (['QA-001', 'Westverein', 'similar_a', 'A%7'] as $term) {
            $this->get(route($index, ['search' => $term, 'status' => 'open']))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('invoices.total', 1)
                    ->where('invoices.data.0.number', 'QA-001')
                    ->where('invoices.data.0.user.email', $buyer->email));
        }

        $pageOne = $this->get(route($index, ['search' => 'similar', 'status' => 'open']))
            ->assertInertia(fn (Assert $page) => $page->where('invoices.total', 51)->has('invoices.data', 50));
        $this->get($pageOne->viewData('page')['props']['invoices']['next_page_url'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'open')->where('filters.search', 'similar')
                ->has('invoices.data', 1)->where('invoices.data.0.number', 'QA-001'));

        Sanctum::actingAs($admin);
        $api = '/api/v1/admin/backoffice?subscription_invoices_status=open&subscription_invoices_q=';
        foreach (['QA-001', 'Westverein', 'similar_a', 'A%7'] as $term) {
            $this->getJson($api.rawurlencode($term))->assertOk()
                ->assertJsonPath('data.pagination.subscription_invoices.total', 1)
                ->assertJsonPath('data.subscription_invoices.0.number', 'QA-001');
        }
        $this->getJson($api.'similar&subscription_invoices_page=2')->assertOk()
            ->assertJsonPath('data.pagination.subscription_invoices.total', 51)
            ->assertJsonCount(1, 'data.subscription_invoices')
            ->assertJsonPath('data.subscription_invoices.0.number', 'QA-001');
        $this->getJson($api.str_repeat('a', 151))->assertUnprocessable();
        $this->getJson('/api/v1/admin/backoffice?subscription_invoices_status=unknown')->assertUnprocessable();
        Sanctum::actingAs($buyer);
        $this->getJson($api.'similar')->assertForbidden();
        $buyer->givePermissionTo(Permission::findOrCreate('finance.view', 'web'));
        $this->getJson($api.'similar')->assertOk()->assertJsonCount(0, 'data.subscription_invoices')
            ->assertDontSee('QA-001');
    }
}
