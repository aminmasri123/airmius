<?php

namespace App\Services\Training;

use App\Http\Controllers\TrainerCockpitController;
use App\Models\Team;
use App\Models\TrainingLog;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TrainingLogAccessService
{
    /** @var array<int, Collection<int, User>> */
    private array $manageableAthletesCache = [];

    public function canView(User $user, TrainingLog $log): bool
    {
        if ((int) $log->user_id === (int) $user->id) {
            return true;
        }

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        $privacyScope = $log->metrics['privacy_scope'] ?? 'trainer';

        if ((int) $log->created_by === (int) $user->id && $this->managesReport($user, $log)) {
            return true;
        }

        if ($log->status === 'draft' || ! in_array($privacyScope, ['trainer', 'team'], true)) {
            return false;
        }

        if ($privacyScope === 'team') {
            return $log->team_id && ($user->teams()->where('teams.id', $log->team_id)->exists()
                || $this->managedTeamIds($user)->contains((int) $log->team_id));
        }

        return $this->canReviewAssignedPlanLog($user, $log) || $this->managesReport($user, $log);
    }

    public function feedbackRole(User $user, TrainingLog $log): string
    {
        abort_unless($this->canViewProtectedCaseFile($user, $log), 403);

        if ((int) $log->user_id === (int) $user->id) {
            return 'athlete';
        }

        if ((int) $log->trainer_id === (int) $user->id || (int) $log->created_by === (int) $user->id) {
            return 'trainer';
        }

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return 'admin';
        }

        return ($this->canReviewAssignedPlanLog($user, $log) || $this->manageableAthleteIds($user)->contains((int) $log->user_id))
            ? 'trainer'
            : 'team_staff';
    }

    public function canViewProtectedCaseFile(User $user, TrainingLog $log): bool
    {
        if (! $this->canView($user, $log)) {
            return false;
        }

        if ((int) $user->id === (int) $log->user_id) {
            return true;
        }

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        return $this->canReviewAssignedPlanLog($user, $log) || $this->managesReport($user, $log);
    }

    private function managesReport(User $user, TrainingLog $log): bool
    {
        return $this->manageableAthleteIds($user)->contains((int) $log->user_id)
            && (! $log->team_id || $this->managedTeamIds($user)->contains((int) $log->team_id));
    }

    public function visibleQuery(User $user): Builder
    {
        $query = TrainingLog::query();

        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return $query;
        }

        $manageableAthleteIds = $this->manageableAthleteIds($user);
        $managedTeamIds = $this->managedTeamIds($user);
        $teamIds = $user->teams()->pluck('teams.id')->merge($managedTeamIds)->unique();

        return $query->where(function (Builder $visible) use ($user, $teamIds, $manageableAthleteIds, $managedTeamIds) {
            $visible
                ->where('user_id', $user->id)
                ->when($teamIds->isNotEmpty(), fn (Builder $teamVisible) => $teamVisible->orWhere(function (Builder $teamScope) use ($teamIds) {
                    $teamScope
                        ->where('status', '!=', 'draft')
                        ->whereIn('team_id', $teamIds)
                        ->where('metrics->privacy_scope', 'team');
                }))
                ->when($manageableAthleteIds->isNotEmpty(), fn (Builder $managedVisible) => $managedVisible->orWhere(function (Builder $managedScope) use ($manageableAthleteIds, $managedTeamIds, $user) {
                    $managedScope
                        ->whereIn('user_id', $manageableAthleteIds)
                        ->where(fn (Builder $team) => $team->whereNull('team_id')->orWhereIn('team_id', $managedTeamIds))
                        ->where(fn (Builder $privacy) => $privacy->where('created_by', $user->id)
                            ->orWhere(fn (Builder $shared) => $this->trainerScope($shared)));
                }))
                ->orWhere(function (Builder $assigned) use ($user) {
                    $this->trainerScope($this->assignedPlanLogs($assigned, $user));
                });
        });
    }

    private function trainerScope(Builder $query): Builder
    {
        return $query->where('status', '!=', 'draft')
            ->where(fn (Builder $scope) => $scope->whereNull('metrics->privacy_scope')
                ->orWhere('metrics->privacy_scope', 'trainer'));
    }

    public function manageableAthletes(User $user): Collection
    {
        $userId = (int) $user->id;

        if (array_key_exists($userId, $this->manageableAthletesCache)) {
            return $this->manageableAthletesCache[$userId];
        }

        $managedTeamIds = $this->managedTeamIds($user);

        if ($managedTeamIds->isEmpty()) {
            return $this->manageableAthletesCache[$userId] = collect();
        }

        return $this->manageableAthletesCache[$userId] = User::query()
            ->whereKeyNot($user->id)
            ->whereHas('teams', fn ($query) => $query->whereIn('teams.id', $managedTeamIds))
            ->orderBy('name')
            ->get(['id', 'name', 'first_name', 'last_name', 'email']);
    }

    public function manageableAthleteIds(User $user): Collection
    {
        return $this->manageableAthletes($user)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    public function managedTeamIds(User $user): Collection
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return Team::query()->pluck('id');
        }

        $managedTeamIds = $user->teams()
            ->with('club')
            ->wherePivotIn('role', ['Coach', 'coach', 'Trainer', 'trainer', 'ClubPresident', 'club_president', 'Captain', 'captain', 'Admin', 'admin', 'Manager', 'manager'])
            ->get()
            ->filter(fn (Team $team) => ! $team->club
                || ! ClubPermissions::explicitlyDenies(
                    $team->club,
                    $user,
                    ClubPermissions::TRAINER_COCKPIT_VIEW,
                ))
            ->pluck('id');

        $clubIds = $user->clubs()->pluck('clubs.id');

        if ($clubIds->isNotEmpty()) {
            $managedTeamIds = $managedTeamIds->merge(
                Team::query()
                    ->with('club')
                    ->whereIn('club_id', $clubIds)
                    ->get()
                    ->filter(fn (Team $team) => ClubPermissions::allowsForTeam(
                        $team,
                        $user,
                        ClubPermissions::TRAINER_COCKPIT_VIEW,
                    ))
                    ->pluck('id')
            );
        }

        return $managedTeamIds->unique()->values();
    }

    /** A direct assignment grants feedback access only to that plan, never the athlete's other logs. */
    private function assignedPlanLogs(Builder $query, User $user): Builder
    {
        if (! TrainerCockpitController::userCanView($user)) {
            return $query->whereRaw('1 = 0');
        }

        $teamIds = $this->managedTeamIds($user);

        return $query
            ->where(fn (Builder $team) => $team->whereNull('team_id')->orWhereIn('team_id', $teamIds))
            ->whereHas('plan', fn (Builder $plan) => $plan
                ->where('created_by', $user->id)
                ->where(fn (Builder $team) => $team->whereNull('team_id')->orWhereIn('team_id', $teamIds))
                ->whereHas('assignments', fn (Builder $assignment) => $assignment
                    ->whereColumn('training_plan_assignments.user_id', 'training_logs.user_id')));
    }

    private function canReviewAssignedPlanLog(User $user, TrainingLog $log): bool
    {
        return $log->training_plan_id
            && $this->assignedPlanLogs(TrainingLog::query()->whereKey($log->id), $user)->exists();
    }
}
