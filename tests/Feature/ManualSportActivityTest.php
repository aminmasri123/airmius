<?php

namespace Tests\Feature;

use App\Models\ConnectedSportActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualSportActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_measurements_and_date_cannot_create_a_manual_activity(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/settings/sport-activities', [
            'title' => 'Lauf', 'activity_type' => 'Laufen', 'started_at' => 'invalid',
            'duration_minutes' => -1, 'distance_km' => -1, 'calories' => 200001,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'started_at', 'duration_minutes', 'distance_km', 'calories',
        ]);
        $this->assertDatabaseCount('connected_sport_activities', 0);
    }

    public function test_only_owner_can_rename_or_remove_an_activity_and_its_values_are_preserved(): void
    {
        $athlete = User::factory()->create();
        $path = '/settings/sport-activities';
        $this->actingAs($athlete)->postJson($path, [
            'title' => 'Lauf', 'activity_type' => 'Laufen', 'started_at' => '2026-03-01T10:30',
            'duration_minutes' => 38, 'distance_km' => 5.25, 'calories' => 310,
        ])->assertCreated();
        $activity = ConnectedSportActivity::query()->sole();
        $path .= '/'.$activity->id;
        $this->actingAs(User::factory()->create())->putJson($path, ['title' => 'Fremder Lauf'])->assertForbidden();
        $this->deleteJson($path)->assertForbidden();
        $this->assertSame('Lauf', $activity->fresh()->title);
        $this->actingAs($athlete)->putJson($path, ['title' => 'Morgenlauf'])->assertOk();
        $this->assertDatabaseHas('connected_sport_activities', [
            'id' => $activity->id, 'user_id' => $athlete->id, 'title' => 'Morgenlauf',
            'duration_seconds' => 2280, 'distance_meters' => 5250, 'calories' => 310,
        ]);
        $this->deleteJson($path)->assertOk();
        $this->assertModelMissing($activity);
    }
}
