<?php

namespace App\Services;

use App\Models\ClubExternalMember;
use App\Models\GuardianChildRelationship;
use App\Models\User;
use App\Support\MinorSafety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Current club and team contexts for ride filtering, forms and policies. */
final readonly class RideAudience
{
    private function __construct(
        public int $viewerId,
        public Collection $clubIds,
        public Collection $teamIds,
        public bool $hasDirectMembership,
    ) {}

    public static function forUser(User $user): self
    {
        [$clubs, $teams] = self::memberships($user);
        $direct = $clubs->isNotEmpty() || $teams->isNotEmpty();

        foreach (app(FamilyCalendarService::class)->relationships($user) as $relationship) {
            $clubs->push($relationship->club_id);
            $teams = $teams->concat($relationship->child->teams()
                ->where('teams.club_id', $relationship->club_id)->pluck('teams.id'));
        }

        // A primary relationship is mirrored onto users. Never treat that copy
        // as a separate grant in another club or after revocation.
        $email = mb_strtolower(trim((string) $user->email));
        $legacyChildren = User::query()
            ->whereDate('birth_date', '>', today()->subYears(MinorSafety::CONSENT_AGE))
            ->whereNotIn('users.id', GuardianChildRelationship::query()->select('child_user_id'))
            ->where(function ($links) use ($user, $email) {
                $links->where('guardian_user_id', $user->id);
                if ($email !== '' && $user->hasVerifiedEmail()) {
                    $links->orWhere(fn ($link) => $link->whereNull('guardian_user_id')
                        ->whereRaw('LOWER(TRIM(guardian_email)) = ?', [$email]));
                }
            })
            ->get();

        foreach ($legacyChildren as $child) {
            if (! MinorSafety::hasResolvedGuardianConsent($child)
                || (filled($child->guardian_email) && mb_strtolower(trim($child->guardian_email)) !== $email)) {
                continue;
            }
            [$childClubs, $childTeams] = self::memberships($child, includeTeamClubs: true);
            $clubs = $clubs->concat($childClubs);
            $teams = $teams->concat($childTeams);
        }

        return new self($user->id, $clubs->unique()->values(), $teams->unique()->values(), $direct);
    }

    public function restrict(Builder $rides, User $user): void
    {
        abort_unless($this->viewerId === (int) $user->id, 403);
        $friendIds = $user->friendships()->pluck('friend_id');
        $rides->where(function ($visible) use ($user, $friendIds) {
            $visible->where('driver_id', $user->id)
                ->orWhere('visibility', 'public')
                ->orWhere(fn ($friends) => $friends->where('visibility', 'friends')
                    ->where(fn ($allowed) => $allowed->whereIn('driver_id', $friendIds)
                        ->orWhereHas('activeUsers', fn ($members) => $members->where('users.id', $user->id))))
                ->orWhere(fn ($clubs) => $clubs->where('visibility', 'club')->whereIn('club_id', $this->clubIds))
                ->orWhere(fn ($teams) => $teams->where('visibility', 'team')->whereIn('team_id', $this->teamIds));
        });
    }

    private static function memberships(User $user, bool $includeTeamClubs = false): array
    {
        $statuses = $user->clubs()->pluck('club_user.membership_status', 'clubs.id');
        $blocked = $statuses->reject(fn ($status) => $status === null || $status === 'active')->keys()
            ->merge(ClubExternalMember::query()->where('linked_user_id', $user->id)
                ->whereIn('membership_status', ['removal_pending', 'removal_objected'])->pluck('club_id'));
        $clubs = $statuses->keys()->diff($blocked);
        $teams = $user->teams()->whereNotIn('teams.club_id', $blocked)->pluck('teams.club_id', 'teams.id');
        if ($includeTeamClubs) {
            $clubs = $clubs->concat($teams->filter()->values());
        }

        return [$clubs, $teams->keys()];
    }
}
