<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Club;
use App\Models\CommerceOrder;
use App\Models\MarketplaceProduct;
use App\Models\PaymentCheckout;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserBadge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class UiEntryPointTest extends TestCase
{
    use RefreshDatabase;

    private function shows(string $url, string $component, array $expected = []): void
    {
        $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use ($component, $expected) {
            $page->component($component);
            foreach ($expected as $key => $value) {
                $page->where($key, $value);
            }
        });
    }

    public static function administratorPages(): array
    {
        return [
            ['/admin/commerce/club-payouts', 'Admin/Commerce/ClubPayouts', 'subscriptions.manage'],
            ['/admin/provider-costs', 'Admin/ProviderCosts/Index', 'system.manage'],
            ['/admin/badges', 'Badges/Index', 'system.manage'],
            ['/admin/blog-categories', 'Blogs/Categories', 'blog.manage'],
            ['/admin/gamification', 'GamificationRules/Index', 'system.manage'],
            ['/admin/roles-permissions', 'RolesPermissions/Index', 'users.assign_roles'],
            ['/admin/users/create', 'Users/Create', 'users.create'],
            ['/admin/members/create', 'Users/Create', 'users.create'],
            ['/admin/users/{user}/edit', 'Users/Edit', 'users.edit'],
            ['/admin/members/{user}/edit', 'Users/Edit', 'users.edit'],
        ];
    }

    #[DataProvider('administratorPages')]
    public function test_admin_screen_requires_the_right_permission(string $uri, string $component, string $permission): void
    {
        $subject = User::factory()->create();
        $url = str_replace('{user}', (string) $subject->id, $uri);
        $viewer = User::factory()->create(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($viewer)->get($url)->assertForbidden();
        $viewer->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $this->actingAs($viewer->fresh());
        $this->shows($url, 'Auth/Dashboard/'.$component, $component === 'Users/Edit'
            ? ['user.id' => $subject->id, 'canManageRoles' => false, 'canManageSubscriptions' => false]
            : []);
    }

    public static function roleLists(): array
    {
        return [['web'], ['api']];
    }

    #[DataProvider('roleLists')]
    public function test_role_lists_serialize_permissions_after_library_model_registration(string $channel): void
    {
        $manager = User::factory()->create(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()]);
        $role = Role::findOrCreate('qa_role', 'web');
        $manager->givePermissionTo(Permission::findOrCreate('users.assign_roles', 'web'));
        $entry = Permission::findOrCreate('qa.test_permission', 'web');
        $role->givePermissionTo($entry);
        $expected = [['id' => $entry->id, 'name' => $entry->name, 'description' => $entry->description]];
        if ($channel === 'web') {
            $this->actingAs($manager)->get('/admin/roles-permissions')->assertOk()->assertInertia(fn ($page) => $page
                ->where('roles', fn ($list) => $list->firstWhere('id', $role->id)['permissions'] === $expected));

            return;
        }
        Sanctum::actingAs($manager);
        $result = $this->getJson('/api/v1/admin/platform')->assertOk()->json('data.roles');
        $this->assertSame($expected, collect($result)->firstWhere('id', $role->id)['permissions']);
    }

    public function test_role_manager_sees_the_same_available_actions_and_permission_limits_in_web_and_app(): void
    {
        $manager = User::factory()->create(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()]);
        $viewer = User::factory()->create();
        $allowed = Permission::findOrCreate('qa.read', 'web');
        $locked = Permission::findOrCreate('qa.other', 'web');
        $manager->givePermissionTo(Permission::findOrCreate('users.assign_roles', 'web'), $allowed);
        $custom = Role::findOrCreate('qa_custom', 'web');
        $custom->givePermissionTo($allowed);
        $viewer->assignRole($custom);
        $outside = Role::findOrCreate('qa_locked', 'web');
        $outside->givePermissionTo($locked);
        $system = Role::findOrCreate('super_admin', 'web');
        $web = $this->actingAs($manager)->get('/admin/roles-permissions')->assertOk()->viewData('page')['props'];
        Sanctum::actingAs($manager);
        $api = $this->getJson('/api/v1/admin/platform')->assertOk()->json('data');
        $this->assertFalse($web['canCreatePermission']);
        $this->assertFalse($api['abilities']['permissions_create']);
        foreach ([$web, $api] as $data) {
            $roles = collect($data['roles'])->keyBy('id');
            $this->assertFalse($roles[$custom->id]['can_delete']);
            $this->assertTrue($roles[$custom->id]['can_edit']);
            $this->assertFalse($roles[$system->id]['can_edit']);
            $this->assertFalse($roles[$system->id]['can_assign']);
            $this->assertFalse($roles[$outside->id]['can_edit']);
            $this->assertFalse($roles[$outside->id]['can_assign']);
            $items = collect($data['permissionGroups'] ?? $data['permission_groups'])->pluck('items')->flatten(1)->keyBy('name');
            $this->assertTrue($items['qa.read']['selectable']);
            $this->assertFalse($items['qa.other']['selectable']);
            $this->assertFalse($items['users.assign_roles']['selectable']);
        }
    }

    public function test_super_admin_still_has_the_system_role_actions_allowed_by_the_assignment_service(): void
    {
        $manager = User::factory()->create(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()]);
        $role = Role::findOrCreate('super_admin', 'web');
        $manager->assignRole($role);
        $manager->givePermissionTo(Permission::findOrCreate('users.assign_roles', 'web'));
        $props = $this->actingAs($manager)->get('/admin/roles-permissions')->assertOk()->viewData('page')['props'];
        $this->assertTrue($props['canCreatePermission']);
        $system = collect($props['roles'])->firstWhere('id', $role->id);
        $this->assertTrue($system['can_assign']);
        $this->assertTrue($system['can_edit']);
        $this->assertFalse($system['can_delete']);
    }

    public static function personalPages(): array
    {
        return [
            ['/challenges', 'Challenges/Index'],
            ['/planning', 'Planning/Index'],
            ['/settings/roles/trainer-application', 'RoleApplications/Trainer'],
            ['/settings/daten-loeschen', 'Settings/DataErasure'],
            ['/sponsor-werden', 'SponsorApplications/Create'],
            ['/trainer-resignation', 'TrainerCockpit/Resignation'],
            ['/training/availability', 'Training/Availability'],
        ];
    }

    #[DataProvider('personalPages')]
    public function test_personal_pages_are_not_guest_pages(string $url, string $component): void
    {
        $this->get($url)->assertRedirect();
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->shows($url, 'Auth/Dashboard/'.$component, ['auth.user.id' => $user->id]);
    }

    public function test_public_pages_and_guardian_flow_use_separate_entry_points(): void
    {
        $this->shows('/top-inhalte', 'Guest/Top-Inhalte');
        $this->shows('/gamification', 'Guest/Gamification');
        $this->shows('/eltern-login', 'Guardian/Login');
        $this->get('/eltern/konto-erstellen')->assertRedirect(route('guardian-access.create'));
        $verified = ['guardian_access_verified_email' => 'qa-guardian@example.test'];
        $this->withSession($verified + ['guardian_access_verified_at' => now()->subDay()->toIso8601String()])
            ->get('/eltern/konto-erstellen')->assertRedirect(route('guardian-access.create'));
        $this->withSession($verified + ['guardian_access_verified_at' => now()->toIso8601String()]);
        $this->shows('/eltern/konto-erstellen', 'Guardian/CreateAccount', [
            'email' => 'qa-guardian@example.test', 'hasExistingAccount' => false,
        ]);
    }

    public function test_two_factor_challenge_requires_a_pending_login(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
        $user = User::factory()->create(['two_factor_secret' => encrypt('synthetic'), 'two_factor_confirmed_at' => now()]);
        $this->withSession(['login.id' => $user->id]);
        $this->shows('/two-factor-challenge', 'Auth/TwoFactorChallenge');
        $this->assertGuest();
    }

    public function test_club_communication_and_deletion_use_the_club_in_the_url(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        foreach (['communication' => 'Communication', 'settings/deletion' => 'DeletionSettings'] as $suffix => $view) {
            $url = '/clubs/'.$club->id.'/'.$suffix;
            $this->actingAs($other)->get($url)->assertForbidden();
            $this->actingAs($owner);
            $this->shows($url, 'Auth/Dashboard/Clubs/'.$view, ['club.id' => $club->id]);
        }
    }

    public function test_badge_detail_is_only_shown_to_its_owner_or_an_authorized_admin(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $badge = Badge::create([
            'key' => 'qa_content', 'name' => 'QA Award', 'actor_type' => 'sportler',
            'trigger' => 'reason', 'threshold' => 1,
        ]);
        $award = UserBadge::create(['user_id' => $owner->id, 'badge_id' => $badge->id, 'reason' => 'content_created']);
        $this->actingAs($other)->get('/badges/'.$award->id)->assertForbidden();
        $this->actingAs($owner);
        $this->shows('/badges/'.$award->id, 'Auth/Dashboard/Badges/Show', ['award.badge.id' => $badge->id]);
    }

    public function test_checkout_views_separate_private_orders_and_subscription_transfers(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        [$owner, $other] = User::factory()->count(2)->create();
        $product = MarketplaceProduct::create(['user_id' => $owner->id, 'title' => 'QA product', 'status' => 'draft']);
        $order = CommerceOrder::create([
            'user_id' => $owner->id, 'type' => 'marketplace_product', 'orderable_id' => $product->id,
            'orderable_type' => MarketplaceProduct::class, 'provider' => 'bank_transfer',
            'status' => 'awaiting_transfer', 'amount_cents' => 500, 'currency' => 'EUR',
        ]);
        $plan = SubscriptionPlan::create([
            'slug' => 'qa-test-plan', 'name' => 'QA plan', 'target_actor' => 'sportler', 'monthly_price_cents' => 500,
        ]);
        $checkout = PaymentCheckout::create([
            'user_id' => $owner->id, 'subscription_plan_id' => $plan->id, 'provider' => 'bank_transfer',
            'status' => 'awaiting_transfer', 'amount_cents' => 500, 'currency' => 'EUR',
            'payment_reference' => 'QA-TEST-TRANSFER', 'billing_interval' => 'monthly',
        ]);
        $this->actingAs($other)->get('/commerce/products/'.$product->id)->assertNotFound();
        $this->actingAs($owner);
        $this->shows('/commerce/products/'.$product->id, 'Auth/Dashboard/Commerce/ProductShow', ['product.id' => $product->id]);
        foreach (['commerce' => $order, 'subscriptions' => $checkout] as $route => $record) {
            $url = '/checkout/'.$route.'/'.$record->id.'/bank-transfer';
            $this->actingAs($other)->get($url)->assertForbidden();
            $this->actingAs($owner);
            $this->shows($url, 'Auth/Dashboard/'.ucfirst($route).'/BankTransfer', [
                ($route === 'commerce' ? 'order.id' : 'checkout.id') => $record->id,
            ]);
            $this->assertSame('awaiting_transfer', $record->fresh()->status);
        }
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }
}
