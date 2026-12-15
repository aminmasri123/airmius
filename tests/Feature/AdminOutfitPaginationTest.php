<?php

namespace Tests\Feature;

use App\Models\OutfitDelivery;
use App\Models\OutfitSubscription;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOutfitPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_lists_reach_the_oldest_record_and_keep_global_counts(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create();
        Permission::firstOrCreate(['name' => 'outfit-subscriptions.manage']);
        $admin->givePermissionTo('outfit-subscriptions.manage');
        $buyer = User::factory()->create();
        foreach (range(0, 100) as $i) {
            $subscription = OutfitSubscription::create([
                'user_id' => $buyer->id, 'status' => $i ? 'cancelled' : 'active',
                'payment_status' => $i ? 'paid' : 'pending', 'payment_reference' => 'QA-SUB-'.$i,
            ]);
            $first ??= $subscription;
        }
        foreach (range(0, 150) as $i) {
            $delivery = OutfitDelivery::create([
                'outfit_subscription_id' => $first->id,
                'delivery_month' => now()->startOfMonth()->addMonths($i),
                'status' => 'preparing', 'issue_status' => $i ? null : 'open',
            ]);
            $oldest ??= $delivery;
        }
        $params = ['subscriptions_page' => 5, 'deliveries_page' => 7, 'per_page' => 25];
        $url = '/api/v1/admin/outfits';
        $this->actingAs($admin)->get(route('admin.outfit-subscriptions.index', $params))->assertOk()
            ->assertInertia(fn ($page) => $page->has('subscriptions', 1)->has('deliveries', 1)
                ->where('subscriptions.0.id', $first->id)->where('deliveries.0.id', $oldest->id)
                ->where('pagination.subscriptions.total', 101)->where('pagination.deliveries.total', 151));

        Sanctum::actingAs($admin);
        $this->getJson($url)->assertOk()
            ->assertJsonCount(100, 'data.subscriptions')->assertJsonCount(150, 'data.deliveries')
            ->assertJsonPath('data.summary.subscriptions', 101)->assertJsonPath('data.summary.deliveries', 151)
            ->assertJsonPath('data.summary.active_subscriptions', 1)->assertJsonPath('data.summary.pending_payments', 1)
            ->assertJsonPath('data.summary.open_delivery_issues', 1);
        $this->getJson($url.'?'.http_build_query($params))->assertOk()
            ->assertJsonPath('data.subscriptions.0.id', $first->id)->assertJsonPath('data.deliveries.0.id', $oldest->id)
            ->assertJsonPath('data.pagination.subscriptions.current_page', 5)
            ->assertJsonPath('data.pagination.deliveries.current_page', 7);
        $this->getJson($url.'?subscriptions_page=99&per_page=25')->assertOk()
            ->assertJsonPath('data.pagination.subscriptions.current_page', 5)
            ->assertJsonPath('data.pagination.deliveries.current_page', 1);
        Sanctum::actingAs($buyer);
        $this->getJson($url.'?'.http_build_query($params))->assertForbidden();
    }
}
