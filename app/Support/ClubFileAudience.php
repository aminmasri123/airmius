<?php

namespace App\Support;

use App\Models\Club;
use App\Models\ClubGovernanceAssignment;
use App\Models\ClubRoleAssignment;
use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class ClubFileAudience
{
    public const MEMBERS = 'club_members';

    public const TRAINERS = 'trainers';

    public const BOARD = 'board';

    public const ALL = [self::MEMBERS, self::TRAINERS, self::BOARD];

    public static function allows(File $file, User $user): bool
    {
        if (! $file->club_id || ! $file->club) {
            return true;
        }

        if (! ClubActiveMembership::allows($file->club, $user)) {
            return false;
        }

        return self::allowsAudience($file->club, $user, $file->audience ?: self::MEMBERS);
    }

    public static function allowsFolder(Folder $folder, User $user): bool
    {
        if (! $folder->club_id || ! $folder->club) {
            return true;
        }

        if (! ClubActiveMembership::allows($folder->club, $user)) {
            return false;
        }

        return self::allowsAudience($folder->club, $user, $folder->audience ?: self::MEMBERS);
    }

    public static function allowsAudience(Club $club, User $user, string $audience): bool
    {
        return match ($audience) {
            self::BOARD => self::isBoardMember($club, $user),
            self::TRAINERS => self::isTrainerOrBoard($club, $user),
            default => true,
        };
    }

    /**
     * @return list<string>
     */
    public static function visibleAudiencesFor(Club $club, User $user): array
    {
        if (self::isBoardMember($club, $user)) {
            return self::ALL;
        }

        if (self::isTrainerOrBoard($club, $user)) {
            return [self::MEMBERS, self::TRAINERS];
        }

        return [self::MEMBERS];
    }

    public static function scopeQueryForClubUser(Builder $query, Club $club, User $user): Builder
    {
        $visible = self::visibleAudiencesFor($club, $user);

        if (count($visible) === count(self::ALL)) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($visible): void {
            $builder->whereNull('audience')
                ->orWhereIn('audience', $visible);
        });
    }

    public static function isTrainerOrBoard(Club $club, User $user): bool
    {
        if (self::isBoardMember($club, $user)) {
            return true;
        }

        if (! ClubActiveMembership::allows($club, $user)) {
            return false;
        }

        $member = $club->users()->whereKey($user->id)->first();
        $rawPivotRoles = $member?->pivot?->roles;
        if (is_string($rawPivotRoles)) {
            $decoded = json_decode($rawPivotRoles, true);
            $rawPivotRoles = is_array($decoded) ? $decoded : [];
        }
        $pivotRoles = array_values(array_filter([
            $member?->pivot?->role,
            ...(is_array($rawPivotRoles) ? $rawPivotRoles : []),
        ], 'is_string'));
        $roles = $member
            ? ClubRoles::normalize($member->pivot?->role, is_array($rawPivotRoles) ? $rawPivotRoles : [])
            : [];

        if (array_intersect([...$roles, ...$pivotRoles], ['coach', 'trainer', 'head_coach', 'assistant_coach', 'academy_manager']) !== []) {
            return true;
        }

        return $user->hasRole('coach');
    }

    public static function isBoardMember(Club $club, User $user): bool
    {
        if ((int) $club->owner_id === (int) $user->id) {
            return true;
        }

        if (! ClubActiveMembership::allows($club, $user)) {
            return false;
        }

        $member = $club->users()->whereKey($user->id)->first();
        $roles = $member
            ? ClubRoles::normalize($member->pivot?->role, $member->pivot?->roles ?? [])
            : [];

        if (array_intersect($roles, ['owner', 'admin', 'manager', 'financial_controller']) !== []) {
            return true;
        }

        if (Schema::hasTable('club_role_assignments') && Schema::hasTable('club_role_definitions')) {
            $configured = ClubRoleAssignment::query()
                ->where('club_role_assignments.club_id', $club->id)
                ->where('club_role_assignments.user_id', $user->id)
                ->join('club_role_definitions', 'club_role_definitions.id', '=', 'club_role_assignments.club_role_definition_id')
                ->where('club_role_definitions.club_id', $club->id)
                ->where('club_role_definitions.key', 'board')
                ->where('club_role_definitions.is_active', true)
                ->exists();
            if ($configured) {
                return true;
            }
        }

        return Schema::hasTable('club_governance_assignments')
            && ClubGovernanceAssignment::query()
                ->where('club_id', $club->id)
                ->where('user_id', $user->id)
                ->whereHas('body', fn ($query) => $query->where('type', 'board'))
                ->where(fn ($query) => $query->whereNull('starts_on')->orWhere('starts_on', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()))
                ->exists();
    }
}
