<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Team;
use App\Models\TrainingLog;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainingAvailabilityApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_future_availability_does_not_clear_a_current_period_or_hide_it_behind_the_history_limit(): void
    {
        $this->freezeSecond();
        $athlete = User::factory()->create();
        Sanctum::actingAs($athlete);
        $path = '/api/v1/training/availability';
        $current = $this->postJson($path, [
            'status' => 'unavailable', 'visibility' => 'trainer',
            'starts_on' => today()->subDay()->toDateString(), 'ends_on' => today()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        for ($offset = 2; $offset <= 26; $offset++) {
            $date = today()->addDays($offset)->toDateString();
            $this->postJson($path, [
                'status' => 'available', 'visibility' => 'trainer', 'starts_on' => $date, 'ends_on' => $date,
            ])->assertCreated()->assertJsonPath('data.is_active', false);
        }
        $this->assertDatabaseHas('training_availability_statuses', ['id' => $current, 'cleared_at' => null]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.current.id', $current)
            ->assertJsonCount(24, 'data.history')->assertJsonPath('data.history.0.id', $current);
        $this->travel(2)->days();
        $this->getJson($path)->assertOk()->assertJsonPath('data.current.status', 'available')
            ->assertJsonPath('data.current.starts_on', today()->toDateString());
    }

    public function test_future_replacement_preserves_the_previous_open_status_until_the_new_start_date(): void
    {
        $this->freezeSecond();
        Sanctum::actingAs(User::factory()->create());
        $path = '/api/v1/training/availability';
        $this->postJson($path, [
            'status' => 'unavailable', 'visibility' => 'private', 'starts_on' => today()->toDateString(),
        ])->assertCreated();
        $this->postJson($path, [
            'status' => 'available', 'visibility' => 'trainer', 'starts_on' => today()->addDays(3)->toDateString(),
        ])->assertCreated();
        $this->getJson($path)->assertOk()->assertJsonPath('data.current.status', 'unavailable')
            ->assertJsonPath('data.current.ends_on', today()->addDays(2)->toDateString());
        $this->travel(3)->days();
        $this->getJson($path)->assertOk()->assertJsonPath('data.current.status', 'available');
    }

    public function test_athlete_can_set_and_clear_a_private_training_status(): void
    {
        $athlete = User::factory()->create();
        Sanctum::actingAs($athlete);

        $created = $this->postJson('/api/v1/training/availability', [
            'status' => 'limited',
            'visibility' => 'private',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'note' => 'Heute nur Technik und leichte Belastung.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'limited')
            ->assertJsonPath('data.note', 'Heute nur Technik und leichte Belastung.')
            ->assertJsonPath('data.is_active', true);

        $statusId = $created->json('data.id');

        $this->getJson('/api/v1/training/availability')
            ->assertOk()
            ->assertJsonPath('data.current.id', $statusId)
            ->assertJsonPath('data.privacy.notes_visible', true);

        $this->deleteJson("/api/v1/training/availability/{$statusId}")
            ->assertOk()
            ->assertJsonPath('data.cleared', true);

        $this->getJson('/api/v1/training/availability')
            ->assertOk()
            ->assertJsonPath('data.current', null);
    }

    public function test_staff_can_read_shared_status_without_personal_note_and_outsider_is_blocked(): void
    {
        $owner = User::factory()->create();
        $coach = User::factory()->create();
        $athlete = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::query()->create(['owner_id' => $owner->id, 'name' => 'Airmius Club']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach($athlete->id, ['role' => TeamRoles::PLAYER]);

        Sanctum::actingAs($athlete);
        $statusId = $this->postJson('/api/v1/training/availability', [
            'status' => 'injured',
            'visibility' => 'trainer',
            'starts_on' => now()->toDateString(),
            'note' => 'Persönlicher Hinweis mit sensiblen Details.',
        ])->json('data.id');

        Sanctum::actingAs($coach);
        $this->getJson("/api/v1/training/availability?user_id={$athlete->id}")
            ->assertOk()
            ->assertJsonPath('data.current.id', $statusId)
            ->assertJsonPath('data.current.status', 'injured')
            ->assertJsonPath('data.current.note', null)
            ->assertJsonPath('data.privacy.notes_visible', false);

        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/training/availability?user_id={$athlete->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('training_availability_statuses', [
            'id' => $statusId,
            'note' => 'Persönlicher Hinweis mit sensiblen Details.',
        ]);
    }

    public function test_an_old_training_log_does_not_authorize_status_access_after_losing_the_coaching_role(): void
    {
        $coach = User::factory()->create();
        $athlete = User::factory()->create();
        $club = Club::query()->create(['owner_id' => User::factory()->create()->id, 'name' => 'Sportverein']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach($athlete->id, ['role' => TeamRoles::PLAYER]);
        TrainingLog::query()->create([
            'user_id' => $athlete->id, 'created_by' => $athlete->id,
            'team_id' => $team->id, 'trainer_id' => $coach->id,
            'title' => 'Frühere Einheit', 'status' => 'completed', 'performed_at' => now()->subMonth(),
        ]);
        Sanctum::actingAs($athlete);
        $this->postJson('/api/v1/training/availability', [
            'status' => 'limited', 'visibility' => 'trainer', 'starts_on' => today()->toDateString(),
        ])->assertCreated();

        $path = "/api/v1/training/availability?user_id={$athlete->id}";
        Sanctum::actingAs($coach);
        $this->getJson($path)->assertOk()->assertJsonPath('data.current.status', 'limited');
        $team->users()->updateExistingPivot($coach->id, ['role' => TeamRoles::PLAYER]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.current', null)->assertJsonCount(0, 'data.history');
        $team->users()->detach($coach->id);
        $this->getJson($path)->assertForbidden();
    }

    public function test_team_visibility_is_shared_only_with_teammates(): void
    {
        $owner = User::factory()->create();
        $athlete = User::factory()->create();
        $teammate = User::factory()->create();
        $club = Club::query()->create(['owner_id' => $owner->id, 'name' => 'Airmius Club']);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($athlete->id, ['role' => TeamRoles::PLAYER]);
        $team->users()->attach($teammate->id, ['role' => TeamRoles::PLAYER]);

        Sanctum::actingAs($athlete);
        $this->postJson('/api/v1/training/availability', [
            'status' => 'unavailable',
            'visibility' => 'team',
            'starts_on' => now()->toDateString(),
        ])->assertCreated();

        Sanctum::actingAs($teammate);
        $this->getJson("/api/v1/training/availability?user_id={$athlete->id}")
            ->assertOk()
            ->assertJsonPath('data.current.status', 'unavailable')
            ->assertJsonPath('data.current.note', null);
    }
}
