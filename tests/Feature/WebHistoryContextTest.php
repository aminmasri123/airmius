<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Club;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebHistoryContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pending_login_has_no_authenticated_history_context(): void
    {
        $this->withSession(['login.id' => User::factory()->create()->id, 'login.remember' => false])
            ->getJson('/session-status')->assertUnauthorized()->assertHeaderMissing('X-Airmius-History-Context');
    }

    public function test_workspace_and_session_changes_invalidate_history_without_granting_club_access(): void
    {
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $actor->id]);
        $this->actingAs($actor);
        $initial = $this->context();
        $list = route('auth.notifications.index');
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Airmius-History-Context' => $initial,
        ];
        $this->get($list, $headers)->assertOk()->assertJsonPath('encryptHistory', false)
            ->assertJsonPath('props.historyContext', $initial);
        $headers['X-Airmius-History'] = 'encrypted';
        $this->get($list, $headers)->assertOk()->assertJsonPath('encryptHistory', true)
            ->assertJsonPath('clearHistory', false);
        $switch = route('auth.workspaces.club.select', $club);
        $this->post($switch)->assertRedirect()->assertSessionHas('club_id', $club->id);
        $selected = $this->context();
        $this->assertNotSame($initial, $selected);
        $partial = ['X-Inertia-Partial-Component' => 'Auth/Dashboard/Notifications/Index',
            'X-Inertia-Partial-Data' => 'workspaceContext,auth,flash'];
        $this->get($list, $headers + $partial)->assertOk()->assertJsonPath('clearHistory', true)
            ->assertJsonPath('props.historyContext', $selected)->assertJsonPath('props.workspaceContext.current.id', $club->id);
        $partial['X-Inertia-Partial-Data'] = 'notificationCenter';
        $this->get($list, $headers + $partial)->assertConflict()->assertHeader('X-Airmius-History-Refresh', '1');
        $headers['X-Airmius-History-Context'] = $selected;
        $this->get($list, $headers + $partial)->assertOk()->assertJsonPath('props.historyContext', $selected)
            ->assertJsonPath('props.notificationCenter.actor_id', $actor->id)->assertJsonMissingPath('props.auth');
        $this->delete(route('auth.workspaces.club.clear'))->assertRedirect()->assertSessionMissing('club_id');
        $this->assertSame($initial, $this->context());
        $this->actingAs($other);
        $this->assertNotSame($initial, $this->context());
        $this->get($list, $headers + $partial)->assertConflict()->assertContent('');
        $this->post($switch, [], ['X-Airmius-History-Context' => $selected])
            ->assertRedirect()->assertSessionMissing('club_id');
        $html = $this->get($list)->assertOk();
        $this->assertTrue($html->headers->hasCacheControlDirective('no-store'));
    }

    private function context(): string
    {
        $response = $this->get('/session-status', ['Accept' => 'application/json'])
            ->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $this->withCookie(config('session.cookie'), session()->getId());
        $context = $response->headers->get('X-Airmius-History-Context');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\\.[0-9a-f]{32}$/', $context);

        return $context;
    }
}
