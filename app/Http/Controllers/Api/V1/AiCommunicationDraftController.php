<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Services\Ai\AirmiusAiService;
use App\Support\ClubPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class AiCommunicationDraftController extends Controller
{
    public function __invoke(Request $request, AirmiusAiService $ai): JsonResponse
    {
        $data = $request->validate([
            'club_id' => ['nullable', 'required_with:team_id', 'integer', 'min:1'],
            'team_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['required', 'string', Rule::in(['message', 'invitation', 'report'])],
            'tone' => ['nullable', 'string', 'max:80'],
            'audience' => ['required', 'string', 'max:240'],
            'purpose' => ['required', 'string', 'max:600'],
            'locale' => ['nullable', 'string', 'max:12'],
            'channel' => ['nullable', 'string', 'max:80'],
            'instructions' => ['nullable', 'string', 'max:1200'],
            'source_context' => ['required', 'array', 'min:1', 'max:8'],
            'source_context.*.label' => ['nullable', 'string', 'max:160'],
            'source_context.*.reference' => ['nullable', 'string', 'max:220'],
            'source_context.*.excerpt' => ['required', 'string', 'max:1000'],
        ]);

        // Club messages use the same target permissions as manual drafts.
        if (isset($data['club_id'])) {
            $club = Club::findOrFail($data['club_id']);
            $team = isset($data['team_id']) ? $club->teams()->findOrFail($data['team_id']) : null;
            $allowed = $team
                ? ClubPermissions::allowsForTeam($team, $request->user(), ClubPermissions::ANNOUNCEMENTS_EDIT)
                : ClubPermissions::allows($club, $request->user(), ClubPermissions::ANNOUNCEMENTS_EDIT);
            abort_unless($allowed, 403);
        }

        try {
            return response()->json([
                'data' => $ai->generateCommunicationDraft($request->user(), $data),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }
    }
}
