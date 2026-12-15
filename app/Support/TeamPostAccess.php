<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class TeamPostAccess
{
    private static function canPublishAsStaff(User $user, Team $team): bool
    {
        return $user->hasAnyRole(Roles::FULL_ACCESS)
            || ClubPermissions::allowsForTeam($team, $user, ClubPermissions::CONTENT_MANAGE)
            || $user->can('update', $team);
    }

    public static function selectable(User $user, Team $team, bool $isMember): bool
    {
        return ($isMember && $team->club?->members_can_post_to_teams)
            || self::canPublishAsStaff($user, $team);
    }

    public static function authorize(User $user, Team $team): void
    {
        $team->loadMissing('club');
        if (self::canPublishAsStaff($user, $team)) {
            return;
        }

        if (! $team->club?->members_can_post_to_teams) {
            throw ValidationException::withMessages([
                'team_id' => 'Mitglieder dürfen für Teams dieses Vereins keine Beiträge erstellen.',
            ]);
        }

        abort_unless($team->users()->whereKey($user->id)->exists(), 403);
    }
}
