<?php

namespace App\Models;

use App\Services\ClubYearPeriodResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ClubTask extends Model
{
    public static function supportsSportYears(): bool
    {
        return Schema::hasColumn('club_tasks', 'sport_year_period_id');
    }

    protected static function booted(): void
    {
        // Keep the original reporting period even when the due date is moved later.
        static::creating(function (ClubTask $task) {
            if (! self::supportsSportYears()) {
                return;
            }
            $task->sport_year_period_id = app(ClubYearPeriodResolver::class)->idFor(
                (int) $task->club_id,
                'sport',
                $task->due_at ?? $task->start_at,
            );
        });
    }

    protected $fillable = [
        'club_id',
        'team_id',
        'created_by',
        'assigned_to',
        'assignment_status',
        'assignment_mode',
        'title',
        'description',
        'status',
        'priority',
        'visibility',
        'start_at',
        'due_at',
        'due_time',
        'participant_ids',
        'participant_progress',
        'checklist',
        'attachment_links',
        'activity_log',
        'completed_at',
    ];

    protected $casts = [
        'start_at' => 'date:Y-m-d',
        'due_at' => 'date:Y-m-d',
        'assignment_status' => 'array',
        'participant_ids' => 'array',
        'participant_progress' => 'array',
        'checklist' => 'array',
        'attachment_links' => 'array',
        'activity_log' => 'array',
        'completed_at' => 'datetime',
    ];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function comments()
    {
        return $this->hasMany(ClubTaskComment::class);
    }

    /** Filter a club's tasks after authorizing access to that club. */
    public function scopeVisibleInClub(Builder $query, User $viewer, bool $managesClub, $teamIds): Builder
    {
        return $query->where(function (Builder $visible) use ($viewer, $managesClub, $teamIds) {
            $visible->where('visibility', 'club')
                ->orWhere('created_by', $viewer->id)
                ->orWhere('assigned_to', $viewer->id)
                ->orWhereJsonContains('participant_ids', $viewer->id)
                ->orWhere(function (Builder $teams) use ($managesClub, $teamIds) {
                    $teams->where('visibility', 'team');
                    if (! $managesClub) {
                        $teams->whereIn('team_id', $teamIds);
                    }
                });
        });
    }

    /** Call only after checking membership of the task's club. */
    public function visibleToMember(User $user, bool $managesClub): bool
    {
        if ((int) $this->created_by === (int) $user->id
            || (int) $this->assigned_to === (int) $user->id
            || in_array((int) $user->id, array_map('intval', $this->participant_ids ?? []), true)) {
            return true;
        }

        return match ($this->visibility) {
            'club' => true,
            'team' => $managesClub || ($this->team_id && $this->team()
                ->where('club_id', $this->club_id)
                ->whereHas('users', fn ($query) => $query->where('users.id', $user->id))
                ->exists()),
            default => false,
        };
    }

    public function attachments()
    {
        return $this->belongsToMany(File::class, 'club_task_attachments')
            ->withPivot('uploaded_by')
            ->withTimestamps();
    }
}
