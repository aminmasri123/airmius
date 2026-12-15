<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Services\WorkspaceContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WorkspaceContextController extends Controller
{
    public function __construct(private WorkspaceContextService $workspaces) {}

    public function selectClub(Request $request, Club $club): RedirectResponse
    {
        $this->workspaces->selectClub($request, $club);

        return $this->destination($request, $club)->with('success', __('Arbeitsbereich gewechselt.'));
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->workspaces->clear($request);

        return $this->destination($request, null)->with('success', __('Persönlicher Arbeitsbereich aktiviert.'));
    }

    private function destination(Request $request, ?Club $club): RedirectResponse
    {
        $route = match ($request->input('workspace_page')) {
            'club-cockpit' => 'auth.club-cockpit.index',
            'club-memberships' => 'auth.club-memberships.index',
            'club-inventory' => 'auth.club-inventory.index',
            'club-staff-scheduling' => 'auth.club-staff-scheduling.index',
            'club-work-automation' => 'auth.work-automation.index',
            'planning' => 'auth.planning.index',
            'teams' => 'auth.teams.index',
            default => null,
        };
        if (! $route) {
            return back();
        }

        $parameters = $club ? ['club_id' => $club->getKey()] : [];
        foreach (['panel', 'tab', 'finance_view'] as $key) {
            $value = $request->input($key);
            if (is_string($value) && preg_match('/^[a-z_-]{1,48}$/D', $value)) {
                $parameters[$key] = $value;
            }
        }

        return redirect()->route($route, $parameters);
    }
}
