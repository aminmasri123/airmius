<?php

namespace Tests\Feature;

use App\Models\AccountWarning;
use App\Models\Club;
use App\Models\FriendInvitation;
use App\Models\SportRoute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class RouteMethodExamplesTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_change_and_reset_preserve_the_selected_club_when_a_foreign_one_is_refused(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $input = ['workspace_page' => 'teams'];
        foreach (Club::factory()->count(2)->create(['owner_id' => $user->id]) as $club) {
            $this->post('/workspaces/clubs/'.$club->id, $input)
                ->assertRedirect(route('auth.teams.index', ['club_id' => $club->id]))
                ->assertSessionHas('club_id', $club->id);
        }
        $foreign = Club::factory()->create(['owner_id' => User::factory()->create()->id]);
        $this->postJson('/workspaces/clubs/'.$foreign->id, $input)->assertForbidden();
        $this->assertSame($club->id, session('club_id'));
        $this->delete('/workspaces/clubs/current', $input)
            ->assertRedirect(route('auth.teams.index'))->assertSessionMissing('club_id');
    }

    public function test_event_defaults_survive_a_manual_filter_and_do_not_follow_another_user(): void
    {
        [$first, $second] = User::factory()->count(2)->create();
        $this->actingAs($first)->from('/events')
            ->put('/events/default-filters', ['period' => 'past', 'search' => 'QA Kurs'])
            ->assertRedirect('/events')->assertSessionHasNoErrors();
        $this->get('/events?period=all')->assertOk()->assertInertia(fn ($page) => $page->where('filters.period', 'all'));
        $this->get('/events')->assertOk()->assertInertia(fn ($page) => $page
            ->where('filters.period', 'past')->where('filters.search', 'QA Kurs'));
        $this->actingAs($second)->get('/events')->assertOk()->assertInertia(fn ($page) => $page
            ->where('filters.period', 'upcoming')->where('filters.search', ''));
    }

    public function test_private_route_analysis_is_not_visible_to_an_unrelated_athlete(): void
    {
        [$first, $second] = User::factory()->count(2)->create();
        $route = SportRoute::create([
            'user_id' => $first->id, 'title' => 'QA Privat', 'status' => 'planned',
            'visibility' => 'private', 'waypoints' => [],
        ]);
        $path = '/api/v1/maturity/routes/'.$route->id.'/analytics';
        $this->actingAs($first)->getJson($path)->assertOk()
            ->assertJsonPath('data.route.id', $route->id)->assertJsonPath('data.analytics.attempts', 0);
        $this->actingAs($second)->getJson($path)->assertNotFound()->assertDontSee('QA Privat');
    }

    public function test_preflight_returns_no_content_and_limits_origins_without_creating_memberships(): void
    {
        foreach ([
            '/teams' => 'POST',
            '/teams/11/members/12' => 'PUT',
            '/clubs/11/members/12' => 'PUT',
            '/team-join-requests/11/approve' => 'POST',
            '/team-join-requests/11/decline' => 'POST',
            '/api/v1/teams/11/members/12' => 'PUT',
        ] as $uri => $method) {
            // With a preflight header, global middleware may return before routing.
            $this->options($uri)->assertNoContent();
            $this->options($uri, [], [
                'Origin' => 'http://localhost:43211',
                'Access-Control-Request-Method' => $method,
            ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'http://localhost:43211');
            $this->options($uri, [], [
                'Origin' => 'https://other.example.test',
                'Access-Control-Request-Method' => $method,
            ])->assertNoContent()->assertHeaderMissing('Access-Control-Allow-Origin');
        }
        $this->assertDatabaseCount('teams', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_all_registered_redirect_verbs_keep_the_public_and_administrative_destinations_separate(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $other = User::factory()->create();
        foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $public = $this->actingAs($other)->call($method, '/preise');
            $public->assertStatus(301)->assertRedirect('/abos');
            $this->call($method, '/admin/inactive-users', server: ['HTTP_ACCEPT' => 'application/json'])->assertForbidden();
            $internal = $this->actingAs($manager)->call($method, '/admin/inactive-users');
            $internal->assertRedirect('/admin/members?tab=inactivity');
            if ($method === 'HEAD') {
                $public->assertContent('');
                $internal->assertContent('');
            }
        }
        $this->assertDatabaseCount('users', 2);
    }

    public function test_checkout_token_refresh_requires_a_session_and_renews_its_token(): void
    {
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $this->getJson('/checkout/csrf-token')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $first = $this->getJson('/checkout/csrf-token')->assertOk()->json('csrf_token');
        $this->assertNotEmpty($first);
        $second = $this->getJson('/checkout/csrf-token')->assertOk()->json('csrf_token');
        $this->assertNotEmpty($second);
        $this->assertNotSame($first, $second);
        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_temporary_upload_requires_its_own_valid_target_and_leaves_existing_data_after_expiry(): void
    {
        $this->freezeSecond();
        $disk = Storage::fake('route-inventory-private');
        Storage::set('local', $disk);
        $path = 'example/one.txt';
        $url = URL::temporarySignedRoute('storage.local.upload', now()->addMinute(), [
            'path' => $path, 'upload' => true,
        ], absolute: false);
        $put = fn (string $target, string $body) => $this->call(
            'PUT', $target, server: ['HTTP_ACCEPT' => 'application/json'], content: $body
        );
        $put('/storage/'.$path, 'without signature')->assertForbidden();
        $put(str_replace('one.txt', 'two.txt', $url), 'other target')->assertForbidden();
        $disk->assertMissing([$path, 'example/two.txt']);
        $put($url, 'QA')->assertNoContent();
        $this->travel(61)->seconds();
        $put($url, 'expired')->assertForbidden();
        $this->assertSame('QA', $disk->get($path));
    }

    public function test_invitation_metrics_account_warnings_and_presence_are_scoped_to_the_current_person(): void
    {
        [$sender, $recipient] = User::factory()->count(2)->create();
        FriendInvitation::create([
            'sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'email' => $recipient->email,
            'token' => bin2hex(random_bytes(20)), 'status' => 'accepted', 'responded_at' => now(),
        ]);
        AccountWarning::create(['user_id' => $sender->id, 'points' => 3, 'severity' => 'low']);
        $this->actingAs($sender);
        $this->getJson('/api/v1/maturity/viral')->assertOk()
            ->assertJsonPath('data.invitation_metrics.friend_invites_accepted', 1)
            ->assertJsonPath('data.invitation_metrics.friend_invites_sent', 1);
        $this->getJson('/api/v1/maturity/safety')->assertOk()->assertJsonPath('data.risk_factors.account_warnings', 3);
        $otherStatus = $recipient->refresh()->status;
        $this->putJson('/user/status', ['status' => 'training'])->assertOk()->assertJsonPath('status', 'training');
        $this->putJson('/user/status', ['status' => 'invalid'])->assertUnprocessable();
        $this->assertSame('training', $sender->refresh()->status);
        $this->assertSame($otherStatus, $recipient->refresh()->status);
        $this->actingAs($recipient);
        $this->getJson('/api/v1/maturity/viral')->assertOk()->assertJsonPath('data.invitation_metrics.friend_invites_sent', 0);
        $this->getJson('/api/v1/maturity/safety')->assertOk()->assertJsonPath('data.risk_factors.account_warnings', 0);
    }
}
