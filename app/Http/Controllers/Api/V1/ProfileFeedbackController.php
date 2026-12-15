<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProfileRecommendation;
use App\Models\User;
use App\Models\UserSportSkill;
use App\Services\ProfileFeedbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileFeedbackController extends Controller
{
    public function __construct(private ProfileFeedbackService $feedback) {}

    public function show(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($user->isProfileVisibleTo($viewer)
            && ! $user->hasBlocked($viewer) && ! $viewer->hasBlocked($user), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);

        $relationships = $this->feedback->relationships($user, $viewer);
        $recommendations = $this->feedback->recommendations($user, $viewer)
            ->with('author:id,name')->simplePaginate(12);
        $skills = $this->feedback->skills($user, $viewer)
            ->where('is_visible', true)
            ->with(['sport:id,name,slug', 'skill:id,name'])
            ->withExists(['endorsements as viewer_has_endorsed' => fn ($q) => $q->where('endorser_id', $viewer->id)])
            ->get();

        return response()->json(['data' => [
            'user_id' => $user->id,
            'viewer_id' => $viewer->id,
            'name' => $user->name,
            'is_self' => $user->is($viewer),
            'relationships' => $relationships,
            'page' => $recommendations->currentPage(),
            'has_more' => $recommendations->hasMorePages(),
            'recommendations' => $recommendations->getCollection()->map(fn (ProfileRecommendation $row) => [
                'id' => $row->id,
                'status' => $row->status,
                'relationship' => $row->relationship,
                'body' => $row->body,
                'author' => $row->author?->name,
            ]),
            'skills' => $skills->map(fn (UserSportSkill $skill) => [
                'id' => $skill->id,
                'name' => $skill->skill?->name,
                'sport' => $skill->sport?->name,
                'endorsements_count' => $skill->endorsements_count,
                'viewer_has_endorsed' => (bool) $skill->viewer_has_endorsed,
            ]),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function recommend(Request $request, User $user): JsonResponse
    {
        $entry = $this->feedback->recommend($request->user(), $user, $request->all());

        return response()->json(['data' => ['id' => $entry->id, 'status' => $entry->status]], $entry->wasRecentlyCreated ? 201 : 200);
    }

    public function endorse(Request $request, User $user, UserSportSkill $userSportSkill): JsonResponse
    {
        $entry = $this->feedback->endorse($request->user(), $user, $userSportSkill, $request->all());

        return response()->json(['data' => ['id' => $entry->id]], $entry->wasRecentlyCreated ? 201 : 200);
    }

    public function approve(Request $request, ProfileRecommendation $profileRecommendation): JsonResponse
    {
        return $this->decide($request, $profileRecommendation, true);
    }

    public function reject(Request $request, ProfileRecommendation $profileRecommendation): JsonResponse
    {
        return $this->decide($request, $profileRecommendation, false);
    }

    private function decide(Request $request, ProfileRecommendation $recommendation, bool $approve): JsonResponse
    {
        if (! $this->feedback->decide($request->user(), $recommendation, $approve)) {
            return response()->json(['code' => 'recommendation_already_decided'], 409);
        }

        return response()->json(['data' => ['id' => $recommendation->id, 'status' => $approve ? 'approved' : 'rejected']]);
    }
}
