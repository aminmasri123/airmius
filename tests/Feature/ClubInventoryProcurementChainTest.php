<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubInventoryItem;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClubInventoryProcurementChainTest extends TestCase
{
    use RefreshDatabase;

    public function test_damage_report_can_trigger_replacement_procurement_with_tenant_and_permission_checks(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $otherClub = Club::factory()->create(['owner_id' => $otherUser->id]);

        $club->users()->attach($owner->id, ['role' => 'admin', 'membership_status' => 'active']);
        $otherClub->users()->attach($otherUser->id, ['role' => 'admin', 'membership_status' => 'active']);

        $item = ClubInventoryItem::query()->create([
            'club_id' => $club->id,
            'name' => 'Trainingsbälle Satz',
            'sku' => 'BALL-01',
            'resource_type' => 'equipment',
            'quantity_total' => 10,
            'quantity_available' => 10,
            'condition' => 'good',
            'status' => 'active',
            'is_loanable' => true,
        ]);

        $damageResponse = $this->actingAs($owner)->postJson(
            route('api.v1.clubs.inventory.damage-reports.store', [$club->id, $item->id]),
            [
                'title' => 'Ventil defekt',
                'description' => 'Mehrere Bälle verlieren Luft.',
                'severity' => 'critical',
                'booking_impact' => 'full_block',
                'estimated_cost_cents' => 14900,
                'starts_at' => now()->addHour()->toIso8601String(),
                'ends_at' => now()->addDays(2)->toIso8601String(),
            ]
        );

        $damageResponse->assertCreated();
        $maintenanceId = (int) $damageResponse->json('data.id');
        $this->assertSame('maintenance', $item->fresh()->status);

        // Cross-tenant isolation must reject access from another club
        $this->actingAs($otherUser)->postJson(
            route('api.v1.clubs.inventory.maintenance.procurement.store', [$otherClub->id, $maintenanceId])
        )->assertNotFound();

        // Authorized user creates replacement procurement from the damage record
        $procurementResponse = $this->actingAs($owner)->postJson(
            route('api.v1.clubs.inventory.maintenance.procurement.store', [$club->id, $maintenanceId]),
            ['quantity' => 2]
        );

        $procurementResponse->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.estimated_total_cents', 29800)
            ->assertJsonPath('data.items.0.club_inventory_item_id', $item->id)
            ->assertJsonPath('data.items.0.quantity_requested', 2);
    }
}
