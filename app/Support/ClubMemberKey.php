<?php

namespace App\Support;

use App\Models\Club;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

final class ClubMemberKey
{
    public const PREFIX = 'external.club:';

    public const ACCESS = ['read' => 'external.members:read', 'write' => 'external.members:write'];

    /** An integration is never a first-party login, even on routes without ability checks. */
    public static function authenticate(PersonalAccessToken $token, bool $valid): bool
    {
        if (! $valid || ! array_intersect(self::ACCESS, $token->abilities ?? [])) {
            return $valid;
        }

        return request()->routeIs(
            'api.v1.external.clubs.members.index', 'api.v1.external.clubs.members.show',
            'api.v1.external.clubs.members.store', 'api.v1.external.clubs.members.update',
        );
    }

    /** The club marker distinguishes self-issued keys from existing integrations. */
    public static function clubId(PersonalAccessToken $token): ?int
    {
        foreach ($token->abilities ?? [] as $ability) {
            if (str_starts_with($ability, self::PREFIX)) {
                return (int) substr($ability, strlen(self::PREFIX));
            }
        }

        return null;
    }

    public static function access(Club $club, User $user): array
    {
        if (! $user->hasVerifiedEmail()) {
            return [];
        }

        if ((int) $club->owner_id !== (int) $user->id) {
            $member = $club->users()->whereKey($user)->first();
            if (! $member || ! ClubActiveMembership::directMemberIsActive($club, $member)
                || ! array_intersect(ClubRoles::ELEVATED, ClubRoles::normalize($member->pivot->role, $member->pivot->roles ?? []))
                || ! ClubActiveMembership::allows($club, $user, false)) {
                return [];
            }
        }

        if (! ClubPermissions::allows($club, $user, ClubPermissions::MEMBERS_MANAGE)) {
            return [];
        }

        return array_keys(array_filter([
            'read' => ClubPermissions::allows($club, $user, ClubPermissions::MEMBERS_EXPORT),
            'write' => ClubPermissions::allows($club, $user, ClubPermissions::MEMBERS_EDIT),
        ]));
    }
}
