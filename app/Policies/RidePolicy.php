<?php

namespace App\Policies;

use App\Models\Club;
use App\Models\Ride;
use App\Models\User;
use App\Services\RideAudience;
use App\Support\MinorSafety;

class RidePolicy extends BasePolicy
{
    public function viewAny(User $user)
    {
        return $this->canUseRides($user);
    }

    public function view(User $user, Ride $ride)
    {
        return $this->canUseRides($user) && $this->canSeeRide($user, $ride);
    }

    public function create(User $user)
    {
        return $this->canUseRides($user);
    }

    public function update(User $user, Ride $ride)
    {
        return $ride->driver_id === $user->id;
    }

    public function delete(User $user, Ride $ride)
    {
        return $ride->driver_id === $user->id;
    }

    public function join(User $user, Ride $ride, ?RideAudience $audience = null)
    {
        return ($audience === null || $audience->viewerId === (int) $user->id)
            && $this->canUseRides($user, $audience)
            && $this->canSeeRide($user, $ride, $audience)
            && (int) $ride->driver_id !== (int) $user->id
            && ! $ride->users()->where('users.id', $user->id)->wherePivotIn('status', [Ride::MEMBER_STATUS_REQUESTED, Ride::MEMBER_STATUS_ACCEPTED])->exists()
            && (! $ride->departure_time || now()->lte($ride->departure_time))
            && $ride->acceptedUsers()->count() < (int) $ride->seats;
    }

    private function canSeeRide(User $user, Ride $ride, ?RideAudience $audience = null): bool
    {
        if ((int) $ride->driver_id === (int) $user->id) {
            return true;
        }

        return match ($ride->visibility) {
            'public' => true,
            'friends' => $ride->activeUsers()->where('users.id', $user->id)->exists()
                || $ride->driver?->isFriendsWith($user) || $user->isFriendsWith($ride->driver),
            'club' => $ride->club_id && ($audience ?? RideAudience::forUser($user))->clubIds->contains((int) $ride->club_id),
            'team' => $ride->team_id && ($audience ?? RideAudience::forUser($user))->teamIds->contains((int) $ride->team_id),
            default => false,
        };
    }

    private function canUseRides(User $user, ?RideAudience $audience = null): bool
    {
        if ($user->hasRole('minor_pending_consent')
            || (MinorSafety::isUnderConsentAge($user) && ! MinorSafety::hasResolvedGuardianConsent($user))) {
            return false;
        }

        return $this->isPlayer($user)
            || $user->hasAnyRole(['parent', 'guardian'])
            || $user->can('guardians.children.view')
            || Club::query()->where('owner_id', $user->id)->exists()
            || ($audience ?? RideAudience::forUser($user))->hasDirectMembership;
    }
}
