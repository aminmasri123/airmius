<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureIdempotentApiRequest;
use App\Models\Club;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileResyncTest extends TestCase
{
    use RefreshDatabase;

    private const SYNC = '/api/v1/mobile/sync';

    public function test_sync_matches_visible_calendar_and_team_lists_after_exit_and_account_change(): void
    {
        Queue::fake();
        $reader = User::factory()->create(['language' => 'de']);
        $outsider = User::factory()->create(['language' => 'ar']);
        $clubs = Club::factory()->count(2)->create();
        foreach ($clubs as $club) {
            $club->users()->attach($reader->id, ['membership_status' => 'active', 'role' => 'member']);
            $team = Team::factory()->create(['club_id' => $club->id]);
            $team->users()->attach($reader->id, ['role' => 'Player']);
            foreach (['organization', 'private'] as $visibility) {
                Event::create([
                    'user_id' => $club->owner_id, 'club_id' => $club->id,
                    'team_id' => $visibility === 'private' ? $team->id : null,
                    'title' => 'Vereinslauf '.$club->id, 'type' => 'meeting', 'visibility' => $visibility,
                    'status' => 'scheduled', 'start_time' => now()->addDay(),
                ]);
            }
        }
        $first = $clubs->first();
        $second = $clubs->last();
        $otherTeam = Team::factory()->create(['club_id' => $first->id]);
        Event::create([
            'user_id' => $first->owner_id, 'club_id' => $first->id, 'team_id' => $otherTeam->id,
            'title' => 'Nur für Team C', 'type' => 'meeting', 'visibility' => 'private',
            'status' => 'scheduled', 'start_time' => now()->addDay(),
        ]);

        Sanctum::actingAs($reader);
        $this->getJson(self::SYNC)->assertOk()->assertJsonPath('data.pending.clubs', 2)
            ->assertJsonPath('data.pending.teams', 2)->assertJsonPath('data.pending.upcoming_events', 4);
        $first->users()->updateExistingPivot($reader->id, ['membership_status' => 'former']);
        foreach (['GET', 'POST'] as $verb) {
            $this->json($verb, self::SYNC)->assertOk()->assertJsonPath('data.pending.clubs', 1)
                ->assertJsonPath('data.pending.teams', 1)->assertJsonPath('data.pending.upcoming_events', 2);
        }
        $this->assertSame(2, Event::query()->visibleTo($reader)->count());
        $this->getJson('/api/v1/teams?club_id='.$first->id)->assertForbidden();
        $this->getJson('/api/v1/teams?club_id='.$second->id)->assertOk()->assertJsonCount(1, 'data');
        Sanctum::actingAs($outsider);
        $this->getJson(self::SYNC)->assertOk()->assertJsonPath('data.locale.current', 'ar')
            ->assertJsonPath('data.pending.clubs', 0)->assertJsonPath('data.pending.teams', 0)
            ->assertJsonPath('data.pending.upcoming_events', 0);
    }

    public function test_meta_and_repeat_sync_observe_notification_read_delete_and_real_account_switches(): void
    {
        $meta = $this->getJson('/api/v1/meta')->assertOk()->assertJsonPath('data.api_version', 'v1')
            ->assertJsonPath('data.feature_flags.offline_queue', true)
            ->assertJsonStructure(['data' => ['minimum_client_version', 'contract_version']]);
        $this->getJson(self::SYNC)->assertUnauthorized();
        $a = User::factory()->create();
        $b = User::factory()->create();
        foreach ([$a, $b] as $user) {
            Notification::create(['user_id' => $user->id, 'type' => 'club.announcement', 'read' => false, 'data' => ['title' => 'Termin']]);
        }
        $note = $a->appNotifications()->sole();
        Sanctum::actingAs($a);
        $this->getJson(self::SYNC, ['X-Airmius-Platform' => 'android'])
            ->assertOk()->assertJsonPath('data.contract_version', $meta->json('data.contract_version'))
            ->assertJsonPath('data.client.platform', 'android')->assertJsonPath('data.pending.unread_notifications', 1);
        $path = '/api/v1/notifications/'.$note->id;
        $this->postJson($path.'/read')->assertOk();
        $this->postJson(self::SYNC)->assertOk()->assertJsonPath('data.pending.unread_notifications', 0);
        $this->postJson($path.'/unread')->assertOk();
        $this->postJson(self::SYNC)->assertOk()->assertJsonPath('data.pending.unread_notifications', 1);
        $this->deleteJson($path)->assertOk();
        foreach (['GET', 'POST'] as $verb) {
            $sync = $this->json($verb, self::SYNC)->assertOk()->assertJsonPath('data.pending.unread_notifications', 0);
            $domain = collect($sync->json('data.domains'))->firstWhere('key', 'notifications');
            $this->getJson($domain['endpoint'])->assertOk()->assertJsonCount(0, 'data');
            $this->assertFalse($domain['supports_delta']);
            $this->assertNull($domain['delta_query']);
        }
        Sanctum::actingAs($b);
        $this->getJson(self::SYNC)->assertOk()->assertJsonPath('data.pending.unread_notifications', 1);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($path)->assertNotFound();
    }

    public function test_temporary_refusals_do_not_freeze_a_queued_action_and_success_is_replayed(): void
    {
        $middleware = app(EnsureIdempotentApiRequest::class);
        $user = User::factory()->create();
        foreach ([408, 425, 429, 503] as $status) {
            $request = Request::create('/api/v1/notifications/7/read', 'POST');
            $request->setUserResolver(fn () => $user);
            $request->headers->set('Idempotency-Key', 'read-notification-'.$status);
            $first = $middleware->handle($request, fn () => response()->json(['retry' => true], $status));
            $this->assertSame($status, $first->getStatusCode());
            $second = $middleware->handle($request, fn () => response()->json(['read' => true]));
            $this->assertSame(200, $second->getStatusCode());
            $third = $middleware->handle($request, fn () => $this->fail('Already confirmed'));
            $this->assertSame('true', $third->headers->get('X-Idempotent-Replay'));
            $this->assertSame(['read' => true], $third->getData(true));
        }
    }

    public function test_sync_does_not_acknowledge_unsaved_batch_writes(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(self::SYNC, ['actions' => [['type' => 'post.create']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['actions']);
        $this->postJson(self::SYNC, ['action' => 'create_event'])->assertUnprocessable();
    }
}
