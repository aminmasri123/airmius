<?php

namespace Tests\Feature;

use App\Models\ApiIdempotencyKey;
use App\Models\Challenge;
use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\Friendship;
use App\Models\Sport;
use App\Models\Team;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChallengeFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_retries_use_the_current_challenge_and_never_repeat_invitations_or_restore_deleted_content(): void
    {
        $creator = User::factory()->create();
        $friend = User::factory()->create();
        Friendship::create(['user_id' => $creator->id, 'friend_id' => $friend->id]);
        Friendship::create(['user_id' => $friend->id, 'friend_id' => $creator->id]);
        Sanctum::actingAs($creator);
        $url = '/api/v1/challenges';
        $headers = ['Idempotency-Key' => 'challenge-test-00001'];
        $payload = [
            'title' => 'Privater Lauf', 'visibility' => 'invite_only',
            'metric' => 'steps', 'target_value' => 10000, 'frequency' => 'daily',
            'verification' => 'manual', 'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(6)->toDateString(), 'invitee_ids' => [$friend->id],
        ];
        $id = $this->postJson($url, $payload, $headers)->assertCreated()->json('data.id');
        $this->putJson("$url/$id", ['title' => 'Neuer Name'] + $payload)->assertOk();
        $this->postJson($url, $payload, $headers)->assertCreated()
            ->assertHeader('X-Idempotent-Replay', 'true')->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.title', 'Neuer Name');
        $this->postJson($url, ['title' => 'Etwas anderes'] + $payload, $headers)
            ->assertConflict()->assertJsonPath('code', 'idempotency_payload_conflict');
        $this->assertDatabaseCount('challenges', 1);
        $this->assertDatabaseCount('challenge_participants', 2);
        $this->assertSame(1, DB::table('notifications')->where('type', 'challenge.invitation')->count());
        $receipt = ApiIdempotencyKey::firstOrFail();
        $this->assertSame(['data' => ['id' => $id]], $receipt->response_payload);

        $this->deleteJson("$url/$id")->assertOk();
        $this->postJson($url, $payload, $headers)->assertNotFound();
        $this->assertDatabaseCount('challenges', 0);
    }

    public function test_comment_retries_preserve_identity_permissions_and_intentional_new_comments(): void
    {
        $creator = User::factory()->create();
        $friend = User::factory()->create();
        $challenge = Challenge::create([
            'title' => 'Schritte', 'creator_id' => $creator->id, 'visibility' => 'invite_only',
            'metric' => 'steps', 'target_value' => 10000, 'unit' => 'Schritte',
            'frequency' => 'daily', 'verification' => 'manual', 'status' => 'published',
            'starts_on' => today(), 'ends_on' => today()->addWeek(),
        ]);
        foreach ([$creator, $friend] as $actor) {
            $challenge->participants()->create(['user_id' => $actor->id, 'status' => 'accepted']);
        }
        $url = "/api/v1/challenges/{$challenge->id}/comments";
        $headers = ['Idempotency-Key' => 'comment-test-00001'];
        $payload = ['content' => 'Prima!'];
        Sanctum::actingAs($friend);
        $this->postJson($url, ['content' => ''], $headers)->assertUnprocessable();
        $id = $this->postJson($url, $payload, $headers)->assertCreated()->json('data.id');
        $this->postJson($url, $payload, $headers)->assertCreated()
            ->assertHeader('X-Idempotent-Replay', 'true')->assertJsonPath('data.id', $id);
        $this->postJson($url, ['content' => 'Zweiter Text'], $headers)->assertConflict();
        $this->assertDatabaseCount('challenge_comments', 1);
        $this->assertSame(1, DB::table('notifications')->where('type', 'challenge.comment')->count());

        $this->postJson($url, $payload, ['Idempotency-Key' => 'comment-test-00002'])->assertCreated();
        $challenge->participants()->where('user_id', $friend->id)->update(['status' => 'declined']);
        $this->postJson($url, $payload, $headers)->assertForbidden()->assertDontSee('Prima!');
        Sanctum::actingAs($creator);
        $this->postJson($url, $payload, $headers)->assertCreated()->assertJsonPath('data.user.id', $creator->id);
        $this->assertDatabaseCount('challenge_comments', 3);
    }

    public function test_invitations_and_own_challenges_are_reachable_beyond_the_first_hundred_public_entries(): void
    {
        [$creator, $viewer, $outsider] = User::factory()->count(3)->create()->all();
        $attributes = [
            'creator_id' => $creator->id, 'status' => 'published', 'visibility' => 'public',
            'title' => 'QA', 'metric' => 'steps', 'target_value' => 10000, 'unit' => 'steps',
            'frequency' => 'daily', 'verification' => 'manual',
            'starts_on' => today()->subDay(), 'ends_on' => today()->addWeek(),
        ];
        Challenge::insert(array_fill(0, 101, $attributes));
        $invite = Challenge::create(['visibility' => 'invite_only', 'starts_on' => today()->addDay()] + $attributes);
        $invite->participants()->create(['user_id' => $viewer->id, 'status' => 'pending']);
        $own = Challenge::create(['creator_id' => $viewer->id, 'status' => 'draft'] + $attributes);
        Sanctum::actingAs($viewer);
        $base = '/api/v1/challenges?section=';
        $this->getJson($base.'invited')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $invite->id);
        $this->getJson($base.'invited&status=active')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($base.'mine')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
        $this->getJson($base.'club_team')->assertOk()->assertJsonCount(0, 'data');
        $ids = [];
        for ($page = 1; $page <= 5; $page++) {
            $response = $this->getJson($base.'public&page='.$page)->assertOk()
                ->assertJsonPath('meta.page', $page)->assertJsonPath('meta.has_more', $page < 5);
            array_push($ids, ...array_column($response->json('data'), 'id'));
        }
        $this->assertCount(101, array_unique($ids));
        $this->assertNotContains($invite->id, $ids);
        $this->assertNotContains($own->id, $ids);
        $this->getJson($base.'unknown')->assertUnprocessable();
        $this->getJson($base.'public&page=0')->assertUnprocessable();
        Sanctum::actingAs($outsider);
        $this->getJson($base.'invited')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/challenges/'.$invite->id)->assertNotFound();
        $this->getJson('/api/v1/challenges/'.$invite->id.'/comments')->assertNotFound();
    }

    public function test_friends_can_send_accept_complete_and_comment_on_a_daily_challenge(): void
    {
        $creator = User::factory()->create();
        $friend = User::factory()->create();
        Friendship::query()->create(['user_id' => $creator->id, 'friend_id' => $friend->id]);
        Friendship::query()->create(['user_id' => $friend->id, 'friend_id' => $creator->id]);
        $sport = Sport::query()->create(['name' => 'Gehen', 'slug' => 'walking', 'category' => 'endurance', 'is_active' => true]);

        Sanctum::actingAs($creator);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Jeden Tag 10.000 Schritte',
            'description' => 'Gemeinsam bleiben wir in Bewegung.',
            'sport_id' => $sport->id,
            'visibility' => 'invite_only',
            'metric' => 'steps',
            'target_value' => 10000,
            'unit' => 'Schritte',
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(6)->toDateString(),
            'invitee_ids' => [$friend->id],
        ])->assertCreated()
            ->assertJsonPath('data.my_participation.status', 'accepted')
            ->assertJsonPath('data.participants.1.status', 'pending')
            ->json('data.id');

        Sanctum::actingAs($friend);
        $this->getJson('/api/v1/challenges')->assertOk()->assertJsonPath('data.0.id', $challengeId);
        $this->putJson("/api/v1/challenges/{$challengeId}/invitation", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->putJson("/api/v1/challenges/{$challengeId}/check-ins/".today()->toDateString(), [
            'value' => 10250,
            'note' => 'Nach dem Spaziergang geschafft.',
        ])->assertOk()->assertJsonPath('data.completed', true);
        $this->postJson("/api/v1/challenges/{$challengeId}/comments", ['content' => 'Tag eins ist geschafft!'])
            ->assertCreated()->assertJsonPath('data.content', 'Tag eins ist geschafft!');

        $this->getJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()
            ->assertJsonPath('data.progress.completed', 1)
            ->assertJsonPath('data.my_checkins.0.value', 10250)
            ->assertJsonPath('data.comments.0.content', 'Tag eins ist geschafft!');

        $this->travel(1)->days();
        $url = "/api/v1/challenges/{$challengeId}/check-ins/";
        $yesterday = today()->subDay()->toDateString();
        $this->putJson($url.$yesterday, ['value' => 9500])->assertOk()->assertJsonPath('data.completed', false);
        $this->getJson("/api/v1/challenges/{$challengeId}")->assertJsonCount(1, 'data.my_checkins')->assertJsonPath('data.progress.completed', 0);
        $this->putJson($url.today()->addDay()->toDateString(), ['value' => 1])->assertUnprocessable();
        $this->travel(7)->days();
        $this->putJson($url.$yesterday, ['value' => 11000])->assertUnprocessable();
        $this->putJson("/api/v1/challenges/{$challengeId}/invitation", ['status' => 'declined'])->assertUnprocessable();
        $this->travelBack();
        $this->putJson("/api/v1/challenges/{$challengeId}/invitation", ['status' => 'declined'])->assertOk();
        $this->putJson($url.$yesterday, ['value' => 11000])->assertForbidden();
    }

    public function test_weekly_periods_count_calendar_weeks_and_closed_results_cannot_change(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0)); // Monday
        $creator = User::factory()->create();
        Sanctum::actingAs($creator);
        $body = [
            'title' => 'Zwei Kalenderwochen', 'visibility' => 'invite_only', 'metric' => 'steps',
            'target_value' => 100, 'frequency' => 'weekly', 'verification' => 'manual',
            'starts_on' => '2026-12-13', 'ends_on' => '2026-12-27',
        ];
        $id = $this->postJson('/api/v1/challenges', $body)->assertCreated()->json('data.id');
        $url = "/api/v1/challenges/{$id}";
        $this->putJson($url.'/check-ins/2026-12-13', ['value' => 100])->assertOk();
        $this->putJson($url.'/check-ins/2026-12-14', ['value' => 200])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.progress.total', 2)
            ->assertJsonPath('data.progress.completed', 2)->assertJsonPath('data.week_start', 1);
        $this->travel(2)->days();
        $this->putJson($url.'/check-ins/2026-12-16', ['value' => 50])->assertOk();
        $this->postJson($url.'/cancel')->assertOk();
        $this->travel(8)->days();
        $this->postJson($url.'/cancel')->assertOk();
        $this->putJson($url, $body)->assertUnprocessable();
        $this->putJson($url.'/check-ins/2026-12-16', ['value' => 100])->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data.my_checkins')
            ->assertJsonPath('data.progress.total', 2)->assertJsonPath('data.progress.completed', 1)
            ->assertJsonPath('data.progress.percentage', 50)->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_cancel', false)->assertJsonPath('data.can_checkin', false);
        $this->travelBack();
    }

    public function test_cancelled_public_challenge_remains_editable_before_closure_and_deletable_by_creator(): void
    {
        $creator = User::factory()->create();
        $challenge = Challenge::create([
            'title' => 'Öffentliche Challenge', 'creator_id' => $creator->id,
            'visibility' => 'public', 'metric' => 'steps', 'target_value' => 10000,
            'unit' => 'Schritte', 'frequency' => 'daily', 'verification' => 'manual',
            'status' => 'published', 'starts_on' => today(), 'ends_on' => today()->addWeek(),
        ]);
        $challenge->participants()->create([
            'user_id' => $creator->id,
            'status' => 'accepted',
            'responded_at' => now(),
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($creator);
        $url = "/api/v1/challenges/{$challenge->id}";

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_delete', true);
        $this->postJson($url.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_delete', true);
        $this->deleteJson($url)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('challenges', ['id' => $challenge->id]);
    }

    public function test_invitee_responses_stay_private_and_new_comments_remain_visible_on_long_threads(): void
    {
        [$creator, $friend, $viewer] = User::factory()->count(3)->create();
        $creator->assignRole(Role::findOrCreate('admin', 'web'));
        $challenge = Challenge::create([
            'creator_id' => $creator->id, 'title' => 'Test', 'visibility' => 'public',
            'metric' => 'steps', 'target_value' => 100, 'unit' => 'steps', 'frequency' => 'daily',
            'verification' => 'manual', 'starts_on' => today(), 'ends_on' => today(), 'status' => 'published',
        ]);
        $challenge->participants()->create(['user_id' => $creator->id, 'status' => 'accepted']);
        $friendRow = $challenge->participants()->create(['user_id' => $friend->id, 'status' => 'pending']);
        $url = "/api/v1/challenges/{$challenge->id}";
        Sanctum::actingAs($viewer);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.participants');
        $friendRow->update(['status' => 'declined']);
        $this->getJson('/api/v1/challenges?section=public')->assertOk()->assertJsonCount(1, 'data.0.participants');
        Sanctum::actingAs($creator);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data.participants');
        $challenge->comments()->createMany(array_map(fn ($n) => [
            'user_id' => $creator->id, 'content' => 'Beitrag '.$n,
        ], range(1, 201)));
        $this->getJson($url)->assertOk()->assertJsonPath('data.comments_count', 201)
            ->assertJsonPath('data.comments.0.content', 'Beitrag 2')
            ->assertJsonPath('data.comments.199.content', 'Beitrag 201');
        $this->getJson($url.'/comments')->assertOk()->assertJsonPath('data.199.content', 'Beitrag 201');
        $this->travel(1)->days();
        $this->getJson($url)->assertOk()->assertJsonPath('data.state', 'finished')
            ->assertJsonPath('data.can_edit', false)->assertJsonPath('data.can_cancel', false);
        $this->postJson($url.'/cancel')->assertUnprocessable();
        $this->travelBack();
    }

    public function test_private_challenges_are_not_visible_to_uninvited_users(): void
    {
        $creator = User::factory()->create();
        $stranger = User::factory()->create();
        Sanctum::actingAs($creator);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Private Challenge',
            'visibility' => 'invite_only',
            'metric' => 'sessions',
            'target_value' => 1,
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($stranger);
        $this->getJson("/api/v1/challenges/{$challengeId}")->assertNotFound();
        $this->getJson('/api/v1/challenges')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_daily_challenge_can_require_separate_morning_and_evening_confirmations(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Morgens und abends Liegestütze',
            'visibility' => 'invite_only',
            'metric' => 'repetitions',
            'target_value' => 20,
            'unit' => 'Liegestütze',
            'frequency' => 'daily',
            'checkin_slots' => ['morning', 'evening'],
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDay()->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.checkin_slots.0', 'morning')
            ->assertJsonPath('data.checkin_slots.1', 'evening')
            ->assertJsonPath('data.progress.total', 2)
            ->json('data.id');

        $this->putJson("/api/v1/challenges/{$challengeId}/check-ins/".today()->toDateString(), [
            'slot' => 'morning',
            'value' => 20,
        ])->assertOk()->assertJsonPath('data.slot', 'morning')->assertJsonPath('data.completed', true);

        $this->putJson("/api/v1/challenges/{$challengeId}/check-ins/".today()->toDateString(), [
            'slot' => 'evening',
            'value' => 20,
        ])->assertOk()->assertJsonPath('data.slot', 'evening')->assertJsonPath('data.completed', true);

        $this->getJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()
            ->assertJsonPath('data.progress.completed', 2)
            ->assertJsonCount(2, 'data.my_checkins');

        foreach ([[], ['slot' => null], ['slot' => ''], ['slot' => 'anytime']] as $payload) {
            $this->putJson("/api/v1/challenges/{$challengeId}/check-ins/".today()->toDateString(), $payload + ['value' => 20])
                ->assertUnprocessable()->assertJsonValidationErrors('slot');
        }

        $this->travel(1)->days();
        $this->getJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()
            ->assertJsonPath('data.progress.completed', 2)
            ->assertJsonPath('data.progress.total', 4)
            ->assertJsonCount(2, 'data.my_checkins');
        $this->putJson("/api/v1/challenges/{$challengeId}/check-ins/".today()->toDateString(), [
            'slot' => 'morning', 'value' => 20,
        ])->assertOk()->assertJsonPath('data.completed', true);
        $this->getJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()->assertJsonPath('data.progress.completed', 3)
            ->assertJsonCount(3, 'data.my_checkins');
        $this->travelBack();
    }

    public function test_challenge_audiences_by_account_and_on_update(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $moderator = User::factory()->create();
        $moderator->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('community.moderate', 'web'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $coach = User::factory()->create();
        $team->users()->attach($coach->id, ['role' => TeamRoles::COACH]);
        $athlete = User::factory()->create();
        $team->users()->attach($athlete->id, ['role' => TeamRoles::PLAYER]);
        $base = [
            'title' => 'Challenge audience', 'metric' => 'steps', 'target_value' => 10000,
            'frequency' => 'daily', 'verification' => 'manual',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
        ];
        foreach ([
            [$athlete, false, false, false, false],
            [$coach, true, false, false, false],
            [$owner, true, true, false, false],
            [$moderator, true, true, true, false],
            [$admin, true, true, true, true],
        ] as [$account, $teamAllowed, $clubAllowed, $public, $official]) {
            Sanctum::actingAs($account);
            $this->getJson('/api/v1/challenges')->assertOk()
                ->assertJsonPath('meta.can_create_public', $public)
                ->assertJsonPath('meta.can_create_official', $official);
            $id = $this->postJson('/api/v1/challenges', $base + ['visibility' => 'invite_only'])
                ->assertCreated()->json('data.id');
            foreach (['team' => $teamAllowed, 'club' => $clubAllowed, 'public' => $public, 'official' => $official] as $visibility => $allowed) {
                $payload = $base + ['visibility' => $visibility, 'team_id' => $team->id, 'club_id' => $club->id];
                $this->postJson('/api/v1/challenges', $payload)->assertStatus($allowed ? 201 : 403);
                if (! $allowed) {
                    $this->putJson("/api/v1/challenges/{$id}", $payload)->assertForbidden();
                }
            }
        }
        Sanctum::actingAs($athlete);
        $this->getJson('/api/v1/challenges?visibility=official')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_edit', false);
    }

    public function test_challenge_editor_rejects_empty_titles_bad_dates_and_values_outside_storage_precision(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $body = [
            'title' => 'Ä', 'visibility' => 'invite_only', 'metric' => 'custom', 'unit' => 'km',
            'target_value' => 0.01, 'frequency' => 'once', 'verification' => 'manual',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
            'status' => 'draft',
        ];
        $path = '/api/v1/challenges';
        foreach ([
            'title' => ['', '   ', "\u{00a0}\u{200b}\u{200d}", str_repeat('é', 141)],
            'ends_on' => ['2026-02-30', today()->subDay()->toDateString()],
            'target_value' => [0, -1, 1000000000, 0.001],
        ] as $field => $values) {
            foreach ($values as $invalid) {
                $this->postJson($path, [$field => $invalid] + $body)
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->assertDatabaseCount('challenges', 0);
        $this->postJson($path, $body)->assertCreated()->assertJsonPath('data.target_value', 0.01);
        $title = str_repeat('é', 138).'Ü🏃';
        $this->postJson($path, ['title' => $title, 'target_value' => 999999999] + $body)
            ->assertCreated()->assertJsonPath('data.title', $title);
    }

    public function test_create_and_update_keep_challenge_unicode_intact_at_each_code_point_limit(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $body = [
            'title' => str_repeat('é', 136).'Ü🏃é',
            'description' => str_repeat('🎽', 3000),
            'unit' => str_repeat('Ä', 23).'🏃',
            'visibility' => 'invite_only', 'metric' => 'custom', 'target_value' => 1,
            'frequency' => 'once', 'verification' => 'manual', 'status' => 'draft',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
        ];
        $path = '/api/v1/challenges';
        $keys = ['title', 'description', 'unit'];
        $over = array_map(fn ($value) => $value.'Z', array_intersect_key($body, array_flip($keys)));
        $this->postJson($path, $over + $body)->assertUnprocessable()->assertJsonValidationErrors($keys);
        $this->assertDatabaseCount('challenges', 0);
        $id = $this->postJson($path, $body)->assertCreated()->json('data.id');
        $url = "$path/$id";
        $this->putJson($url, $over + $body)->assertUnprocessable()->assertJsonValidationErrors($keys);
        $this->putJson($url, ['title' => "\u{200b} "] + $body)->assertUnprocessable()->assertJsonValidationErrors('title');
        $read = $this->getJson($url)->assertOk();
        foreach ($keys as $key) {
            $read->assertJsonPath("data.$key", $body[$key]);
        }
        $this->putJson($url, ['title' => ' Ö '] + $body)->assertOk()->assertJsonPath('data.title', 'Ö');
        $this->getJson($path.'?section=mine')->assertOk()->assertJsonPath('data.0.title', 'Ö');
    }

    public function test_stale_challenge_edits_are_rejected_even_in_the_same_second(): void
    {
        $this->freezeTime();
        $creator = User::factory()->create();
        Sanctum::actingAs($creator);
        $body = [
            'title' => 'Été München 🏃', 'visibility' => 'invite_only', 'metric' => 'sessions',
            'target_value' => 1, 'frequency' => 'once', 'verification' => 'manual',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
            'status' => 'draft',
        ];
        $created = $this->postJson('/api/v1/challenges', $body)->assertCreated()->json('data');
        $url = '/api/v1/challenges/'.$created['id'];
        $version = $created['edit_version'];
        $this->getJson($url)->assertOk()->assertJsonPath('data.edit_version', $version);
        $this->getJson('/api/v1/challenges?section=mine')->assertJsonPath('data.0.edit_version', $version);
        $this->putJson($url, ['edit_version' => 'broken'] + $body)->assertUnprocessable();
        $latest = $this->putJson($url, ['title' => 'A', 'edit_version' => $version] + $body)
            ->assertOk()->json('data.edit_version');
        $this->assertNotSame($version, $latest);
        $this->putJson($url, ['title' => 'B', 'edit_version' => $version] + $body)->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('data.title', 'A');
        Sanctum::actingAs(User::factory()->create());
        $this->putJson($url, ['edit_version' => $latest] + $body)->assertForbidden();
        Sanctum::actingAs($creator);
        $this->putJson($url, ['title' => 'B', 'edit_version' => $latest] + $body)
            ->assertOk()->assertJsonPath('data.title', 'B');
    }

    public function test_creator_can_save_edit_publish_and_delete_draft_challenge(): void
    {
        $creator = User::factory()->create();
        $friend = User::factory()->create();
        Friendship::query()->create(['user_id' => $creator->id, 'friend_id' => $friend->id]);
        Friendship::query()->create(['user_id' => $friend->id, 'friend_id' => $creator->id]);
        Sanctum::actingAs($creator);

        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Entwurf Challenge',
            'visibility' => 'invite_only',
            'metric' => 'sessions',
            'target_value' => 1,
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDay()->toDateString(),
            'status' => 'draft',
            'invitee_ids' => [$friend->id],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonCount(1, 'data.participants')
            ->json('data.id');

        Sanctum::actingAs($friend);
        $this->getJson("/api/v1/challenges/{$challengeId}")->assertNotFound();

        Sanctum::actingAs($creator);
        $this->putJson("/api/v1/challenges/{$challengeId}", [
            'title' => 'Veröffentlichte Challenge',
            'visibility' => 'invite_only',
            'metric' => 'sessions',
            'target_value' => 2,
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDay()->toDateString(),
            'status' => 'published',
            'invitee_ids' => [$friend->id],
        ])->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.title', 'Veröffentlichte Challenge')
            ->assertJsonPath('data.participants.1.status', 'pending');

        $this->deleteJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
    }

    public function test_admin_can_publish_a_public_challenge_that_any_user_can_join(): void
    {
        $admin = User::factory()->create();
        Role::findOrCreate('admin')->users()->attach($admin);
        $member = User::factory()->create();
        Sanctum::actingAs($admin);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Airmius Schritte-Woche',
            'visibility' => 'public',
            'metric' => 'steps',
            'target_value' => 10000,
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addWeek()->toDateString(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/challenges')->assertOk()->assertJsonPath('data.0.can_join', true);
        $this->postJson("/api/v1/challenges/{$challengeId}/join")
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => 'challenge.response',
        ]);
        $this->postJson("/api/v1/challenges/{$challengeId}/join")->assertOk();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_club_challenges_are_only_visible_inside_the_club(): void
    {
        $trainer = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $trainer->id]);
        $club->users()->attach($member->id, ['role' => 'member']);

        Sanctum::actingAs($trainer);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Interne Vereins-Challenge',
            'visibility' => 'club',
            'club_id' => $club->id,
            'metric' => 'duration_minutes',
            'target_value' => 30,
            'frequency' => 'daily',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addDays(3)->toDateString(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/challenges/{$challengeId}")->assertOk();
        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/challenges/{$challengeId}")->assertNotFound();
    }

    public function test_club_challenges_invite_notify_and_allow_members_to_respond(): void
    {
        $trainer = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $trainer->id]);
        $club->users()->attach($member->id, ['role' => 'member', 'membership_status' => 'active']);

        Sanctum::actingAs($trainer);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Vereins-Challenge mit Einladung',
            'visibility' => 'club',
            'club_id' => $club->id,
            'metric' => 'sessions',
            'target_value' => 3,
            'frequency' => 'weekly',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addWeek()->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.participants.1.user.id', $member->id)
            ->assertJsonPath('data.participants.1.status', 'pending')
            ->json('data.id');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'challenge.invitation',
        ]);

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/challenges/{$challengeId}")
            ->assertOk()
            ->assertJsonPath('data.my_participation.status', 'pending')
            ->assertJsonPath('data.can_join', false);
        $this->putJson("/api/v1/challenges/{$challengeId}/invitation", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $url = "/api/v1/challenges/{$challengeId}";
        $this->travel(1)->minutes();
        $this->putJson($url.'/invitation', ['status' => 'accepted'])->assertOk();
        $this->assertDatabaseCount('notifications', 2);

        $club->users()->updateExistingPivot($member->id, ['membership_status' => 'non_member']);
        $this->getJson($url)->assertNotFound();
        $club->users()->detach($member->id);
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/comments')->assertNotFound();
        $this->putJson($url.'/invitation', ['status' => 'accepted'])->assertNotFound();
        $this->putJson($url.'/check-ins/'.today()->toDateString(), ['value' => 3])->assertNotFound();

        Sanctum::actingAs($trainer);
        $this->postJson($url.'/comments', ['content' => 'Intern'])->assertCreated();
        $this->assertDatabaseCount('notifications', 2);
        $this->postJson($url.'/cancel')->assertOk();
        $this->putJson($url.'/invitation', ['status' => 'declined'])->assertUnprocessable();
        $this->putJson($url.'/check-ins/'.today()->toDateString(), ['value' => 3])->assertUnprocessable();
    }

    public function test_team_challenges_invite_team_members_to_respond(): void
    {
        $trainer = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $trainer->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $team->users()->attach($trainer->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach($member->id, ['role' => TeamRoles::PLAYER]);

        Sanctum::actingAs($trainer);
        $challengeId = $this->postJson('/api/v1/challenges', [
            'title' => 'Team-Challenge mit Einladung',
            'visibility' => 'team',
            'team_id' => $team->id,
            'metric' => 'sessions',
            'target_value' => 2,
            'frequency' => 'weekly',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addWeek()->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.participants.1.user.id', $member->id)
            ->assertJsonPath('data.participants.1.status', 'pending')
            ->json('data.id');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $member->id,
            'type' => 'challenge.invitation',
        ]);

        Sanctum::actingAs($member);
        $this->putJson("/api/v1/challenges/{$challengeId}/invitation", ['status' => 'declined'])
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');
    }

    public function test_scoped_event_right_controls_challenge_creation_without_global_coach_bypass(): void
    {
        $owner = User::factory()->create();
        $specialist = User::factory()->create();
        $deniedManager = User::factory()->create();
        $directCoach = User::factory()->create();
        $deniedDirectCoach = User::factory()->create();
        $foreignCoach = User::factory()->create();
        Role::findOrCreate('coach')->users()->attach($foreignCoach);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($specialist->id, ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($specialist->id, ['role' => TeamRoles::PLAYER]);
        $club->users()->attach($deniedManager->id, [
            'role' => 'manager',
            'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::EVENTS_EDIT => false],
        ]);
        $club->users()->attach($deniedDirectCoach->id, [
            'role' => 'member',
            'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::EVENTS_EDIT => false],
        ]);
        $team->users()->attach($directCoach->id, ['role' => TeamRoles::COACH]);
        $team->users()->attach($deniedDirectCoach->id, ['role' => TeamRoles::COACH]);
        $role = ClubRoleDefinition::query()->create([
            'club_id' => $club->id,
            'key' => 'challenge_editor',
            'name' => 'Challenge editor',
            'permissions' => [ClubPermissions::EVENTS_EDIT],
            'is_active' => true,
        ]);
        ClubRoleAssignment::query()->create([
            'club_id' => $club->id,
            'club_role_definition_id' => $role->id,
            'user_id' => $specialist->id,
            'scope_type' => 'club',
            'scope_key' => 'club',
            'assigned_by' => $owner->id,
        ]);
        $payload = fn (string $visibility, array $scope) => [
            'title' => 'Scoped Challenge',
            'visibility' => $visibility,
            ...$scope,
            'metric' => 'sessions',
            'target_value' => 3,
            'frequency' => 'weekly',
            'verification' => 'manual',
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->addWeek()->toDateString(),
        ];

        Sanctum::actingAs($specialist);
        $this->postJson('/api/v1/challenges', $payload('club', ['club_id' => $club->id]))
            ->assertCreated()
            ->assertJsonPath('data.club.id', $club->id);
        $this->postJson('/api/v1/challenges', $payload('team', ['team_id' => $team->id]))
            ->assertCreated()
            ->assertJsonPath('data.team.id', $team->id);

        Sanctum::actingAs($deniedManager);
        $this->postJson('/api/v1/challenges', $payload('club', ['club_id' => $club->id]))
            ->assertForbidden();

        Sanctum::actingAs($foreignCoach);
        $this->postJson('/api/v1/challenges', $payload('team', ['team_id' => $team->id]))
            ->assertForbidden();

        Sanctum::actingAs($directCoach);
        $directCoachChallengeId = $this->postJson('/api/v1/challenges', $payload('team', ['team_id' => $team->id]))
            ->assertCreated()
            ->assertJsonPath('data.can_cancel', true)
            ->json('data.id');

        $club->users()->attach($directCoach->id, [
            'role' => 'member',
            'membership_status' => 'active',
            'permission_overrides' => [ClubPermissions::EVENTS_EDIT => false],
        ]);
        $this->getJson("/api/v1/challenges/{$directCoachChallengeId}")
            ->assertOk()
            ->assertJsonPath('data.can_cancel', false);
        $this->postJson("/api/v1/challenges/{$directCoachChallengeId}/cancel")
            ->assertForbidden();

        Sanctum::actingAs($specialist);
        $this->getJson("/api/v1/challenges/{$directCoachChallengeId}")
            ->assertOk()
            ->assertJsonPath('data.can_cancel', true);
        $this->postJson("/api/v1/challenges/{$directCoachChallengeId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        Sanctum::actingAs($deniedDirectCoach);
        $this->postJson('/api/v1/challenges', $payload('team', ['team_id' => $team->id]))
            ->assertForbidden();
    }
}
