<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\MarketplaceProduct;
use App\Models\Team;
use App\Models\TeamBulkOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamBulkOrderApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_club_shop_manager_creates_team_bulk_order_with_immutable_price_snapshot(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($member->id, ['role' => 'player']);
        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);
        $product = $this->teamwearProduct($owner, $club, [
            'price_cents' => 6499,
            'teamwear_funded_share_cents' => 1500,
        ]);

        Sanctum::actingAs($owner);
        $created = $this->postJson('/api/v1/commerce/team-bulk-orders', [
            'club_id' => $club->id,
            'team_id' => $team->id,
            'marketplace_product_id' => $product->id,
            'title' => 'U17 Heimtrikot',
            'order_deadline_at' => now()->addWeek()->toIso8601String(),
        ])->assertCreated();

        $bulkOrderId = $created->json('data.id');
        $product->update(['price_cents' => 7999, 'teamwear_funded_share_cents' => 500]);

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/commerce/team-bulk-orders/{$bulkOrderId}/items", [
            'quantity' => 2,
            'personalization' => ['number' => '10', 'name' => 'Amin'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.unit_price_cents', 6499)
            ->assertJsonPath('data.funded_share_cents', 1500)
            ->assertJsonPath('data.payable_unit_price_cents', 4999);

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/commerce/team-bulk-orders/{$bulkOrderId}/supplier-export")
            ->assertOk()
            ->assertJsonPath('data.supplier.name', 'Kit Supplier')
            ->assertJsonPath('data.price_snapshot.price_cents', 6499)
            ->assertJsonPath('data.price_snapshot.funded_share_cents', 1500)
            ->assertJsonPath('data.lines.0.quantity', 2)
            ->assertJsonPath('data.lines.0.unit_price_cents', 6499);
    }

    public function test_team_bulk_order_deadline_blocks_late_member_orders(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);
        $team->users()->attach($member->id, ['role' => 'player']);
        $product = $this->teamwearProduct($owner, $club);
        $bulkOrder = TeamBulkOrder::query()->create([
            'club_id' => $club->id,
            'team_id' => $team->id,
            'marketplace_product_id' => $product->id,
            'created_by' => $owner->id,
            'title' => 'Abgelaufene Trikots',
            'order_window_starts_at' => now()->subWeeks(2),
            'order_deadline_at' => now()->subDay(),
            'supplier_name' => 'Kit Supplier',
            'supplier_reference' => 'KIT-1',
            'unit_price_cents' => 4999,
            'funded_share_cents' => 1000,
            'currency' => 'EUR',
            'price_snapshot' => ['price_cents' => 4999, 'funded_share_cents' => 1000],
        ]);

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/commerce/team-bulk-orders/{$bulkOrder->id}/items", [
            'quantity' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('order_deadline_at');
    }

    public function test_team_bulk_order_keeps_club_boundaries_for_team_product_and_export(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherOwner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $otherTeam = Team::factory()->create(['club_id' => $otherClub->id]);
        $product = $this->teamwearProduct($owner, $club);
        $foreignProduct = $this->teamwearProduct($otherOwner, $otherClub);
        $club->users()->attach($member->id, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
        ]);
        $team->users()->attach($member->id, ['role' => 'player']);

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/commerce/team-bulk-orders', [
            'club_id' => $club->id,
            'team_id' => $otherTeam->id,
            'marketplace_product_id' => $product->id,
            'order_deadline_at' => now()->addWeek()->toIso8601String(),
        ])->assertNotFound();

        $this->postJson('/api/v1/commerce/team-bulk-orders', [
            'club_id' => $club->id,
            'team_id' => $team->id,
            'marketplace_product_id' => $foreignProduct->id,
            'order_deadline_at' => now()->addWeek()->toIso8601String(),
        ])->assertNotFound();

        $bulkOrder = TeamBulkOrder::query()->create([
            'club_id' => $club->id,
            'team_id' => $team->id,
            'marketplace_product_id' => $product->id,
            'created_by' => $owner->id,
            'title' => 'Vereinstrikots',
            'order_window_starts_at' => now()->subDay(),
            'order_deadline_at' => now()->addWeek(),
            'supplier_name' => 'Kit Supplier',
            'supplier_reference' => 'KIT-1',
            'unit_price_cents' => 4999,
            'funded_share_cents' => 1000,
            'currency' => 'EUR',
            'price_snapshot' => ['price_cents' => 4999, 'funded_share_cents' => 1000],
        ]);

        Sanctum::actingAs($otherOwner);
        $this->getJson("/api/v1/commerce/team-bulk-orders/{$bulkOrder->id}/supplier-export")
            ->assertNotFound();
    }

    public function test_order_details_limit_personalization_and_respect_departure_even_with_a_roster_entry(): void
    {
        [$manager, $player, $other] = User::factory()->count(3)->create()->all();
        $club = Club::factory()->create(['owner_id' => $manager->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $product = $this->teamwearProduct($manager, $club);
        $url = '/api/v1/commerce/team-bulk-orders';
        Sanctum::actingAs($manager);
        $order = $this->postJson($url, [
            'club_id' => $club->id, 'team_id' => $team->id, 'marketplace_product_id' => $product->id,
            'order_deadline_at' => now()->addDay()->toJSON(),
        ])->assertCreated()->json('data.id');
        foreach ([$other, $player] as $i => $user) {
            $club->users()->attach($user, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($user, ['role' => 'player']);
            Sanctum::actingAs($user);
            $this->postJson("$url/$order/items", [
                'quantity' => $i + 1, 'personalization' => ['name' => 'Shirt-'.$i],
            ])->assertCreated();
        }
        foreach (["$url/$order", $url] as $path) {
            $key = $path === $url ? 'data.0' : 'data';
            $this->getJson($path)->assertOk()->assertJsonCount(1, $key.'.items')
                ->assertJsonPath($key.'.viewer.item.personalization.name', 'Shirt-1')
                ->assertJsonPath($key.'.total_quantity', 3)
                ->assertDontSee('Shirt-0');
        }
        $this->getJson("$url/$order/supplier-export")->assertForbidden();
        Sanctum::actingAs($manager);
        $this->getJson("$url/$order")->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson("$url/$order/supplier-export")->assertOk()->assertJsonCount(2, 'data.lines');
        $club->users()->updateExistingPivot($player->id, ['membership_status' => 'former']);
        Sanctum::actingAs($player);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$url/$order")->assertNotFound();
        $this->postJson("$url/$order/items", ['quantity' => 6])->assertNotFound();
        $this->getJson("$url/$order/supplier-export")->assertNotFound();
        $this->assertDatabaseHas('team_bulk_order_items', [
            'team_bulk_order_id' => $order, 'user_id' => $player->id, 'quantity' => 2,
        ]);
    }

    public function test_bulk_order_clubs_products_and_orders_have_stable_pages_and_only_eligible_products(): void
    {
        [$manager, $member] = User::factory()->count(2)->create()->all();
        $clubs = Club::factory()->count(51)->create(['owner_id' => $manager->id]);
        $club = $clubs->last();
        $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $url = '/api/v1/commerce/team-bulk-orders';
        $products = "$url?choices=products&club_id=".$club->id;
        Sanctum::actingAs($manager);
        $expectedClubs = Club::where('owner_id', $manager->id)->orderBy('name')->orderBy('id')->pluck('id');
        $this->getJson("$url?choices=clubs&per_page=50&page=2")->assertOk()
            ->assertJsonPath('meta.total', 51)->assertJsonPath('data.0.id', $expectedClubs->last())
            ->assertJsonPath('data.0.can_manage_shop_products', true);
        $this->getJson("$url?choices=products")->assertUnprocessable();
        $this->getJson("$url?choices=unknown")->assertUnprocessable();
        $this->teamwearProduct($manager, $clubs->first(), ['sku' => 'FOREIGN']);
        $this->teamwearProduct($manager, $club, ['sku' => 'PENDING', 'moderation_status' => 'pending']);
        $ineligible = $this->teamwearProduct($manager, $club, ['sku' => 'BALL', 'product_type' => 'standard']);
        $deadline = now()->addWeek();
        foreach (range(1, 51) as $index) {
            $product = $this->teamwearProduct($manager, $club, ['sku' => 'KIT-'.$index]);
            $orders[] = TeamBulkOrder::create([
                'club_id' => $club->id, 'team_id' => $team->id, 'marketplace_product_id' => $product->id,
                'created_by' => $manager->id, 'title' => 'Kader '.$index, 'status' => 'open',
                'order_window_starts_at' => now()->addDay(), 'order_deadline_at' => $deadline,
                'unit_price_cents' => 4999, 'funded_share_cents' => 1000, 'currency' => 'EUR',
                'price_snapshot' => ['price_cents' => 4999],
            ])->id;
        }
        $this->getJson("$products&per_page=50&page=2")->assertOk()->assertJsonPath('meta.total', 51)
            ->assertJsonPath('data.0.id', $product->id)->assertJsonPath('data.0.sku', 'KIT-51')
            ->assertJsonMissingPath('data.0.description');
        $this->getJson("$url?per_page=50&page=2")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orders[0])->assertJsonPath('data.0.accepting_orders', false);
        $payload = ['club_id' => $club->id, 'team_id' => $team->id, 'order_deadline_at' => $deadline->toJSON()];
        $this->postJson($url, $payload + ['marketplace_product_id' => $ineligible->id])->assertNotFound();
        $this->postJson($url, $payload + [
            'marketplace_product_id' => $product->id, 'order_window_starts_at' => $deadline->copy()->addHour()->toJSON(),
        ])->assertUnprocessable();
        $this->postJson($url, $payload + ['marketplace_product_id' => $product->id])
            ->assertCreated()->assertJsonPath('data.accepting_orders', true);
        Sanctum::actingAs($member);
        $this->getJson("$url?choices=clubs")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_manage_shop_products', false);
        $this->getJson($products)->assertForbidden();
        $this->postJson($url, $payload + ['marketplace_product_id' => $product->id])->assertForbidden();
    }

    private function teamwearProduct(User $seller, Club $club, array $overrides = []): MarketplaceProduct
    {
        return MarketplaceProduct::query()->create(array_merge([
            'user_id' => $seller->id,
            'club_id' => $club->id,
            'title' => 'Teamwear Trikot',
            'description' => 'Vereinstrikot mit Personalisierung.',
            'category' => 'equipment',
            'offer_type' => 'physical_product',
            'product_type' => 'teamwear',
            'sku' => 'KIT-1',
            'teamwear_supplier' => 'Kit Supplier',
            'teamwear_funded_share_cents' => 1000,
            'teamwear_personalization_rules' => ['number' => true, 'name' => true],
            'price_cents' => 4999,
            'currency' => 'EUR',
            'status' => 'published',
            'moderation_status' => 'approved',
        ], $overrides));
    }
}
