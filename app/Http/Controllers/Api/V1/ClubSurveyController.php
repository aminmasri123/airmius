<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\ClubSurvey;
use App\Models\ClubSurveyOption;
use App\Models\Team;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\Performance\ResourceReadCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClubSurveyController extends Controller
{
    public function index(Request $request, Club $club)
    {
        $this->authorizeSurveyAccess($request, $club);
        $user = $request->user();

        $surveys = ClubSurvey::query()
            ->where('club_id', $club->id)
            ->with([
                'club',
                'team.club',
                'options' => fn ($query) => $query->withCount('votes'),
                'team:id,name,club_id,club_department_id',
                'votes' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->withCount('votes')
            ->orderByDesc('id')
            ->get();

        return ResourceReadCache::render($request, fn () => response()->json([
            'data' => $surveys
                ->filter(fn (ClubSurvey $survey) => $this->canManageSurvey($survey, $user) || $this->visibleTo($user, $survey))
                ->map(fn (ClubSurvey $survey) => $this->payload($survey, $user))
                ->values(),
        ]));
    }

    public function store(Request $request, Club $club)
    {
        $data = $this->validateSurvey($request, $club);
        $teamId = $this->resolveTeamId($data);
        $this->authorizeTarget($request, $club, $teamId, ClubPermissions::SURVEYS_EDIT);

        $survey = DB::transaction(function () use ($request, $club, $data, $teamId) {
            $survey = ClubSurvey::create([
                'status' => 'open',
                'club_id' => $club->id,
                'user_id' => $request->user()->id,
                'question' => trim($data['question']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'audience_type' => $data['audience_type'],
                'team_id' => $teamId,
                'quorum' => $data['quorum'] ?? null,
                'allow_multiple' => (bool) ($data['allow_multiple'] ?? false),
                'is_anonymous' => (bool) ($data['is_anonymous'] ?? false),
                'results_visibility' => $data['results_visibility'] ?? 'always',
                'allow_vote_change' => array_key_exists('allow_vote_change', $data) ? (bool) $data['allow_vote_change'] : true,
                'closes_at' => $data['closes_at'] ?? null,
            ]);
            $this->replaceOptions($survey, $data['options']);

            return $survey->load(['options', 'team:id,name,club_id,club_department_id']);
        });

        return response()->json([
            'message' => __('organization.survey.created'),
            'data' => $this->payload($survey, $request->user()),
        ], 201);
    }

    public function update(Request $request, Club $club, ClubSurvey $survey)
    {
        $this->ensureSurveyClub($club, $survey);
        $this->authorizeSurvey($request, $survey, ClubPermissions::SURVEYS_EDIT);

        $data = $this->validateSurvey($request, $club);
        $teamId = $this->resolveTeamId($data);
        $this->authorizeTarget($request, $club, $teamId, ClubPermissions::SURVEYS_EDIT);

        DB::transaction(function () use ($request, $club, $survey, $data, $teamId): void {
            $survey = $this->lockSurvey($club, $survey);
            $this->authorizeSurvey($request, $survey, ClubPermissions::SURVEYS_EDIT);
            abort_unless($survey->isOpen(), 409);
            $this->ensureNoVotes($survey);
            $survey->update([
                'question' => trim($data['question']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'audience_type' => $data['audience_type'],
                'team_id' => $teamId,
                'quorum' => $data['quorum'] ?? null,
                'allow_multiple' => array_key_exists('allow_multiple', $data) ? (bool) $data['allow_multiple'] : (bool) $survey->allow_multiple,
                'is_anonymous' => array_key_exists('is_anonymous', $data) ? (bool) $data['is_anonymous'] : (bool) $survey->is_anonymous,
                'results_visibility' => $data['results_visibility'] ?? $survey->results_visibility ?? 'always',
                'allow_vote_change' => array_key_exists('allow_vote_change', $data) ? (bool) $data['allow_vote_change'] : (bool) $survey->allow_vote_change,
                'closes_at' => $data['closes_at'] ?? null,
            ]);
            $survey->options()->delete();
            $this->replaceOptions($survey, $data['options']);
        });

        return response()->json([
            'message' => __('organization.survey.updated'),
            'data' => $this->payload(
                $survey->fresh()->load(['options', 'team:id,name,club_id,club_department_id', 'votes']),
                $request->user(),
            ),
        ]);
    }

    public function vote(Request $request, Club $club, ClubSurvey $survey)
    {
        $this->ensureSurveyClub($club, $survey);
        $this->authorizeSurveyAccess($request, $club);
        $vote = DB::transaction(function () use ($request, $club, $survey) {
            $survey = $this->lockSurvey($club, $survey);
            abort_unless($this->visibleTo($request->user(), $survey), 403, __('organization.survey.not_available'));

            if (! $survey->isOpen()) {
                throw ValidationException::withMessages(['survey' => __('organization.survey.already_closed')]);
            }

            $existingVotes = $survey->votes()->where('user_id', $request->user()->id)->get();
            if ($existingVotes->isNotEmpty() && $survey->allow_vote_change === false) {
                throw ValidationException::withMessages(['survey' => __('organization.survey.vote_locked')]);
            }

            if ($survey->allow_multiple) {
                $data = $request->validate([
                    'option_ids' => ['required_without:option_id', 'array', 'min:1'],
                    'option_ids.*' => ['integer', 'distinct', 'exists:club_survey_options,id'],
                    'option_id' => ['required_without:option_ids', 'integer', 'exists:club_survey_options,id'],
                ]);
                $optionIds = collect($data['option_ids'] ?? [$data['option_id']])->map(fn ($id) => (int) $id)->unique()->values();
                $validCount = ClubSurveyOption::query()
                    ->where('club_survey_id', $survey->id)
                    ->whereIn('id', $optionIds)
                    ->count();
                abort_unless($validCount === $optionIds->count(), 404);

                $survey->votes()->where('user_id', $request->user()->id)->delete();
                $created = $optionIds->map(fn (int $optionId) => $survey->votes()->create([
                    'user_id' => $request->user()->id,
                    'club_survey_option_id' => $optionId,
                ]));

                return $created->first();
            }

            $data = $request->validate([
                'option_id' => ['required', 'integer', 'exists:club_survey_options,id'],
            ]);
            $option = ClubSurveyOption::query()
                ->whereKey($data['option_id'])
                ->where('club_survey_id', $survey->id)
                ->firstOrFail();

            $survey->votes()->where('user_id', $request->user()->id)->delete();

            return $survey->votes()->create([
                'user_id' => $request->user()->id,
                'club_survey_option_id' => $option->id,
            ]);
        });

        $myOptionIds = $survey->votes()->where('user_id', $request->user()->id)->pluck('club_survey_option_id')->map(fn ($id) => (int) $id)->values()->all();

        return response()->json([
            'message' => __('organization.survey.vote_saved'),
            'data' => [
                'vote_id' => $vote->id,
                'survey_id' => $survey->id,
                'option_id' => $vote->club_survey_option_id,
                'option_ids' => $myOptionIds,
            ],
        ]);
    }

    public function close(Request $request, Club $club, ClubSurvey $survey)
    {
        $this->ensureSurveyClub($club, $survey);
        DB::transaction(function () use ($request, $club, $survey): void {
            $survey = $this->lockSurvey($club, $survey);
            $this->authorizeSurvey($request, $survey, ClubPermissions::SURVEYS_CLOSE);
            $survey->update(['status' => 'closed']);
        });

        return response()->json([
            'message' => __('organization.survey.closed'),
            'data' => ['id' => $survey->id, 'status' => 'closed'],
        ]);
    }

    public function destroy(Request $request, Club $club, ClubSurvey $survey)
    {
        $this->ensureSurveyClub($club, $survey);
        DB::transaction(function () use ($request, $club, $survey): void {
            $survey = $this->lockSurvey($club, $survey);
            $this->authorizeSurvey($request, $survey, ClubPermissions::SURVEYS_DELETE);
            $this->ensureNoVotes($survey);
            $survey->delete();
        });

        return response()->json([
            'message' => __('organization.survey.deleted'),
            'data' => ['deleted' => true],
        ]);
    }

    // Re-check the current audience, deadline and votes under the same lock as the write.
    private function lockSurvey(Club $club, ClubSurvey $survey): ClubSurvey
    {
        return ClubSurvey::query()->where('club_id', $club->id)->lockForUpdate()->findOrFail($survey->id);
    }

    private function ensureNoVotes(ClubSurvey $survey): void
    {
        if ($survey->votes()->exists()) {
            throw ValidationException::withMessages(['survey' => __('organization.survey.has_votes')]);
        }
    }

    public function export(Request $request, Club $club, ClubSurvey $survey)
    {
        $this->ensureSurveyClub($club, $survey);
        abort_unless(
            $this->allowsForSurvey($survey, $request->user(), ClubPermissions::SURVEYS_EDIT)
                || $this->allowsForSurvey($survey, $request->user(), ClubPermissions::SURVEYS_CLOSE),
            403
        );

        $survey->load(['options' => fn ($query) => $query->withCount('votes'), 'team:id,name']);
        $totalVotes = (int) $survey->options->sum('votes_count');
        $lines = [
            implode(';', ['Option', 'Stimmen', 'Anteil (%)']),
        ];
        foreach ($survey->options as $option) {
            $count = (int) $option->votes_count;
            $percent = $totalVotes > 0 ? number_format(($count / $totalVotes) * 100, 1, ',', '') : '0,0';
            $label = '"' . str_replace('"', '""', $option->label) . '"';
            $lines[] = implode(';', [$label, $count, $percent]);
        }

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="survey-' . $survey->id . '.csv"',
        ]);
    }

    private function validateSurvey(Request $request, Club $club): array
    {
        return $request->validate([
            'question' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'audience_type' => ['required', Rule::in(['all_members', 'team'])],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->where('club_id', $club->id)],
            'quorum' => ['nullable', 'integer', 'min:1', 'max:100'],
            'allow_multiple' => ['sometimes', 'boolean'],
            'is_anonymous' => ['sometimes', 'boolean'],
            'results_visibility' => ['sometimes', Rule::in(['always', 'after_vote', 'after_close'])],
            'allow_vote_change' => ['sometimes', 'boolean'],
            'closes_at' => ['nullable', 'date', 'after:now'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
        ]);
    }

    private function resolveTeamId(array $data): ?int
    {
        $teamId = $data['audience_type'] === 'team' ? ($data['team_id'] ?? null) : null;
        if ($data['audience_type'] === 'team' && ! $teamId) {
            throw ValidationException::withMessages(['team_id' => __('organization.survey.team_required')]);
        }

        return $teamId ? (int) $teamId : null;
    }

    private function replaceOptions(ClubSurvey $survey, array $options): void
    {
        foreach (array_values($options) as $index => $label) {
            $survey->options()->create(['label' => trim($label), 'sort_order' => $index]);
        }
    }

    private function authorizeSurveyAccess(Request $request, Club $club): void
    {
        $user = $request->user();
        if ($this->canManageAnySurvey($club, $user)) {
            return;
        }

        $isMember = $club->users()
            ->where('users.id', $user->id)
            ->where(function ($query) {
                $query->whereNull('club_user.membership_status')
                    ->orWhere('club_user.membership_status', 'active');
            })
            ->exists();
        abort_unless($isMember, 403, __('organization.survey.members_only'));
    }

    private function eligibleVoters(ClubSurvey $survey)
    {
        $members = $survey->club->users()->where(fn ($query) =>
            $query->whereNull('club_user.membership_status')->orWhere('club_user.membership_status', 'active'));
        if ($survey->audience_type === 'team') {
            $members->whereHas('teams', fn ($query) => $query
                ->where('teams.club_id', $survey->club_id)->whereKey($survey->team_id));
        }

        return $members;
    }

    private function visibleTo(User $user, ClubSurvey $survey): bool
    {
        return ResourceReadCache::remember(
            "survey-member:{$survey->club_id}:{$survey->audience_type}:{$survey->team_id}:{$user->id}",
            fn () => $this->eligibleVoters($survey)->whereKey($user->id)->exists(),
        );
    }

    private function payload(ClubSurvey $survey, User $user): array
    {
        $totalVotes = (int) ($survey->votes_count ?? $survey->votes()->count());
        $eligible = ResourceReadCache::remember(
            "survey-count:{$survey->club_id}:{$survey->audience_type}:{$survey->team_id}",
            fn () => $this->eligibleVoters($survey)->count(),
        );
        $quorumReached = $survey->quorum === null
            ? true
            : ($eligible > 0 && $totalVotes >= (int) ceil($eligible * $survey->quorum / 100));
        $canEdit = $this->allowsForSurvey($survey, $user, ClubPermissions::SURVEYS_EDIT);
        $canClose = $this->allowsForSurvey($survey, $user, ClubPermissions::SURVEYS_CLOSE);
        $canDelete = $this->allowsForSurvey($survey, $user, ClubPermissions::SURVEYS_DELETE);
        $canManage = $canEdit || $canClose || $canDelete;
        $myOptionIds = $survey->votes->pluck('club_survey_option_id')->map(fn ($id) => (int) $id)->values()->all();
        $visibility = $survey->results_visibility ?? 'always';
        $resultsVisible = $canManage
            || $visibility === 'always'
            || ($visibility === 'after_vote' && $myOptionIds !== [])
            || ($visibility === 'after_close' && ! $survey->isOpen());

        return [
            'id' => $survey->id,
            'club_id' => $survey->club_id,
            'question' => $survey->question,
            'description' => $survey->description,
            'status' => $survey->status,
            'audience_type' => $survey->audience_type,
            'team_id' => $survey->team_id,
            'team' => $survey->team ? ['id' => $survey->team->id, 'name' => $survey->team->name] : null,
            'quorum' => $survey->quorum,
            'allow_multiple' => (bool) $survey->allow_multiple,
            'is_anonymous' => (bool) $survey->is_anonymous,
            'results_visibility' => $visibility,
            'allow_vote_change' => (bool) ($survey->allow_vote_change ?? true),
            'results_visible' => $resultsVisible,
            'eligible_voters' => $eligible,
            'quorum_reached' => $quorumReached,
            'closes_at' => $survey->closes_at?->toJSON(),
            'can_vote' => $survey->isOpen() && $this->visibleTo($user, $survey)
                && ($myOptionIds === [] || (bool) ($survey->allow_vote_change ?? true)),
            'my_option_id' => $myOptionIds[0] ?? null,
            'my_option_ids' => $myOptionIds,
            'votes' => $resultsVisible ? $totalVotes : null,
            'can_manage' => $canManage,
            'can_edit' => $canEdit,
            'can_close' => $canClose,
            'can_delete' => $canDelete,
            'options' => $survey->options->map(fn (ClubSurveyOption $option) => [
                'id' => $option->id,
                'label' => $option->label,
                'sort_order' => (int) $option->sort_order,
                'votes' => $resultsVisible ? (int) ($option->votes_count ?? $option->votes()->count()) : null,
            ])->values()->all(),
        ];
    }

    private function ensureSurveyClub(Club $club, ClubSurvey $survey): void
    {
        abort_unless((int) $survey->club_id === (int) $club->id, 404);
    }

    private function authorizeSurvey(Request $request, ClubSurvey $survey, string $permission): void
    {
        abort_unless($this->allowsForSurvey($survey, $request->user(), $permission), 403);
    }

    private function authorizeTarget(Request $request, Club $club, ?int $teamId, string $permission): void
    {
        if ($teamId) {
            $team = Team::query()->with('club')->where('club_id', $club->id)->findOrFail($teamId);
            abort_unless(ClubPermissions::allowsForTeam($team, $request->user(), $permission), 403);

            return;
        }

        abort_unless(ClubPermissions::allows($club, $request->user(), $permission), 403);
    }

    private function allowsForSurvey(ClubSurvey $survey, User $user, string $permission): bool
    {
        if ($survey->team_id) {
            $survey->loadMissing('team.club');

            return $survey->team && ClubPermissions::allowsForTeam($survey->team, $user, $permission);
        }

        $survey->loadMissing('club');

        return $survey->club && ClubPermissions::allows($survey->club, $user, $permission);
    }

    private function canManageSurvey(ClubSurvey $survey, User $user): bool
    {
        return collect([
            ClubPermissions::SURVEYS_EDIT,
            ClubPermissions::SURVEYS_CLOSE,
            ClubPermissions::SURVEYS_DELETE,
        ])->contains(fn (string $permission) => $this->allowsForSurvey($survey, $user, $permission));
    }

    private function canManageAnySurvey(Club $club, User $user): bool
    {
        return collect([
            ClubPermissions::SURVEYS_EDIT,
            ClubPermissions::SURVEYS_CLOSE,
            ClubPermissions::SURVEYS_DELETE,
        ])->contains(fn (string $permission) => ClubPermissions::allowsAnyScope($club, $user, $permission));
    }
}
