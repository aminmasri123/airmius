<?php

namespace App\Http\Controllers;

use App\Models\ProfileRecommendation;
use App\Models\Sport;
use App\Models\User;
use App\Models\UserSport;
use App\Models\UserSportSkill;
use App\Services\GamificationService;
use App\Services\ProfileFeedbackService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileGamificationController extends Controller
{
    public function __construct(private GamificationService $gamification) {}

    public function storeSport(Request $request)
    {
        $data = $request->validate([
            'sport_id' => ['required', Rule::exists('sports', 'id')->where('is_active', true)],
            'status' => ['required', Rule::in(['active', 'wants_to_learn', 'coach', 'interested'])],
            'experience_level' => ['required', Rule::in(['beginner', 'intermediate', 'advanced', 'expert', 'elite'])],
            'visibility' => ['sometimes', 'required', Rule::in(['private', 'trainer', 'public'])],
            'change_visibility' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();

        $userSport = UserSport::firstOrCreate(
            [
                'user_id' => $user->id,
                'sport_id' => $data['sport_id'],
            ],
            [
                'status' => $data['status'],
                'experience_level' => $data['experience_level'],
                'visibility' => $data['visibility'] ?? 'public',
            ],
        );

        $createdSportProfile = $userSport->wasRecentlyCreated;
        if (! $createdSportProfile) {
            // Only explicit visibility edits may change a previous privacy choice.
            $userSport->update([
                'status' => $data['status'],
                'experience_level' => $data['experience_level'],
                ...(($data['change_visibility'] ?? false) && isset($data['visibility']) ? ['visibility' => $data['visibility']] : []),
            ]);
        }

        Sport::query()
            ->with('skills')
            ->findOrFail($data['sport_id'])
            ->skills
            ->each(fn ($skill) => UserSportSkill::firstOrCreate(
                [
                    'user_id' => $user->id,
                    'sport_skill_id' => $skill->id,
                ],
                [
                    'sport_id' => $skill->sport_id,
                    'self_level' => $data['status'] === 'wants_to_learn' ? 'learning' : 'developing',
                    'is_visible' => true,
                ],
            ));

        if ($createdSportProfile) {
            $this->gamification->grant($user, 'sport_profile_added', $userSport, [
                'sport_id' => $data['sport_id'],
                'status' => $data['status'],
            ]);
        }

        return back()->with('message', __('platform.social.sport_profile_updated'));
    }

    public function updateSkill(Request $request, UserSportSkill $userSportSkill)
    {
        abort_unless($request->user()->is($userSportSkill->user), 403);

        $data = $request->validate([
            'self_level' => ['required', Rule::in(['learning', 'developing', 'solid', 'strong', 'expert'])],
            'is_visible' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $oldLevel = $userSportSkill->self_level;

        $userSportSkill->update([
            'self_level' => $data['self_level'],
            'is_visible' => $data['is_visible'] ?? $userSportSkill->is_visible,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $userSportSkill->notes,
        ]);

        $reason = $this->skillLevelRank($data['self_level']) > $this->skillLevelRank($oldLevel)
            ? 'skill_level_improved'
            : 'skill_profile_refined';

        $this->gamification->grant($request->user(), $reason, $userSportSkill, [
            'old_level' => $oldLevel,
            'new_level' => $data['self_level'],
        ]);

        return back()->with('message', __('platform.social.skill_updated'));
    }

    public function endorse(Request $request, User $user, UserSportSkill $userSportSkill, ProfileFeedbackService $feedback)
    {
        $feedback->endorse($request->user(), $user, $userSportSkill, $request->all());

        return back()->with('message', __('platform.social.skill_confirmed'));
    }

    public function recommend(Request $request, User $user, ProfileFeedbackService $feedback)
    {
        $feedback->recommend($request->user(), $user, $request->all());

        return back()->with('message', __('platform.social.recommendation_sent'));
    }

    public function approveRecommendation(Request $request, ProfileRecommendation $profileRecommendation, ProfileFeedbackService $feedback)
    {
        return $feedback->decide($request->user(), $profileRecommendation, true)
            ? back()->with('message', 'Empfehlung wurde veröffentlicht.') : back();
    }

    public function rejectRecommendation(Request $request, ProfileRecommendation $profileRecommendation, ProfileFeedbackService $feedback)
    {
        return $feedback->decide($request->user(), $profileRecommendation, false)
            ? back()->with('message', 'Empfehlung wurde abgelehnt.') : back();
    }

    private function skillLevelRank(string $level): int
    {
        return [
            'learning' => 1,
            'developing' => 2,
            'solid' => 3,
            'strong' => 4,
            'expert' => 5,
        ][$level] ?? 1;
    }
}
