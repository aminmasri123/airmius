<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubDepartment;
use App\Models\ClubPermissionDelegation;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\Team;
use App\Models\TeamRoleOffer;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\Performance\ResourceReadCache;
use App\Support\TeamRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeamListPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_team_selector_keeps_all_names_and_excludes_other_clubs(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $other = Club::factory()->create();
        Team::factory()->create(['club_id' => $other->id, 'name' => 'Fremder Verein']);
        $rows = [];
        foreach (range(1, 1001) as $n) {
            $rows[] = ['name' => sprintf('Équipe %04d Ä🏀 فريق', $n), 'club_id' => $club->id, 'sport_type' => 'basketball'];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            Team::query()->insert($chunk);
        }
        Sanctum::actingAs($owner);
        $url = '/api/v1/teams?choices=labels&per_page=50&club_id=';
        $this->getJson($url.$other->id)->assertForbidden();
        $names = [];
        for ($page = 1; $page <= 21; $page++) {
            [$result, $queries] = $this->measure($url.$club->id.'&page='.$page);
            $this->assertSame(1001, $result['meta']['total']);
            $this->assertSame(21, $result['meta']['last_page']);
            $this->assertLessThanOrEqual(10, $queries);
            foreach ($result['data'] as $entry) {
                $this->assertSame(['id', 'club_id', 'name', 'club_name'], array_keys($entry));
                $this->assertSame($club->id, $entry['club_id']);
                $names[] = $entry['name'];
            }
        }
        $this->assertSame(array_column($rows, 'name'), $names);
    }

    public function test_paginated_rosters_keep_all_300_players_with_bounded_queries_for_the_owner_and_a_player(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $counts = [];
        $rosters = [];
        foreach (range(1, 15) as $number) {
            $team = Team::factory()->create(['club_id' => $club->id, 'name' => sprintf('Roster %02d', $number)]);
            $players = User::factory()->count(20)->create();
            $club->users()->attach($players, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
            $team->users()->attach($players, ['role' => TeamRoles::PLAYER]);
            $rosters[$team->id] = $players->modelKeys();
        }
        $viewer = $players->last();
        $url = "/api/v1/teams?club_id={$club->id}";

        foreach ([$owner, $viewer] as $actor) {
            Sanctum::actingAs($actor);
            [$first] = $this->measure($url.'&per_page=10');
            [$second] = $this->measure($url.'&per_page=10&page=2');
            [$all, $count] = $this->measure($url.'&per_page=50');
            $this->assertSame(15, $all['meta']['total']);
            $this->assertSame(array_keys($rosters), array_column([...$first['data'], ...$second['data']], 'id'));
            $this->assertSame([...$first['data'], ...$second['data']], $all['data']);
            foreach ($all['data'] as $row) {
                $this->assertEqualsCanonicalizing($rosters[$row['id']], array_column($row['users'], 'id'));
                $this->assertSame($actor->is($owner), $row['can_manage']);
                $this->assertSame($actor->is($owner), $row['club']['can_delete']);
            }
            $counts[$actor->id] = $count;
        }

        Team::factory()->count(35)->create(['club_id' => $club->id]);
        [$full, $fullCount] = $this->measure($url.'&per_page=50');
        fwrite(STDERR, "\nTeam list SQL (owner/player 15 teams, player 50 teams): {$counts[$owner->id]}/{$counts[$viewer->id]}/{$fullCount}\n");
        $this->assertCount(50, $full['data']);
        $this->assertLessThanOrEqual($counts[$viewer->id] + 5, $fullCount);

        Team::factory()->create(['club_id' => $club->id]);
        Team::where('club_id', $club->id)->update(['name' => 'Gleichnamiger Kader']);
        [$first] = $this->measure($url.'&per_page=50');
        [$last] = $this->measure($url.'&per_page=50&page=2');
        $this->assertSame(2, $first['meta']['last_page']);
        $this->assertCount(1, $last['data']);
        $this->assertSame(
            Team::where('club_id', $club->id)->orderBy('id')->pluck('id')->all(),
            array_column([...$first['data'], ...$last['data']], 'id')
        );

        [$labels, $labelCount] = $this->measure($url.'&choices=labels&per_page=50');
        [$tail] = $this->measure($url.'&choices=labels&per_page=50&page=2');
        $this->assertSame(2, $labels['meta']['last_page']);
        $this->assertSame(
            array_column([...$first['data'], ...$last['data']], 'id'),
            array_column([...$labels['data'], ...$tail['data']], 'id')
        );
        $this->assertSame(['id', 'club_id', 'name', 'club_name'], array_keys($tail['data'][0]));
        $this->assertLessThan($fullCount, $labelCount);
        $this->assertLessThan(strlen(json_encode($first)) / 5, strlen(json_encode($labels)));
        foreach (['training', 'exercise', 'feed'] as $mode) {
            [$choices] = $this->measure($url."&choices=$mode&per_page=50");
            $this->assertCount(50, $choices['data']);
            foreach ($choices['data'] as $i => $item) {
                $this->assertSame($first['data'][$i]['id'], $item['id']);
                $this->assertArrayNotHasKey('role_offers', $item);
                $this->assertArrayNotHasKey('club', $item);
                if ($mode === 'exercise') {
                    $this->assertSame($first['data'][$i]['can_create_training_exercises'], $item['can_create_training_exercises']);
                }
                if ($mode === 'training') {
                    $this->assertSame($first['data'][$i]['can_manage'], $item['can_manage']);
                    $this->assertSame($first['data'][$i]['viewer_is_member'], $item['viewer_is_member']);
                    if ($item['viewer_is_member']) {
                        $this->assertSame(['id', 'name'], array_keys($item['users'][0]));
                        $this->assertEqualsCanonicalizing($rosters[$item['id']], array_column($item['users'], 'id'));
                        continue;
                    }
                }
                $this->assertArrayNotHasKey('users', $item);
            }
        }
    }

    public function test_team_choices_follow_membership_club_and_publication_rules_on_each_request(): void
    {
        [$owner, $member, $other] = User::factory()->count(3)->create()->all();
        $club = Club::factory()->create(['owner_id' => $owner->id, 'members_can_post_to_teams' => true]);
        $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
        $a = Team::factory()->create(['club_id' => $club->id, 'name' => 'A']);
        $b = Team::factory()->create(['club_id' => $club->id, 'name' => 'B']);
        $a->users()->attach($member, ['role' => TeamRoles::PLAYER]);
        Sanctum::actingAs($member);
        $url = '/api/v1/teams?choices=';
        $this->getJson($url.'chat')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
        $this->getJson($url.'feed')->assertOk()->assertJsonPath('data.0.can_post', true)->assertJsonPath('data.1.can_post', false);
        $club->update(['members_can_post_to_teams' => false]);
        $this->getJson($url.'feed')->assertOk()->assertJsonPath('data.0.can_post', false);
        $this->getJson($url.'unknown')->assertUnprocessable();
        $club->users()->updateExistingPivot($member->id, ['membership_status' => 'former']);
        foreach (['labels', 'chat', 'training', 'feed', 'exercise'] as $mode) {
            $this->getJson($url.$mode)->assertOk()->assertJsonCount(0, 'data');
            $this->getJson($url.$mode.'&club_id='.$club->id)->assertForbidden();
        }
        Sanctum::actingAs($other);
        $this->getJson($url.'labels')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($owner);
        $this->getJson($url.'feed')->assertOk()->assertJsonPath('data.1.id', $b->id)->assertJsonPath('data.1.can_post', true);
        $this->getJson($url.'chat')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_reloading_rechecks_each_club_team_offer_and_expiring_department_grant(): void
    {
        [$owner, $member, $other] = User::factory()->count(3)->create()->all();
        $a = Club::factory()->create(['owner_id' => $owner->id]);
        $b = Club::factory()->create(['owner_id' => $other->id]);
        foreach ([$a, $b] as $club) {
            $club->users()->attach($member, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
        }
        $department = ClubDepartment::create(['club_id' => $a->id, 'name' => 'Jugend']);
        $alpha = Team::factory()->create(['club_id' => $a->id, 'club_department_id' => $department->id]);
        $beta = Team::factory()->create(['club_id' => $a->id]);
        $gamma = Team::factory()->create(['club_id' => $b->id]);
        $gamma->users()->attach($member, ['role' => TeamRoles::COACH]);
        $role = ClubRoleDefinition::create([
            'club_id' => $a->id, 'key' => 'scoped', 'name' => 'Teamverwaltung',
            'permissions' => [ClubPermissions::TEAMS_EDIT], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $a->id, 'user_id' => $member->id, 'assigned_by' => $owner->id,
            'club_role_definition_id' => $role->id, 'scope_type' => 'team',
            'scope_id' => $beta->id, 'scope_key' => 'team:'.$beta->id,
        ]);
        ClubPermissionDelegation::create([
            'club_id' => $a->id, 'grantor_user_id' => $owner->id, 'grantee_user_id' => $member->id,
            'permissions' => [ClubPermissions::TEAMS_EDIT], 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour(),
            'scope_type' => 'department', 'scope_id' => $department->id, 'scope_key' => 'department:'.$department->id,
        ]);
        foreach ([$member, $other] as $recipient) {
            $alpha->users()->attach($recipient, ['role' => TeamRoles::PLAYER]);
            TeamRoleOffer::create([
                'team_id' => $alpha->id, 'proposer_id' => $owner->id, 'recipient_id' => $recipient->id,
                'role' => TeamRoles::COACH, 'previous_role' => TeamRoles::PLAYER, 'expires_at' => now()->addDay(),
            ]);
        }

        $load = function (User $actor) {
            Sanctum::actingAs($actor);
            $rows = $this->getJson('/api/v1/teams')->assertOk()->json('data');
            $this->assertFalse(request()->attributes->has(ResourceReadCache::class));

            return collect($rows)->keyBy('id');
        };
        $owned = $load($owner);
        $this->assertCount(2, $owned[$alpha->id]['role_offers']);
        $this->assertTrue($owned[$alpha->id]['role_offers'][0]['can_cancel']);
        $this->assertFalse($owned->has($gamma->id));

        $rows = $load($member);
        $this->assertTrue($rows[$alpha->id]['can_manage']);
        $this->assertTrue($rows[$beta->id]['can_manage']);
        $this->assertFalse($rows[$gamma->id]['can_manage']);
        $this->assertTrue($rows[$gamma->id]['can_manage_members']);
        $this->assertFalse($rows[$alpha->id]['can_manage_members']);
        $this->assertSame([$member->id], array_column($rows[$alpha->id]['role_offers'], 'recipient_id'));
        $this->assertFalse($rows[$alpha->id]['role_offers'][0]['can_cancel']);
        $this->assertTrue($rows[$alpha->id]['role_offers'][0]['can_respond']);

        $role->update(['is_active' => false]);
        $gamma->users()->updateExistingPivot($member->id, ['role' => TeamRoles::PLAYER]);
        $rows = $load($member);
        $this->assertTrue($rows[$alpha->id]['can_manage']);
        $this->assertFalse($rows[$beta->id]['can_manage']);
        $this->assertFalse($rows[$gamma->id]['can_manage_members']);
        $this->travel(2)->hours();
        $this->assertFalse($load($member)[$alpha->id]['can_manage']);
    }

    private function measure(string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $start = hrtime(true);
            $response = $this->getJson($url)->assertOk();
            $elapsedMs = (hrtime(true) - $start) / 1e6;
            $payload = $response->json();
            $count = count(DB::getQueryLog());
            if (getenv('QA_TEAM_METRICS') === '1') {
                fprintf(STDERR, "\nTeam list rows=%d bytes=%d SQL=%d ms=%.1f\n",
                    count($payload['data']), strlen($response->getContent()), $count, $elapsedMs);
            }
        } finally {
            DB::disableQueryLog();
        }

        $this->assertLessThanOrEqual(100, $count, "Team listing used {$count} SQL queries.");

        return [$payload, $count];
    }
}
