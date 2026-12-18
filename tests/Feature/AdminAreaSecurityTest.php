<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAreaSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_super_admin_cannot_assign_high_risk_permissions(): void
    {
        Permission::create(['name' => 'users.assign_roles', 'guard_name' => 'web']);
        Permission::create(['name' => 'system.manage', 'guard_name' => 'web']);

        $managerRole = Role::create(['name' => 'role_manager', 'guard_name' => 'web']);
        $managerRole->givePermissionTo('users.assign_roles');

        $user = User::factory()->create();
        $user->assignRole($managerRole);

        $targetRole = Role::create(['name' => 'team_helper', 'guard_name' => 'web']);

        $response = $this
            ->actingAs($user)
            ->put(route('roles.update', $targetRole), [
                'description' => 'Team helper',
                'permissions' => ['system.manage'],
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('authorization');
        $this->assertFalse($targetRole->fresh()->hasPermissionTo('system.manage'));
    }

    public function test_role_manager_cannot_assign_or_edit_protected_platform_roles(): void
    {
        Permission::findOrCreate('users.edit', 'web');
        Permission::findOrCreate('users.assign_roles', 'web');

        $manager = User::factory()->create();
        $manager->givePermissionTo(['users.edit', 'users.assign_roles']);
        $target = User::factory()->create();
        Role::findOrCreate('super_admin', 'web');

        $this->actingAs($manager)
            ->put(route('members.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'profile_visibility' => 'private',
                'roles' => ['super_admin'],
            ])
            ->assertRedirect()->assertSessionHasErrors('authorization');

        $this->assertFalse($target->fresh()->hasRole('super_admin'));

        $target->assignRole('super_admin');
        $this->actingAs($manager)
            ->get(route('members.edit', $target))
            ->assertForbidden();
    }

    public function test_only_super_admin_can_delete_a_protected_platform_account(): void
    {
        Permission::findOrCreate('users.delete', 'web');
        $manager = User::factory()->create();
        $manager->givePermissionTo('users.delete');
        $target = User::factory()->create();
        $target->assignRole(Role::findOrCreate('system_admin', 'web'));

        $this->actingAs($manager)
            ->delete(route('members.destroy', $target))
            ->assertRedirect()->assertSessionHasErrors('authorization');

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_unverified_admin_user_cannot_open_admin_area(): void
    {
        Permission::create(['name' => 'system.manage', 'guard_name' => 'web']);

        $role = Role::create(['name' => 'system_operator', 'guard_name' => 'web']);
        $role->givePermissionTo('system.manage');

        $user = User::factory()->unverified()->create();
        $user->assignRole($role);

        $this
            ->actingAs($user)
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_platform_admin_without_confirmed_two_factor_is_redirected_to_settings(): void
    {
        [$user] = $this->platformAdmin();

        $this
            ->actingAs($user)
            ->get(route('admin.settings.index'))
            ->assertRedirect(route('auth.settings', ['tab' => 'security']))
            ->assertSessionHas('error', AdminTwoFactor::MESSAGE);
    }

    public function test_platform_admin_with_confirmed_two_factor_can_open_admin_area(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $this
            ->actingAs($user)
            ->get(route('admin.settings.index'))
            ->assertOk();
    }

    public function test_platform_admin_api_requires_confirmed_two_factor(): void
    {
        [$user] = $this->platformAdmin();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/commerce')
            ->assertForbidden()
            ->assertJsonPath('code', AdminTwoFactor::ERROR_CODE)
            ->assertJsonPath('message', AdminTwoFactor::MESSAGE);
    }

    public function test_platform_admin_mutations_require_fresh_password_step_up(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $this
            ->actingAs($user)
            ->post(route('admin.sports.store'), [
                'name' => 'Sensitive Sport',
                'slug' => 'sensitive-sport',
                'category' => 'team',
            ])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHas('error', AdminTwoFactor::STEP_UP_MESSAGE);
    }

    public function test_platform_admin_returns_to_previous_admin_page_after_password_step_up(): void
    {
        [$user] = $this->platformAdmin([
            'password' => bcrypt('secret-admin-pass'),
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $originUrl = route('admin.sports.index');

        $this
            ->actingAs($user)
            ->from($originUrl)
            ->post(route('admin.sports.store'), [
                'name' => 'Sensitive Sport',
                'slug' => 'sensitive-sport',
                'category' => 'team',
            ])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHas('url.intended', $originUrl);

        $this
            ->actingAs($user)
            ->post(route('password.confirm.store'), [
                'password' => 'secret-admin-pass',
            ])
            ->assertRedirect($originUrl);
    }

    public function test_platform_admin_password_step_up_ignores_external_referer(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        $this
            ->actingAs($user)
            ->withHeader('Referer', 'https://evil.example/phish')
            ->post(route('admin.sports.store'), [
                'name' => 'Sensitive Sport',
                'slug' => 'sensitive-sport',
                'category' => 'team',
            ])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionMissing('url.intended');
    }

    public function test_platform_admin_can_create_product_without_password_step_up(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        Permission::findOrCreate('subscriptions.manage', 'web');
        $user->givePermissionTo('subscriptions.manage');

        $response = $this
            ->actingAs($user)
            ->post(route('admin.commerce.products.store'), []);

        $response->assertSessionHasErrors()->assertRedirect();
        $this->assertNotSame(route('password.confirm'), $response->headers->get('Location'));
    }

    public function test_platform_admin_can_explicitly_publish_a_product_with_quality_issues(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);
        Permission::findOrCreate('subscriptions.manage', 'web');
        $user->givePermissionTo('subscriptions.manage');

        $payload = [
            'title' => 'Laufschuhe Airmius',
            'description' => 'Kurze Beschreibung',
            'category' => 'product',
            'price_cents' => 3999,
            'currency' => 'EUR',
            'status' => 'published',
        ];

        $this->actingAs($user)->post(route('admin.commerce.products.store'), $payload)
            ->assertSessionHasNoErrors();
        $product = \App\Models\MarketplaceProduct::query()->where('title', $payload['title'])->sole();
        $this->assertSame('review', $product->status);

        $url = route('admin.commerce.products.update', $product);
        $this->withSession(['auth.password_confirmed_at' => time()])
            ->put($url, $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('review', $product->fresh()->status);

        $this->put($url, [...$payload, 'override_quality' => true])
            ->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame('published', $product->status);
        $this->assertSame('approved', $product->moderation_status);
        $this->assertNull($product->rejection_reason);
    }

    public function test_platform_admin_api_can_create_product_without_mobile_step_up(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/admin/commerce/products', [])
            ->assertUnprocessable()
            ->assertJsonMissing(['code' => AdminTwoFactor::STEP_UP_ERROR_CODE]);
    }

    public function test_platform_admin_api_requires_fresh_mobile_step_up_token(): void
    {
        [$user] = $this->platformAdmin([
            'two_factor_secret' => 'encrypted-test-secret',
            'two_factor_confirmed_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/commerce')
            ->assertForbidden()
            ->assertJsonPath('code', AdminTwoFactor::STEP_UP_ERROR_CODE)
            ->assertJsonPath('message', AdminTwoFactor::STEP_UP_MESSAGE);

        Sanctum::actingAs($user, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);

        $this->getJson('/api/v1/admin/commerce')->assertOk();
    }

    private function platformAdmin(array $attributes = []): array
    {
        Permission::findOrCreate('system.manage', 'web');
        Permission::findOrCreate('commerce.manage', 'web');

        $role = Role::findOrCreate('super_admin', 'web');
        $role->givePermissionTo(['system.manage', 'commerce.manage']);

        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return [$user, $role];
    }
}
