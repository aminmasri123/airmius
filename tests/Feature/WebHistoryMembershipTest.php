<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Club;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\WebHistoryContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebHistoryMembershipTest extends TestCase
{
    use RefreshDatabase;

    private function sessionContext(): string
    {
        $response = $this->get('/session-status', ['Accept' => 'application/json'])->assertNoContent();
        $this->withCookie(config('session.cookie'), session()->getId());

        return $response->headers->get('X-Airmius-History-Context');
    }

    public function test_permission_role_and_status_changes_affect_only_the_selected_members_context(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($member->id, ['membership_status' => 'active', 'roles' => ['member'], 'role' => 'member']);
        $this->actingAs($member)->post(route('auth.workspaces.club.select', $club))
            ->assertRedirect()->assertSessionHas('club_id', $club->id);
        $this->withCookie(config('session.cookie'), session()->getId());
        $initial = $this->sessionContext();
        $club->users()->updateExistingPivot($owner->id, ['permission_overrides' => [ClubPermissions::FILES_EXPORT => false]]);
        $this->assertSame($initial, $this->sessionContext());
        $club->users()->updateExistingPivot($member->id, ['permission_overrides' => [ClubPermissions::FILES_EXPORT => false]]);
        $blocked = $this->sessionContext();
        $this->assertNotSame($initial, $blocked);
        $this->assertSame(substr($initial, 0, 32), substr($blocked, 0, 32));
        $this->get(route('auth.notifications.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            'X-Airmius-History-Context' => $initial,
            'X-Inertia-Partial-Component' => 'Auth/Dashboard/Notifications/Index',
            'X-Inertia-Partial-Data' => 'notificationCenter',
        ])->assertConflict()->assertHeader('X-Airmius-History-Refresh', '1');
        $club->users()->updateExistingPivot($member->id, ['roles' => ['manager'], 'role' => 'manager']);
        $role = $this->sessionContext();
        $this->assertNotSame($blocked, $role);
        $club->users()->updateExistingPivot($member->id, ['membership_status' => 'removal_pending']);
        $this->assertNotSame($role, $this->sessionContext());
    }

    public function test_context_is_calculated_once_per_request_with_no_query_for_a_personal_workspace(): void
    {
        $actor = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $actor->id]);
        $request = Request::create('/session-status');
        $request->setLaravelSession(app('session')->driver());
        $request->setUserResolver(fn () => $actor);
        DB::enableQueryLog();
        try {
            $personal = WebHistoryContext::for($request);
            $this->assertCount(0, DB::getQueryLog());
            $request->session()->put('club_id', $club->id);
            $selected = WebHistoryContext::for($request);
            $this->assertNotSame($personal, $selected);
            $this->assertSame($selected, WebHistoryContext::for($request));
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }
}
