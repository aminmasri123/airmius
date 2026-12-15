<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminTwoFactor;
use App\Support\TransactionalMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\AdminMemberNavigationSamples;
use Tests\TestCase;

final class AdminMemberNavigationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private User $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        ['actor' => $this->actor, 'target' => $this->target] = AdminMemberNavigationSamples::create('nav48');
        $this->actingAs($this->actor);
    }

    private function payload(): array
    {
        return ['name' => $this->target->name, 'email' => $this->target->email, 'profile_visibility' => 'private'];
    }

    public function test_both_web_aliases_preserve_only_the_active_filters_and_page_when_saving(): void
    {
        foreach (['members', 'users'] as $alias) {
            foreach ([
                ['tab' => 'users', 'search' => 'nav48-', 'status' => 'active', 'page' => '2'],
                ['tab' => 'warnings', 'warnings_q' => 'nav48', 'warnings_category' => 'sample-nav48', 'warnings_page' => '5'],
                ['tab' => 'inactivity', 'inactive_search' => 'nav48', 'inactive_stage' => '12', 'inactive_page' => '2'],
            ] as $query) {
                $base = "/admin/$alias/".$this->target->id;
                $input = '?'.http_build_query($query + ['next' => 'https://other.invalid/', 'junk' => 'drop']);
                $this->get($base.'/edit'.$input)->assertOk()->assertInertia(fn ($p) => $p
                    ->where('user.id', $this->target->id)->where('canManageSubscriptions', false)
                    ->where('listAlias', $alias)->where('listQuery', $query));
                $bio = $alias.' '.$query['tab'].' München 🏀';
                $this->put($base.$input, $this->payload() + ['bio' => $bio])
                    ->assertRedirect(route($alias.'.index', $query));
                $this->assertSame($bio, $this->target->fresh()->bio);
            }
        }
    }

    public function test_inactivity_page_two_targets_the_selected_account_and_notice_failure_is_recoverable(): void
    {
        $id = $this->target->id;
        $query = '?tab=inactivity&inactive_search=nav48&inactive_stage=12&inactive_page=2';
        foreach (['users', 'members'] as $alias) {
            $this->get("/admin/$alias".$query)->assertOk()->assertInertia(fn ($p) => $p
                ->where('inactiveUsers.total', 26)->where('inactiveUsers.data.0.id', $id));
        }
        $this->getJson('/api/v1/admin/members'.$query)->assertOk()
            ->assertJsonPath('data.inactiveUsers.data.0.id', $id);
        $this->mock(TransactionalMail::class)->shouldReceive('notifyWithFallback')->twice()
            ->withArgs(fn (User $recipient) => $recipient->id === $id)->andReturn(false, true);
        $this->postJson("/api/v1/admin/members/$id/inactivity-notice", ['stage' => 'first'])->assertUnprocessable();
        $this->assertNull($this->target->fresh()->inactivity_first_warning_sent_at);
        $this->from('/admin/users'.$query)->post("/admin/members/$id/inactivity-notice", ['stage' => 'first'])
            ->assertRedirect('/admin/users'.$query);
        $this->assertSame(1, User::whereNotNull('inactivity_first_warning_sent_at')->count());
        $this->assertNotNull($this->target->fresh()->inactivity_first_warning_sent_at);
        $this->actor->revokePermissionTo('system.manage');
        $this->getJson('/api/v1/admin/members'.$query)->assertOk()->assertJsonCount(0, 'data.inactiveUsers.data');
        $this->postJson("/api/v1/admin/members/$id/inactivity-notice", ['stage' => 'first'])->assertForbidden();
    }

    public function test_unicode_limits_permissions_and_filter_removal_are_consistent(): void
    {
        $id = $this->target->id;
        $path = '/api/v1/admin/members/'.$id;
        $this->putJson($path, ['name' => " \u{200B} ", 'bio' => str_repeat('🏀', 1001)] + $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'bio']);
        $this->assertSame($this->target->name, $this->target->fresh()->name);
        $this->putJson($path, ['name' => 'Änderung 🏀', 'bio' => str_repeat('🏀', 1000)] + $this->payload())->assertOk();
        $this->assertSame(str_repeat('🏀', 1000), $this->target->fresh()->bio);
        $this->getJson('/api/v1/admin/members?search=QA%20nav48&status=active&page=2')
            ->assertOk()->assertJsonPath('data.users.current_page', 1)->assertJsonCount(25, 'data.users.data');
        $this->actor->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));
        foreach (['users', 'members'] as $alias) {
            $this->get("/admin/$alias/$id/edit")->assertOk()
                ->assertInertia(fn ($p) => $p->where('canManageSubscriptions', true));
        }
        $this->actor->revokePermissionTo('subscriptions.manage');
        $this->getJson($path)->assertOk()->assertJsonPath('data.canManageSubscriptions', false)
            ->assertJsonCount(0, 'data.subscriptionPlans');
        $this->actor->revokePermissionTo('users.edit');
        $this->getJson($path)->assertForbidden();
        $this->putJson($path, $this->payload())->assertForbidden();
        $this->getJson('/api/v1/admin/members?warnings_page=5')->assertOk()
            ->assertJsonPath('data.warnings.0.user.can_edit', false)
            ->assertJsonMissingPath('data.warnings.0.user.roles');
    }

    public function test_general_admin_does_not_bypass_the_protected_account_update_policy(): void
    {
        $this->actor->forceFill(['two_factor_secret' => 'qa-only', 'two_factor_confirmed_at' => now()])->save();
        $this->actor->assignRole(Role::findOrCreate('admin', 'web'));
        $this->target->assignRole(Role::findOrCreate('super_admin', 'web'));
        Sanctum::actingAs($this->actor, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson('/api/v1/admin/members/'.User::factory()->create()->id)->assertOk();
        $path = '/api/v1/admin/members/'.$this->target->id;
        $this->getJson($path)->assertForbidden();
        $this->putJson($path, ['name' => 'Falsch'] + $this->payload())->assertForbidden();
        $this->assertSame($this->target->name, $this->target->fresh()->name);
    }
}
