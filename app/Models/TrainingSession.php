<?php

namespace App\Models;

use App\Support\ClubPermissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrainingSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'created_by',
        'club_id',
        'team_id',
        'title',
        'description',
        'goals',
        'phases',
        'exercises',
        'materials',
        'duration_minutes',
        'status',
        'revision',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'goals' => 'array',
            'phases' => 'array',
            'exercises' => 'array',
            'materials' => 'array',
            'revision' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVisibleTo(User $user): bool
    {
        if ($this->team_id) {
            return $this->team && self::canViewTeamSessions($this->team, $user);
        }

        return $this->club_id
            ? $this->club && ClubPermissions::allows($this->club, $user, ClubPermissions::TRAINING_SESSIONS_VIEW)
            : (int) $this->created_by === (int) $user->id;
    }

    public static function canViewTeamSessions(Team $team, User $user): bool
    {
        return $team->club && (ClubPermissions::allows($team->club, $user, ClubPermissions::TRAINING_SESSIONS_VIEW)
            || ClubPermissions::allowsForTeam($team, $user, ClubPermissions::TRAINING_SESSIONS_VIEW)
            || (! ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::TRAINING_SESSIONS_VIEW)
                && $team->users()->whereKey($user->id)->exists()));
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function versions()
    {
        return $this->hasMany(TrainingSessionVersion::class)->orderByDesc('revision');
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }
}
