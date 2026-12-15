<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Team;
use App\Services\Ai\AiGatewayService;
use App\Support\ClubPermissions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClubCommunicationPageController extends Controller
{
    public function __invoke(Request $request, Club $club, AiGatewayService $ai): Response
    {
        $user = $request->user();
        $member = $club->users()->whereKey($user->id)
            ->where(fn ($query) => $query->whereNull('club_user.membership_status')
                ->orWhere('club_user.membership_status', 'active'))->exists();
        $can = fn (string $permission) => ClubPermissions::allowsAnyScope($club, $user, $permission);
        $messages = $member || $can(ClubPermissions::ANNOUNCEMENTS_EDIT)
            || $can(ClubPermissions::ANNOUNCEMENTS_PUBLISH) || $can(ClubPermissions::ANNOUNCEMENTS_DELETE);
        $polls = $member || $can(ClubPermissions::SURVEYS_EDIT)
            || $can(ClubPermissions::SURVEYS_CLOSE) || $can(ClubPermissions::SURVEYS_DELETE);
        abort_unless($messages || $polls, 403);

        $targets = function (?Team $team = null) use ($club, $user) {
            $allowed = fn (string $permission) => $team
                ? ClubPermissions::allowsForTeam($team, $user, $permission)
                : ClubPermissions::allows($club, $user, $permission);

            return [
                'id' => $team?->id ?? 0,
                'name' => $team?->name,
                'announcements' => $allowed(ClubPermissions::ANNOUNCEMENTS_EDIT),
                'publish' => $allowed(ClubPermissions::ANNOUNCEMENTS_PUBLISH),
                'surveys' => $allowed(ClubPermissions::SURVEYS_EDIT),
            ];
        };

        $all = $targets();
        $audiences = collect([$all]);
        if ($can(ClubPermissions::ANNOUNCEMENTS_EDIT) || $can(ClubPermissions::SURVEYS_EDIT)) {
            foreach ($club->teams()->orderBy('name')->get() as $team) {
                $team->setRelation('club', $club);
                $audiences->push($targets($team));
            }
        }

        return Inertia::render('Auth/Dashboard/Clubs/Communication', [
            'club' => $club->only('id', 'name'),
            'sections' => array_keys(array_filter(['announcements' => $messages, 'surveys' => $polls])),
            'targets' => $audiences->filter(fn ($row) => $row['announcements'] || $row['surveys'])->values(),
            'newsletter' => $all['publish'],
            'aiDrafts' => $audiences->contains('announcements', true)
                && config('airmius_ai.enabled', true)
                && config('airmius_ai.features.communication_drafts.enabled', true)
                && $ai->providersForFeature('communication_drafts') !== [],
        ]);
    }
}
