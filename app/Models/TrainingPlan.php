<?php

namespace App\Models;

use App\Services\Training\TrainingResourceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrainingPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by',
        'team_id',
        'club_training_group_id',
        'template_source_id',
        'title',
        'description',
        'cadence',
        'period_type',
        'period_index',
        'season_label',
        'is_template',
        'starts_on',
        'ends_on',
        'status',
        'share_permission',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'period_index' => 'integer',
            'is_template' => 'boolean',
            'settings' => 'array',
        ];
    }

    /** Draft assignments reserve recipients; they do not release the plan. */
    public function scopeReleasedTo(Builder $query, User $user): Builder
    {
        $access = app(TrainingResourceService::class);
        $editable = $access->trainingPlanTeamIds($user, forEditing: true);
        $readable = $access->trainingPlanTeamIds($user);

        // Authorship alone must not retain a team's drafts after a change of staff.
        // Other recipients still require their normal assignment checks in the caller.
        return $query->where(fn (Builder $visibility) => $visibility
            ->where(fn (Builder $author) => $author
                ->where('training_plans.created_by', $user->id)
                ->where(fn (Builder $scope) => $scope
                    ->where(fn (Builder $personal) => $personal->whereNull('team_id')->whereNull('club_training_group_id'))
                    ->orWhereIn('team_id', $editable)
                    ->orWhere(fn (Builder $group) => $group->whereNull('team_id')->whereIn('club_training_group_id',
                        Team::query()->select('club_training_group_id')->whereKey($editable)))))
            ->orWhere(fn (Builder $released) => $released
                ->whereIn('training_plans.status', ['published', 'active'])
                ->where(fn (Builder $audience) => $audience
                    ->where('training_plans.created_by', '!=', $user->id)
                    ->orWhereNull('training_plans.created_by')
                    ->orWhereHas('assignments', fn (Builder $assignment) => $assignment->where('user_id', $user->id))
                    ->orWhere(fn (Builder $team) => $team->whereIn('team_id', $readable)
                        ->where(fn (Builder $mode) => $mode->whereNull('settings->team_mode')->orWhere('settings->team_mode', '!=', 'individual')))
                    ->orWhere(fn (Builder $group) => $group->whereNull('team_id')->whereIn('club_training_group_id',
                        Team::query()->select('club_training_group_id')->whereKey($readable))))));
    }

    public function isReleasedTo(User $user): bool
    {
        if ((int) $this->created_by !== (int) $user->id) {
            return in_array($this->status, ['published', 'active'], true);
        }

        return app(TrainingResourceService::class)->canManagePlanScope($user, $this)
            || (in_array($this->status, ['published', 'active'], true)
                && self::query()->whereKey($this->getKey())->releasedTo($user)->exists());
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function trainingGroup()
    {
        return $this->belongsTo(ClubTrainingGroup::class, 'club_training_group_id');
    }

    public function templateSource()
    {
        return $this->belongsTo(self::class, 'template_source_id');
    }

    public function items()
    {
        return $this->hasMany(TrainingPlanItem::class)->orderBy('scheduled_at')->orderBy('sort_order');
    }

    public function assignments()
    {
        // Older individual plans may also have an unintended whole-team row.
        // Apply the same restriction to direct reads, eager loading and whereHas.
        return $this->hasMany(TrainingPlanAssignment::class)
            ->where(fn (Builder $assignment) => $assignment
                ->whereNull('training_plan_assignments.team_id')
                ->orWhereDoesntHave('plan', fn (Builder $plan) => $plan
                    ->where('settings->team_mode', 'individual')));
    }

    public function clearAssignmentsForReplacement(): void
    {
        // Replace the entire stored audience, including any ignored legacy rows.
        $this->hasMany(TrainingPlanAssignment::class)->delete();
        $this->unsetRelation('assignments');
    }

    public function handovers()
    {
        return $this->hasMany(TrainingPlanHandover::class)->latest('starts_at')->latest();
    }

    public function historyEntries()
    {
        return $this->hasMany(TrainingPlanHistoryEntry::class)->latest();
    }
}
