<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminRoleListsParityTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/platform';
    private const WEB = '/admin';
    private const LIST = '/role-assignments';
    private User $actor;
    private Role $reader;
    private Role $locked;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->actor = User::factory()->create();
        $this->actor->givePermissionTo(Permission::findOrCreate('users.assign_roles', 'web'));
        $this->reader = Role::findOrCreate('qa_reader', 'web');
        $this->locked = Role::findOrCreate('qa_locked', 'web');
        $this->locked->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
    }

    private function assertCountOnBoth(int $count): void
    {
        auth()->forgetGuards();
        $web = $this->actingAs($this->actor, 'web')->get(self::WEB.'/roles-permissions')
            ->assertOk()->viewData('page')['props'];
        Sanctum::actingAs($this->actor);
        $api = $this->getJson(self::API)->assertOk()->json('data');
        foreach ([$web, $api] as $catalog) {
            $role = collect($catalog['roles'])->firstWhere('id', $this->reader->id);
            $this->assertSame($count, $role['users_count']);
            $this->assertSame($count === 0, $role['can_delete']);
            $this->assertTrue($role['can_assign']);
            $this->assertFalse(collect($catalog['roles'])->firstWhere('id', $this->locked->id)['can_assign']);
        }
    }

    public function test_both_channels_recover_the_filtered_last_page_and_refresh_counts(): void
    {
        foreach (range(1, 41) as $index) {
            $last = User::factory()->create(['name' => 'Gleich 🏐']);
            $last->assignRole($this->reader);
        }
        $last->assignRole($this->locked);
        $this->assertCountOnBoth(41);
        $query = '?'.http_build_query(['q' => 'Gleich 🏐', 'role' => $this->reader->name, 'assigned_only' => 1, 'page' => 3]);
        foreach ([self::API, self::WEB] as $base) {
            $this->getJson($base.self::LIST.$query)->assertOk()->assertJsonCount(1, 'data.users.data')
                ->assertJsonPath('data.users.data.0.id', $last->id);
        }
        $this->patchJson(self::WEB.self::LIST.'/'.$last->id, [
            'roles' => [$this->locked->name], 'expected_roles' => [$this->locked->name, $this->reader->name],
        ])->assertOk();
        $this->assertCountOnBoth(40);
        foreach ([self::API, self::WEB] as $base) {
            $this->getJson($base.self::LIST.$query)->assertOk()->assertJsonCount(20, 'data.users.data')
                ->assertJsonPath('data.users.current_page', 2)->assertJsonPath('data.users.total', 40);
        }
        $this->patchJson(self::API.self::LIST.'/'.$last->id, [
            'roles' => [$this->reader->name, $this->locked->name], 'expected_roles' => [$this->locked->name],
        ])->assertOk();
        $this->assertCountOnBoth(41);
        $this->getJson(self::WEB.self::LIST.$query)->assertOk()->assertJsonPath('data.users.data.0.id', $last->id);
    }

    public function test_protected_people_stay_hidden_and_locked_roles_cannot_be_changed(): void
    {
        $protected = Role::findOrCreate('security_admin', 'web');
        $hidden = User::factory()->create();
        $hidden->assignRole($protected);
        $target = User::factory()->create();
        $target->assignRole($this->locked);
        $this->assertCountOnBoth(0);
        foreach ([self::WEB, self::API] as $base) {
            $this->getJson($base.self::LIST.'?user_id='.$hidden->id)->assertOk()->assertJsonCount(0, 'data.users.data');
            $roles = collect($this->getJson($base.self::LIST.'?user_id='.$target->id)->assertOk()->json('data.roles'))->keyBy('name');
            $this->assertFalse($roles->has('security_admin'));
            $this->assertFalse($roles->get('qa_locked')['can_assign']);
            $this->assertTrue($roles->get('qa_reader')['can_assign']);
            $this->patchJson($base.self::LIST.'/'.$hidden->id, [
                'roles' => [], 'expected_roles' => [$protected->name],
            ])->assertForbidden();
            $this->patchJson($base.self::LIST.'/'.$target->id, [
                'roles' => [], 'expected_roles' => [$this->locked->name],
            ])->assertForbidden();
            $this->postJson($base.'/permissions', ['name' => 'qa.denied'])->assertForbidden();
        }
        $this->assertTrue($hidden->fresh()->hasRole($protected->name));
        $this->assertTrue($target->fresh()->hasRole($this->locked->name));
        $this->assertDatabaseMissing('permissions', ['name' => 'qa.denied']);
    }

    public function test_permission_catalog_creation_validation_and_existing_route_limits_match(): void
    {
        $this->actor->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actor->forceFill(['two_factor_secret' => 'qa', 'two_factor_confirmed_at' => now()])->save();
        Sanctum::actingAs($this->actor, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->postJson(self::WEB.'/permissions', ['name' => 'qa.denied'])
            ->assertForbidden()->assertJsonPath('code', AdminTwoFactor::STEP_UP_ERROR_CODE);
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        foreach ([self::WEB, self::API] as $base) {
            $this->postJson($base.'/permissions', ['name' => 'QA INVALID'])->assertJsonValidationErrors('name');
            $this->postJson($base.'/permissions', ['name' => 'qa.valid', 'description' => str_repeat('x', 256)])
                ->assertJsonValidationErrors('description');
        }
        $this->postJson(self::API.'/permissions', ['name' => 'qa.valid', 'description' => str_repeat('x', 255)])->assertCreated();
        $this->postJson(self::WEB.'/permissions', ['name' => 'qa.valid'])->assertJsonValidationErrors('name');
        $this->get(self::WEB.'/roles-permissions')->assertOk()->assertSee('qa.valid');
        $this->post(self::WEB.'/permissions', ['name' => 'qa.web_2'])->assertRedirect();
        $this->getJson(self::API)->assertOk()->assertSee('qa.web_2');
        $this->assertFalse(collect(app('router')->getRoutes()->getRoutes())->contains(
            fn ($route) => in_array($route->uri(), ['admin/permissions/{permission}', 'api/v1/admin/platform/permissions/{permission}'], true)
        ));
    }
}
