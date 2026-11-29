<?php

namespace App\Support;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\User;

final class ClubStaffSchedulingAccess
{
    public static function canView(Club $club, User $user): bool
    {
        if ((int) $club->owner_id === (int) $user->id) {
            return true;
        }

        $directMembership = $club->users()
            ->where('users.id', $user->id)
            ->first();

        if ($directMembership) {
            return in_array($directMembership->pivot?->membership_status, [null, 'active'], true);
        }

        if (ClubExternalMember::query()
            ->where('club_id', $club->id)
            ->where('linked_user_id', $user->id)
            ->where('membership_status', 'active')
            ->exists()) {
            return true;
        }

        return $club->teams()
            ->whereHas('users', fn ($query) => $query->where('users.id', $user->id))
            ->exists();
    }
}
