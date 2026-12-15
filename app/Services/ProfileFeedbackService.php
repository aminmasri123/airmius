<?php

namespace App\Services;

use App\Models\ProfileRecommendation;
use App\Models\SkillEndorsement;
use App\Models\User;
use App\Models\UserSportSkill;
use App\Support\AppNotification;
use App\Support\ClubActiveMembership;
use App\Support\ClubRoles;
use App\Support\MinorSafety;
use App\Support\TeamRoles;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileFeedbackService
{
    public function __construct(
        private GamificationService $gamification,
        private SportProfileScoutService $sports,
    ) {}

    public function recommendations(User $profile, User $viewer): HasMany
    {
        return $profile->recommendationsReceived()
            ->where(function ($query) use ($profile, $viewer) {
                $query->where('status', 'approved')
                    ->orWhere(function ($pending) use ($profile, $viewer) {
                        $pending->where('status', 'pending')
                            ->when(! $profile->is($viewer), fn ($q) => $q->where('author_id', $viewer->id));
                    });
            })
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest('id');
    }

    public function skills(User $profile, User $viewer): HasMany
    {
        $visibleSports = $this->sports->visibleSports($profile, $viewer);

        return $profile->sportSkills()
            ->when(! $viewer->is($profile), fn ($query) => $query->where('is_visible', true))
            ->whereNotIn('sport_id', $profile->sportProfiles->pluck('sport_id')->diff($visibleSports->pluck('sport_id')))
            ->withCount('endorsements')
            ->orderBy('sport_id')
            ->orderBy('sport_skill_id');
    }

    /** A relationship displayed as trusted must be backed by the shared context. */
    public function relationships(User $profile, User $actor): array
    {
        if ($profile->is($actor) || ! $profile->isProfileVisibleTo($actor)
            || $profile->hasBlocked($actor) || $actor->hasBlocked($profile)
            || ! MinorSafety::canDirectMessage($actor, $profile)) {
            return [];
        }

        $choices = ['visitor'];
        if ($profile->isFriendsWith($actor)) {
            $choices[] = 'friend';
        }

        $teams = $actor->teams()->with('club')
            ->whereHas('users', fn ($query) => $query->where('users.id', $profile->id))->get();
        foreach ($teams as $team) {
            if ($team->club && (! ClubActiveMembership::allows($team->club, $actor)
                || ! ClubActiveMembership::allows($team->club, $profile))) {
                continue;
            }

            $choices[] = 'team_member';
            if (strcasecmp((string) $team->pivot->role, TeamRoles::COACH) === 0) {
                $choices[] = 'trainer';
            }
        }

        $clubs = $actor->clubs()
            ->whereHas('users', fn ($query) => $query->where('users.id', $profile->id))->get();
        foreach ($clubs as $club) {
            if (! ClubActiveMembership::allows($club, $actor, false)
                || ! ClubActiveMembership::allows($club, $profile, false)) {
                continue;
            }

            $roles = ClubRoles::normalize($club->pivot->role, $club->pivot->roles ?? []);
            if (in_array('trainer', $roles, true)) {
                $choices[] = 'trainer';
            }
            if ((int) $club->owner_id === (int) $actor->id || array_intersect(['owner', 'admin'], $roles)) {
                $choices[] = 'club_admin';
            }
        }

        return array_values(array_unique($choices));
    }

    public function endorse(User $actor, User $user, UserSportSkill $userSportSkill, array $input): SkillEndorsement
    {
        abort_unless($userSportSkill->user_id === $user->id, 404);
        $relationships = $this->relationships($user, $actor);
        abort_unless($relationships && $userSportSkill->is_visible, 403);
        abort_if($user->sportProfiles->contains('sport_id', $userSportSkill->sport_id)
            && ! $this->sports->visibleSports($user, $actor)->contains('sport_id', $userSportSkill->sport_id), 403);

        $data = Validator::make($input, [
            'relationship' => ['required', Rule::in($relationships)],
            'level' => ['required', Rule::in(['confirmed', 'good', 'strong', 'exceptional'])],
            'comment' => ['nullable', 'string', 'max:400'],
        ])->validate();

        $endorsement = SkillEndorsement::firstOrCreate(
            [
                'user_sport_skill_id' => $userSportSkill->id,
                'endorser_id' => $actor->id,
            ],
            $data,
        );

        if ($endorsement->wasRecentlyCreated) {
            $this->gamification->grant($user, 'skill_endorsed', $endorsement, [
                'skill_id' => $userSportSkill->sport_skill_id,
                'endorser_id' => $actor->id,
                'relationship' => $data['relationship'],
            ]);
        }

        if ($endorsement->wasRecentlyCreated && $data['relationship'] === 'trainer') {
            $userSportSkill->loadMissing('skill');

            AppNotification::sendLocalized(
                $user,
                'profile.trainer_mentioned',
                'platform.social.trainer_mention_title',
                'platform.social.trainer_mention_body',
                [
                    'name' => $actor->name,
                    'skill' => $userSportSkill->skill->name,
                ],
                [
                    'url' => route('auth.users.show', ['user' => $user->id, 'tab' => 'skills']),
                    'skill_id' => $userSportSkill->id,
                    'endorser_id' => $actor->id,
                ],
            );
        }

        return $endorsement;
    }

    public function recommend(User $actor, User $user, array $input): ProfileRecommendation
    {
        $relationships = $this->relationships($user, $actor);
        abort_unless($relationships, 403);

        $data = Validator::make($input, [
            'relationship' => ['required', Rule::in($relationships)],
            'body' => ['required', 'string', 'min:20', 'max:1000'],
        ])->validate();

        $recommendation = DB::transaction(function () use ($user, $actor, $data) {
            User::query()->lockForUpdate()->findOrFail($user->id);

            return ProfileRecommendation::firstOrCreate([
                'profile_user_id' => $user->id,
                'author_id' => $actor->id,
                'relationship' => $data['relationship'],
                'body' => $data['body'],
                'status' => 'pending',
            ]);
        });
        if (! $recommendation->wasRecentlyCreated) {
            return $recommendation;
        }

        $trainerRecommendation = $data['relationship'] === 'trainer';
        AppNotification::sendLocalized(
            $user,
            $trainerRecommendation ? 'profile.trainer_mentioned' : 'profile.recommendation_received',
            $trainerRecommendation ? 'platform.social.trainer_mention_title' : 'platform.social.recommendation_title',
            $trainerRecommendation ? 'platform.social.trainer_recommendation_body' : 'platform.social.recommendation_body',
            ['name' => $actor->name],
            [
                'url' => route('auth.users.show', ['user' => $user->id, 'tab' => 'recommendations']),
                'recommendation_id' => $recommendation->id,
                'author_id' => $actor->id,
            ],
        );

        return $recommendation;
    }

    public function decide(User $actor, ProfileRecommendation $recommendation, bool $approve): bool
    {
        abort_unless($actor->id === $recommendation->profile_user_id, 403);

        return DB::transaction(function () use ($actor, $recommendation, $approve) {
            $current = ProfileRecommendation::query()->lockForUpdate()->findOrFail($recommendation->id);
            abort_unless($actor->id === $current->profile_user_id, 403);
            $status = $approve ? 'approved' : 'rejected';
            if ($current->status !== 'pending') {
                return $current->status === $status;
            }

            $current->update(['status' => $status]);
            if ($approve) {
                $this->gamification->grant($current->profileUser, 'recommendation_approved', $current, [
                    'author_id' => $current->author_id,
                    'relationship' => $current->relationship,
                ]);
            } else {
                $this->gamification->penalize($current->author, 'recommendation_rejected', $current, [
                    'profile_user_id' => $current->profile_user_id,
                ]);
            }

            return true;
        });
    }
}
