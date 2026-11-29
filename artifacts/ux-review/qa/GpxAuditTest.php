<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GpxAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_advertised_gpx_import_endpoints_are_routable(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $contract = $this->getJson('/api/v1/sport-integrations')->assertOk()->json('data.gpx');
        $statuses = [];
        foreach (['route_import_endpoint', 'track_import_endpoint'] as $key) {
            $statuses[$key] = $this->postJson($contract[$key], [])->status();
        }
        // An empty payload should reach validation (422), not fail at routing.
        $this->assertSame(['route_import_endpoint' => 422, 'track_import_endpoint' => 422], $statuses);
    }
}
