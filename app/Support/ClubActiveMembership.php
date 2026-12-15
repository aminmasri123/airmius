<?php

namespace App\Support;

use App\Models\Club;
use App\Models\ClubExternalMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ClubActiveMembership
{
    private const REMOVAL_STATUSES = ['removal_pending', 'removal_objected'];

    public static function hasPendingRemoval(Club $club, int $userId): bool
    {
        return $club->users()->where('users.id', $userId)->wherePivotIn('membership_status', self::REMOVAL_STATUSES)->exists()
            || self::hasPendingExternalRemoval($club, $userId);
    }

    private static function hasPendingExternalRemoval(Club $club, int $userId): bool
    {
        return $club->externalMembers()->where('linked_user_id', $userId)->whereIn('membership_status', self::REMOVAL_STATUSES)->exists();
    }

    public static function assertTeamEntryAllowed(Club $club, int $userId): void
    {
        if (self::hasPendingRemoval($club, $userId)) {
            throw ValidationException::withMessages(['team' => __('organization.team.membership_restricted')]);
        }
    }

    /** Call inside the team write transaction, before changing the roster or chat. */
    public static function prepareTeamEntry(Club $club, int $userId, bool $allowNewMembership = false): void
    {
        // Use the same lock as ClubMemberRemovalService, including on first enrollment.
        $club = Club::whereKey($club->id)->lockForUpdate()->firstOrFail();
        self::assertTeamEntryAllowed($club, $userId);
        if ($club->users()->where('users.id', $userId)->exists()) {
            return;
        }

        if (! $allowNewMembership) {
            throw ValidationException::withMessages(['user_id' => __('organization.team.club_member_required')]);
        }

        abort_unless($club->canAddMembers(), 422, __('organization.team.club_member_limit_reached'));
        $club->users()->attach($userId, [
            'role' => 'member',
            'roles' => ['member'],
            'membership_status' => 'active',
            'joined_on' => now()->toDateString(),
        ]);
    }

    public static function allows(Club $club, int|User $user, bool $allowTeamMembership = true): bool
    {
        $userId = $user instanceof User ? (int) $user->id : $user;

        if ((int) $club->owner_id === $userId) {
            return true;
        }

        $member = $club->users()->where('users.id', $userId)->first();
        if ($member && in_array($member->pivot?->membership_status, self::REMOVAL_STATUSES, true)) {
            return false;
        }
        if (self::hasPendingExternalRemoval($club, $userId)) {
            return false;
        }
        if ($member && self::directMemberIsActive($club, $member)) {
            return true;
        }

        if ($club->externalMembers()
            ->where('linked_user_id', $userId)
            ->whereRaw("LOWER(TRIM(membership_status)) = 'active'")
            ->exists()) {
            return true;
        }

        return $allowTeamMembership && $club->teams()
            ->whereHas('users', fn ($query) => $query->where('users.id', $userId))
            ->exists();
    }

    public static function externalMember(Club $club, int|User $user): ?ClubExternalMember
    {
        $userId = $user instanceof User ? (int) $user->id : $user;

        return $club->externalMembers()
            ->where('linked_user_id', $userId)
            ->whereRaw("LOWER(TRIM(membership_status)) = 'active'")
            ->first();
    }

    public static function directMemberIsActive(Club $club, User $member): bool
    {
        $roles = ClubRoles::normalize($member->pivot?->role, $member->pivot?->roles ?? []);
        $status = strtolower(trim((string) ($member->pivot?->membership_status ?? '')));

        return $status === 'active'
            || ($status === '' && (int) $club->owner_id === (int) $member->id)
            || ($status === '' && array_intersect($roles, ClubRoles::ELEVATED) !== []);
    }
}
