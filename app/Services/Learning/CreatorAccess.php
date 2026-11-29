<?php

namespace App\Services\Learning;

use App\Models\Club;
use App\Models\User;
use App\Models\UserRoleApplication;

class CreatorAccess
{
    public static function allowed(User $user): bool
    {
        if ($user->can('system.manage')) {
            return true;
        }

        return UserRoleApplication::where('user_id', $user->id)->where('type', 'course_creator')
            ->where('status', 'approved')->get()->contains(function ($application) use ($user) {
                $clubId = $application->application_data['club_id'] ?? null;
                if (! $clubId) {
                    return true;
                }
                $club = Club::find($clubId);

                return $club && $user->can('update', $club);
            });
    }
}
