<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Club;
use App\Models\GamificationRule;
use App\Models\Permission;
use App\Models\Sport;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSportCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $manager = User::factory()->create([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $manager->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->actingAs($manager);

        return $manager;
    }

    public function test_both_catalogs_block_skill_and_matching_loss_and_preserve_legacy_club_on_rename(): void
    {
        $manager = $this->manager();
        $sports = collect(range(1, 151))->map(fn (int $id) => Sport::create([
            'name' => "Sport $id", 'slug' => "sport-$id", 'sort_order' => $id, 'is_active' => true,
        ]));
        $skill = $sports->last();
        $skill->skills()->create(['name' => 'Lauf', 'key' => 'run']);
        $match = $sports[149];
        DB::table('sport_matchings')->insert([
            'user_id' => $manager->id, 'sport_id' => $match->id, 'mode' => 'partner',
            'title' => 'QA', 'city' => 'QA', 'country_code' => 'DE', 'starts_at' => now(),
        ]);
        $legacy = $sports[148];
        $club = Club::factory()->create(['owner_id' => $manager->id, 'sport_type' => $legacy->name]);
        $this->put("/admin/sports/$legacy->id", [
            'name' => 'Läufe 🥇', 'slug' => $legacy->slug, 'sort_order' => 149,
        ])->assertRedirect();
        $this->assertSame($legacy->slug, $club->refresh()->sport_type);
        $items = $this->get('/admin/sports')->assertOk()->viewData('page')['props']['sports'];
        $this->assertCount(151, $items);
        foreach ([$skill, $match, $legacy] as $used) {
            $this->assertSame(1, collect($items)->firstWhere('id', $used->id)['usage_count']);
            $this->delete("/admin/sports/$used->id", ['confirmation' => 'delete'])->assertUnprocessable();
        }
        Sanctum::actingAs($manager, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson('/api/v1/admin/platform')->assertOk()->assertJsonCount(151, 'data.sports')
            ->assertJsonPath('data.sports.150.id', $skill->id)->assertJsonPath('data.sports.150.usage_count', 1)
            ->assertJsonPath('data.sports.149.usage_count', 1);
        foreach ([$skill, $match, $legacy] as $used) {
            $this->deleteJson("/api/v1/admin/platform/sports/$used->id", ['confirmation' => 'delete'])->assertUnprocessable();
        }
        $this->assertDatabaseHas('sport_skills', ['sport_id' => $skill->id]);
        $this->assertDatabaseHas('sport_matchings', ['sport_id' => $match->id]);
    }

    public function test_late_badge_icon_and_rule_survive_both_admin_paths(): void
    {
        $manager = $this->manager();
        foreach (range(1, 151) as $id) {
            $badge = Badge::create([
                'name' => "Abzeichen $id", 'key' => "badge_$id", 'actor_type' => 'sportler',
                'trigger' => 'xp', 'threshold' => $id, 'icon' => 'las la-medal',
            ]);
            $rule = GamificationRule::create([
                'key' => "rule_$id", 'actor_type' => 'sportler', 'category' => 'test',
                'label' => sprintf('Regel %03d', $id), 'xp_amount' => 1, 'trust_delta' => 0,
                'is_active' => true, 'is_penalty' => false,
            ]);
        }
        $badge->users()->attach($manager);
        $name = str_repeat('Ä', 119).'🏆';
        $badgePayload = ['name' => $name, 'icon' => 'las la-star'] + $badge->toArray();
        $rulePayload = ['xp_amount' => 500] + $rule->toArray();
        $this->put("/admin/badges/$badge->id", $badgePayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->put('/admin/gamification', ['rules' => [$rulePayload]])->assertRedirect()->assertSessionHasNoErrors();
        $this->delete("/admin/badges/$badge->id")->assertUnprocessable();
        $webBadges = $this->get('/admin/badges')->assertOk()->viewData('page')['props']['badges'];
        $badgeIndex = collect($webBadges)->search(fn ($item) => $item['id'] === $badge->id);
        $this->assertGreaterThanOrEqual(150, $badgeIndex);
        $this->assertSame('las la-star', $webBadges[$badgeIndex]['icon']);
        $this->assertSame(1, $webBadges[$badgeIndex]['users_count']);
        $webRules = $this->get('/admin/gamification')->assertOk()->viewData('page')['props']['rules'];
        $this->assertSame(500, $webRules['sportler']['test'][150]['xp_amount']);
        Sanctum::actingAs($manager, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $base = '/api/v1/admin/platform';
        $api = $this->getJson($base)->assertOk();
        $ruleIndex = collect($api->json('data.gamification_rules'))->search(fn ($item) => $item['id'] === $rule->id);
        $this->assertGreaterThanOrEqual(150, $ruleIndex);
        $api->assertJsonPath("data.badges.$badgeIndex.icon", 'las la-star')
            ->assertJsonPath("data.badges.$badgeIndex.name", $name)->assertJsonPath("data.gamification_rules.$ruleIndex.xp_amount", 500);
        foreach (['    ', $name.'x'] as $invalid) {
            $this->patchJson("$base/badges/$badge->id", ['name' => $invalid] + $badgePayload)
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->patchJson("$base/gamification-rules/$rule->id", ['xp_amount' => 501] + $rulePayload)->assertUnprocessable();
        $this->patchJson("$base/gamification-rules/$rule->id", ['xp_amount' => 42] + $rulePayload)->assertOk();
        $this->patchJson("$base/badges/$badge->id", ['icon' => 'las la-trophy'] + $badgePayload)->assertOk();
        $this->deleteJson("$base/badges/$badge->id")->assertUnprocessable();
        $this->getJson($base)->assertOk()->assertJsonPath("data.badges.$badgeIndex.icon", 'las la-trophy')
            ->assertJsonPath("data.gamification_rules.$ruleIndex.xp_amount", 42);
        $this->assertSame(1, $badge->users()->count());
        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("$base/badges/$badge->id", $badgePayload)->assertForbidden();
        $this->patchJson("$base/gamification-rules/$rule->id", $rulePayload)->assertForbidden();
    }
}
