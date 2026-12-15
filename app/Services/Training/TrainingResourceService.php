<?php

namespace App\Services\Training;

use App\Models\SportRoute;
use App\Models\SportRouteTrack;
use App\Models\Team;
use App\Models\TrainingLog;
use App\Models\TrainingLogFeedback;
use App\Models\TrainingPlan;
use App\Models\TrainingPlanItem;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\Roles;
use App\Support\TeamRoles;
use Illuminate\Validation\ValidationException;

class TrainingResourceService
{
    public function __construct(private readonly TrainingRouteLinkService $routeLinks) {}

    public function plan(TrainingPlan $plan, User $viewer): array
    {
        $items = $plan->items;
        $itemCount = max(1, $items->count());
        $completedCount = $items->filter(fn ($item) => $item->relationLoaded('logs') && $item->logs->contains(fn ($log) => $log->status === 'completed'))->count();
        $partialCount = $items->filter(fn ($item) => $item->relationLoaded('logs') && $item->logs->contains(fn ($log) => $log->status === 'partial'))->count();
        $missedCount = $items->filter(fn ($item) => $item->relationLoaded('logs') && $item->logs->contains(fn ($log) => $log->status === 'missed'))->count();

        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'description' => $plan->description,
            'cadence' => $plan->cadence,
            'starts_on' => $plan->starts_on?->toDateString(),
            'ends_on' => $plan->ends_on?->toDateString(),
            'status' => $plan->status,
            'share_permission' => $plan->share_permission,
            'settings' => $plan->settings ?? [],
            'target_type' => $this->planTargetType($plan),
            'team_mode' => data_get($plan->settings, 'team_mode'),
            'creator' => $plan->creator ? $this->user($plan->creator) : null,
            'team' => $plan->team ? ['id' => $plan->team->id, 'name' => $plan->team->name] : null,
            'can_write' => $this->canWritePlan($viewer, $plan),
            'can_delete' => $this->canDeletePlan($viewer, $plan),
            'progress' => [
                'completed' => $completedCount,
                'partial' => $partialCount,
                'missed' => $missedCount,
                'open' => max(0, $items->count() - $completedCount - $partialCount - $missedCount),
                'percent' => $items->count() ? (int) round(($completedCount / $itemCount) * 100) : 0,
            ],
            'items' => $items->map(fn ($item) => [
                ...$item->attributesToArray(),
                ...app(TrainingExerciseContentService::class)->present($item),
                'sport_route' => $item->relationLoaded('sportRoute') && $item->sportRoute
                    ? $this->routeLinks->routeSummary($item->sportRoute)
                    : null,
                'log_statuses' => $item->relationLoaded('logs')
                    ? $item->logs->map(fn (TrainingLog $log) => [
                        'id' => $log->id,
                        'status' => $log->status,
                        'user_id' => $log->user_id,
                        'reason' => $log->metrics['missed_reason'] ?? null,
                    ])
                    : [],
            ]),
            'assignments' => $plan->assignments->map(fn ($assignment) => [
                'id' => $assignment->id,
                'permission' => $assignment->permission,
                'user' => $assignment->user ? $this->user($assignment->user) : null,
                'team' => $assignment->team ? ['id' => $assignment->team->id, 'name' => $assignment->team->name] : null,
            ]),
        ];
    }

    public function logTeams(User $user): array
    {
        return $user->teams()->with('club:id,name')->orderBy('name')
            ->get(['teams.id', 'teams.name', 'teams.club_id'])
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'club_id' => $team->club_id,
                'club_name' => $team->club?->name,
            ])->all();
    }

    public function log(TrainingLog $log): array
    {
        $viewer = request()->user();
        $canViewProtectedCaseFile = $viewer
            ? app(TrainingLogAccessService::class)->canViewProtectedCaseFile($viewer, $log)
            : false;

        return [
            'id' => $log->id,
            'title' => $log->title,
            'status' => $log->status,
            'sport_type' => $log->sport_type,
            'performed_at' => $log->performed_at?->toIso8601String(),
            'created_at' => $log->created_at?->toIso8601String(),
            'updated_at' => $log->updated_at?->toIso8601String(),
            'duration_minutes' => $log->duration_minutes,
            'distance_meters' => $log->distance_meters,
            'calories' => $log->calories,
            'intensity' => $log->intensity,
            'can_feedback' => $canViewProtectedCaseFile && $log->status !== 'draft',
            'notes' => $canViewProtectedCaseFile ? $log->notes : null,
            'trainer_feedback' => $canViewProtectedCaseFile ? $log->trainer_feedback : null,
            'metrics' => $canViewProtectedCaseFile ? ($log->metrics ?? []) : ['privacy_scope' => 'team'],
            'athlete' => $this->reportAuthor($log->athlete),
            'creator' => $this->reportAuthor($log->creator),
            'trainer' => $this->reportAuthor($log->trainer),
            'team' => $log->team ? ['id' => $log->team->id, 'name' => $log->team->name] : null,
            'plan' => $canViewProtectedCaseFile && $log->plan ? ['id' => $log->plan->id, 'title' => $log->plan->title] : null,
            'plan_item' => $canViewProtectedCaseFile && $log->planItem ? [
                'id' => $log->planItem->id,
                'title' => $log->planItem->title,
                'sport_type' => $log->planItem->sport_type,
                'description' => $log->planItem->description,
                'scheduled_at' => $log->planItem->scheduled_at?->toIso8601String(),
                'duration_minutes' => $log->planItem->duration_minutes,
                'distance_meters' => $log->planItem->distance_meters,
                'calories' => $log->planItem->calories,
                'intensity' => $log->planItem->intensity,
                'todos' => $log->planItem->todos ?? [],
                'metrics' => $log->planItem->metrics ?? [],
                'sport_route' => $log->planItem->relationLoaded('sportRoute') && $log->planItem->sportRoute
                    ? $this->routeLinks->routeSummary($log->planItem->sportRoute)
                    : null,
            ] : null,
            'sport_route' => $canViewProtectedCaseFile && $log->relationLoaded('sportRoute') && $log->sportRoute
                ? $this->routeLinks->routeSummary($log->sportRoute)
                : null,
            'sport_route_track' => $canViewProtectedCaseFile && $log->relationLoaded('sportRouteTrack') && $log->sportRouteTrack
                ? $this->routeLinks->trackSummary($log->sportRouteTrack)
                : null,
            'plan_comparison' => $canViewProtectedCaseFile ? $this->trainingPlanComparison($log) : null,
            'entries' => $log->entries->map(fn ($entry) => [
                'id' => $entry->id,
                'title' => $entry->title,
                'sets' => $entry->sets,
                'reps' => $entry->reps,
                'weight_kg' => $entry->weight_kg,
                'duration_seconds' => $entry->duration_seconds,
                'distance_meters' => $entry->distance_meters,
                'intensity' => $entry->intensity,
                'notes' => $canViewProtectedCaseFile ? $entry->notes : null,
                'metrics' => $canViewProtectedCaseFile ? ($entry->metrics ?? []) : [],
            ]),
            'feedbacks' => $canViewProtectedCaseFile && $log->relationLoaded('feedbacks')
                ? $log->feedbacks->map(fn (TrainingLogFeedback $feedback) => [
                    'id' => $feedback->id,
                    'body' => $feedback->body,
                    'role' => $feedback->role,
                    'classification' => $feedback->classification,
                    'retention_until' => $feedback->retention_until?->toIso8601String(),
                    'created_at' => $feedback->created_at?->toIso8601String(),
                    'author' => $this->reportAuthor($feedback->author),
                ])
                : [],
        ];
    }

    private function reportAuthor(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $this->user($user)['name']] : null;
    }

    public function planItemDetail(TrainingPlanItem $item): array
    {
        return [
            ...$item->attributesToArray(),
            ...app(TrainingExerciseContentService::class)->present($item),
            'sport_route' => $item->relationLoaded('sportRoute') && $item->sportRoute
                ? $this->routeLinks->routeSummary($item->sportRoute)
                : null,
            'logs' => $item->relationLoaded('logs')
                ? $item->logs->map(fn (TrainingLog $log) => $this->log($log))
                : [],
            'stats' => [
                'completed' => $item->relationLoaded('logs') ? $item->logs->where('status', 'completed')->count() : 0,
                'partial' => $item->relationLoaded('logs') ? $item->logs->where('status', 'partial')->count() : 0,
                'missed' => $item->relationLoaded('logs') ? $item->logs->where('status', 'missed')->count() : 0,
                'in_progress' => $item->relationLoaded('logs') ? $item->logs->where('status', 'in_progress')->count() : 0,
            ],
        ];
    }

    public function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: $user->name,
            'email' => $user->email,
        ];
    }

    /** @return array<string, mixed> */
    public function routeReference(SportRoute $route): array
    {
        return $this->routeLinks->routeSummary($route);
    }

    /** @return array<string, mixed> */
    public function trackReference(SportRouteTrack $track): array
    {
        return $this->routeLinks->trackSummary($track);
    }

    public function canWritePlan(User $user, TrainingPlan $plan): bool
    {
        if (! $plan->isReleasedTo($user)) {
            return false;
        }

        if (
            (int) $plan->created_by === (int) $user->id
            && ! $plan->team_id && ! $plan->club_training_group_id
            && $this->planTargetType($plan) === 'self'
        ) {
            return true;
        }

        if (! $this->canManageTrainingPlans($user) || ! $this->canManagePlanScope($user, $plan)) {
            return false;
        }

        if ((int) $plan->created_by === (int) $user->id) {
            return true;
        }

        $teamIds = $user->teams()->pluck('teams.id');

        return $plan->assignments()
            ->where('permission', 'write')
            ->where(function ($query) use ($user, $teamIds) {
                $query
                    ->where('user_id', $user->id)
                    ->orWhereIn('team_id', $teamIds);
            })
            ->exists();
    }

    /**
     * Trainingspläne sind eine fachliche Trainer-Funktion. Team-Mitgliedschaft
     * oder eine Schreibzuweisung allein darf diese Berechtigung nicht verleihen.
     */
    public function canManageTrainingPlans(User $user): bool
    {
        // A controller instance can survive a role change between requests.
        $cache = request()->attributes;
        $key = 'training.manage_plans.'.$user->getKey();
        if ($cache->has($key)) {
            return $cache->get($key);
        }

        $allowed = false;

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            $allowed = true;
        } elseif ($user->hasAnyRole([
            'club_owner',
            'coach',
            'assistant_coach',
            'performance_coach',
            'fitness_coach',
        ])) {
            $allowed = true;
        } elseif ($user->clubs()->get()->contains(fn ($club) => ClubPermissions::allowsAnyScope(
            $club,
            $user,
            ClubPermissions::TRAINING_PLANS_EDIT,
        ))) {
            $allowed = true;
        } else {
            // ClubPresident ist eine Team-Pivot-Rolle. Captain und TeamManager
            // sind bewusst nicht enthalten.
            $allowed = $user->teams()
                ->with('club')
                ->wherePivotIn('role', [
                    TeamRoles::COACH,
                    TeamRoles::CLUB_PRESIDENT,
                    'coach',
                    'club_president',
                ])
                ->get()
                ->contains(fn (Team $team) => ! $team->club
                    || ! ClubPermissions::explicitlyDenies(
                        $team->club,
                        $user,
                        ClubPermissions::TRAINING_PLANS_EDIT,
                    ));
        }

        $cache->set($key, $allowed);

        return $allowed;
    }

    /** Every authenticated athlete may create plans for their own training. */
    public function canCreatePersonalTrainingPlans(User $user): bool
    {
        return $user->exists;
    }

    public function canDeletePlan(User $user, TrainingPlan $plan): bool
    {
        return (int) $plan->created_by === (int) $user->id && $this->canWritePlan($user, $plan);
    }

    /**
     * Teams, die ein berechtigter Nutzer bei der Planerstellung auswählen darf.
     * Club-Owner verwalten dabei auch Teams ihres Clubs, ohne selbst in jedem
     * einzelnen Team Mitglied sein zu müssen.
     */
    public function trainingPlanTeamIds(User $user, bool $forEditing = false)
    {
        $scope = $this->planTeams($user);

        return $scope[$forEditing ? 'edit' : 'read'];
    }

    /** The athlete's day follows direct team memberships only, not club-wide grants. */
    public function planMemberTeamIds(User $user)
    {
        return $this->planTeams($user)['member'];
    }

    private function planTeams(User $user): array
    {
        $cache = request()->attributes;
        $key = 'training.plan_teams.'.$user->getKey();
        if ($cache->has($key)) {
            return $cache->get($key);
        }

        // Resolve direct and club-derived rights together. A user's team role is
        // independent from a club grant and does not override an explicit denial.
        $teams = Team::query()->with('club')
            ->leftJoin('team_user', fn ($join) => $join->on('team_user.team_id', 'teams.id')
                ->where('team_user.user_id', $user->id))
            ->leftJoin('club_user', fn ($join) => $join->on('club_user.club_id', 'teams.club_id')
                ->where('club_user.user_id', $user->id))
            ->where(fn ($query) => $query->whereNotNull('team_user.user_id')->orWhereNotNull('club_user.user_id'))
            ->get(['teams.*', 'team_user.user_id as direct_member', 'team_user.role as direct_role', 'club_user.user_id as club_member']);

        $scope = ['member' => collect(), 'read' => collect(), 'edit' => collect()];
        foreach ($teams as $team) {
            $direct = $team->direct_member && (! $team->club
                || ! ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::TRAINING_PLANS_EDIT));
            $grant = $team->club_member && ClubPermissions::allowsForTeam($team, $user, ClubPermissions::TRAINING_PLANS_EDIT);
            if ($direct) {
                $scope['member']->push($team->id);
            }
            if ($direct || $grant) {
                $scope['read']->push($team->id);
            }
            if ($grant || ($direct && in_array($team->direct_role, [
                TeamRoles::COACH, TeamRoles::CLUB_PRESIDENT, 'coach', 'club_president',
            ], true))) {
                $scope['edit']->push($team->id);
            }
        }
        $cache->set($key, $scope);

        return $scope;
    }

    public function canManagePlanScope(User $user, TrainingPlan $plan): bool
    {
        if (! $plan->team_id && ! $plan->club_training_group_id) {
            return true;
        }

        $teams = $this->trainingPlanTeamIds($user, forEditing: true);
        if ($plan->team_id) {
            return $teams->contains($plan->team_id);
        }

        return Team::query()->whereIn('id', $teams)
            ->where('club_training_group_id', $plan->club_training_group_id)->exists();
    }

    public function canReceiveHandover(User $candidate, TrainingPlan $plan): bool
    {
        if (! $this->canManageTrainingPlans($candidate)) {
            return false;
        }
        if ($plan->team_id || $plan->club_training_group_id) {
            return $this->canManagePlanScope($candidate, $plan);
        }

        // Private plans follow the same contact restriction as their original assignment.
        return $this->planTargetType($plan) === 'private'
            && $plan->creator?->friendships()->where('friend_id', $candidate->id)->exists();
    }

    /**
     * Normalize and validate the audience of a training plan.
     *
     * A plan can be personal, shared with selected friends/private clients,
     * or scoped to one club team. Individual team members are only available
     * after a team has been selected.
     */
    public function normalizePlanAudience(User $user, array $data): array
    {
        $userIds = collect($data['user_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        $teamId = filled($data['team_id'] ?? null) ? (int) $data['team_id'] : null;
        $targetType = $data['target_type'] ?? ($teamId ? 'team' : ($userIds->isNotEmpty() ? 'private' : 'self'));
        $teamMode = $data['team_mode'] ?? ($targetType === 'team'
            ? ($userIds->isNotEmpty() ? 'individual' : 'all')
            : null);

        if (! $this->canManageTrainingPlans($user)) {
            if ($targetType !== 'self' || $teamId || $userIds->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'target_type' => 'Sportler können eigene Trainingspläne erstellen. Das Teilen mit Teams oder anderen Personen erfordert eine Trainerrolle.',
                ]);
            }

            return [
                ...$data,
                'target_type' => 'self',
                'team_mode' => null,
                'team_id' => null,
                'user_ids' => [],
            ];
        }

        if (! in_array($targetType, ['self', 'private', 'team'], true)) {
            throw ValidationException::withMessages([
                'target_type' => 'Bitte wähle ein gültiges Plan-Ziel.',
            ]);
        }

        if ($targetType === 'self') {
            if ($teamId || $userIds->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'target_type' => 'Ein persönlicher Plan darf kein Team oder andere Personen enthalten.',
                ]);
            }

            return [
                ...$data,
                'target_type' => 'self',
                'team_mode' => null,
                'team_id' => null,
                'user_ids' => [],
            ];
        }

        if ($targetType === 'private') {
            if ($teamId) {
                throw ValidationException::withMessages([
                    'team_id' => 'Private Pläne dürfen keinem Vereinsteam zugewiesen werden.',
                ]);
            }

            $friendIds = $user->friendships()->pluck('friend_id')->map(fn ($id) => (int) $id);
            $invalidIds = $userIds->diff($friendIds);

            if ($userIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'user_ids' => 'Wähle mindestens einen privaten Kunden oder Freund aus.',
                ]);
            }

            if ($invalidIds->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'user_ids' => 'Private Pläne können nur an bestätigte Freunde oder private Kunden mit Verbindung freigegeben werden.',
                ]);
            }

            return [
                ...$data,
                'target_type' => 'private',
                'team_mode' => null,
                'team_id' => null,
                'user_ids' => $userIds->all(),
            ];
        }

        if (! $teamId || ! in_array($teamMode, ['all', 'individual'], true)) {
            throw ValidationException::withMessages([
                'team_id' => 'Wähle ein Vereinsteam und ob der Plan für das ganze Team oder einzelne Sportler gilt.',
            ]);
        }

        if (! $this->trainingPlanTeamIds($user, forEditing: true)->contains($teamId)) {
            throw ValidationException::withMessages([
                'team_id' => 'Du darfst dieses Vereinsteam nicht für Trainingspläne auswählen.',
            ]);
        }

        $teamMemberIds = Team::query()->findOrFail($teamId)->users()->pluck('users.id')->map(fn ($id) => (int) $id);

        if ($teamMode === 'all') {
            $userIds = collect();
        } elseif ($userIds->isEmpty()) {
            throw ValidationException::withMessages([
                'user_ids' => 'Wähle mindestens einen Sportler aus diesem Team aus.',
            ]);
        } elseif ($userIds->diff($teamMemberIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'user_ids' => 'Es dürfen nur Mitglieder des ausgewählten Teams zugewiesen werden.',
            ]);
        }

        return [
            ...$data,
            'target_type' => 'team',
            'team_mode' => $teamMode,
            'team_id' => $teamId,
            'user_ids' => $userIds->all(),
        ];
    }

    public function planTargetType(TrainingPlan $plan): string
    {
        $targetType = data_get($plan->settings, 'target_type');

        if (in_array($targetType, ['self', 'private', 'team'], true)) {
            return $targetType;
        }

        if ($plan->team_id) {
            return 'team';
        }

        return $plan->relationLoaded('assignments')
            && $plan->assignments->contains(fn ($assignment) => $assignment->user_id !== null)
            ? 'private'
            : 'self';
    }

    private function trainingPlanComparison(TrainingLog $log): ?array
    {
        if (! $log->planItem) {
            return null;
        }

        $planned = [
            'title' => $log->planItem->title,
            'scheduled_at' => $log->planItem->scheduled_at?->toIso8601String(),
            'duration_minutes' => $log->planItem->duration_minutes,
            'distance_meters' => $log->planItem->distance_meters,
            'calories' => $log->planItem->calories,
            'intensity' => $log->planItem->intensity,
            'todos_count' => count($log->planItem->todos ?? []),
            'metrics_count' => count($log->planItem->metrics ?? []),
        ];

        $actual = [
            'title' => $log->title,
            'performed_at' => $log->performed_at?->toIso8601String(),
            'duration_minutes' => $log->duration_minutes,
            'distance_meters' => $log->distance_meters,
            'calories' => $log->calories,
            'intensity' => $log->intensity,
            'entries_count' => $log->relationLoaded('entries') ? $log->entries->count() : null,
        ];

        return [
            'planned' => $planned,
            'actual' => $actual,
            'delta' => [
                'duration_minutes' => $actual['duration_minutes'] !== null && $planned['duration_minutes'] !== null
                    ? (int) $actual['duration_minutes'] - (int) $planned['duration_minutes']
                    : null,
                'distance_meters' => $actual['distance_meters'] !== null && $planned['distance_meters'] !== null
                    ? (int) $actual['distance_meters'] - (int) $planned['distance_meters']
                    : null,
                'calories' => $actual['calories'] !== null && $planned['calories'] !== null
                    ? (int) $actual['calories'] - (int) $planned['calories']
                    : null,
            ],
        ];
    }
}
