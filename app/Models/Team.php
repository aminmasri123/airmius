<?php

namespace App\Models;

use App\Models\Concerns\CleansClubMetadata;
use App\Support\Roles;
use App\Support\TeamRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    use CleansClubMetadata;
    use HasFactory;

    public const VISIBILITY_CLUB = 'club';

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITIES = [
        self::VISIBILITY_CLUB,
        self::VISIBILITY_PUBLIC,
    ];

    public const JOIN_MODE_INHERIT_CLUB = 'inherit_club';

    public const JOIN_MODE_APPROVAL_REQUIRED = Club::TEAM_JOIN_MODE_APPROVAL_REQUIRED;

    public const JOIN_MODE_DIRECT_JOIN = Club::TEAM_JOIN_MODE_DIRECT_JOIN;

    public const JOIN_MODES = [
        self::JOIN_MODE_INHERIT_CLUB,
        self::JOIN_MODE_APPROVAL_REQUIRED,
        self::JOIN_MODE_DIRECT_JOIN,
    ];

    protected $fillable = [
        'name', 'club_id', 'sport_year_period_id', 'sport_type', 'description', 'visibility', 'join_mode', 'logo', 'cover_image',
        'club_department_id', 'club_location_id', 'club_training_group_id',
        'birth_year_from', 'birth_year_to', 'performance_level', 'capacity',
        'waitlist_enabled', 'valid_from', 'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'waitlist_enabled' => 'boolean',
            'valid_from' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
        ];
    }

    public const ROLES = TeamRoles::TEAM_ASSIGNABLE_ROLES;

    public function clubMetadataSubjectType(): string
    {
        return 'team';
    }

    public function isPublic(): bool
    {
        return $this->visibility === self::VISIBILITY_PUBLIC;
    }

    public function effectiveJoinMode(): string
    {
        $teamMode = $this->join_mode ?: self::JOIN_MODE_INHERIT_CLUB;

        if ($teamMode !== self::JOIN_MODE_INHERIT_CLUB) {
            return $teamMode;
        }

        return $this->club?->team_join_mode ?: Club::TEAM_JOIN_MODE_APPROVAL_REQUIRED;
    }

    public function allowsDirectJoin(): bool
    {
        return $this->effectiveJoinMode() === self::JOIN_MODE_DIRECT_JOIN;
    }

    public function hasInternalAccess(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::query()->visibleTo($user)->whereKey($this->id)->exists();
    }

    // The club_user row remains after termination for financial history.
    // It must not grant access to the current roster.
    public static function restrictWorkspaceClubs(Builder $query, User $user): Builder
    {
        return $query->where(function ($clubs) use ($user) {
            $clubs->where('owner_id', $user->id)
                ->orWhereDoesntHave('users', fn ($members) => $members
                    ->where('users.id', $user->id)->where('club_user.membership_status', 'former'));
        });
    }

    public function scopeVisibleTo($query, $user)
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return $query;
        }

        return $query->whereHas('club', fn ($club) => self::restrictWorkspaceClubs($club, $user))
            ->where(function ($query) use ($user) {
                $query->whereHas('users', fn ($members) => $members->where('users.id', $user->id))
                    ->orWhereHas('club', fn ($club) => $club->where('owner_id', $user->id))
                    ->orWhereHas('club.users', fn ($members) => $members->where('users.id', $user->id));
            });
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function sportYearPeriod()
    {
        return $this->belongsTo(ClubYearPeriod::class, 'sport_year_period_id');
    }

    public function department()
    {
        return $this->belongsTo(ClubDepartment::class, 'club_department_id');
    }

    public function location()
    {
        return $this->belongsTo(ClubLocation::class, 'club_location_id');
    }

    public function trainingGroup()
    {
        return $this->belongsTo(ClubTrainingGroup::class, 'club_training_group_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot(['role', 'roles'])->withTimestamps();
    }

    public function externalMembers()
    {
        return $this->belongsToMany(ClubExternalMember::class, 'club_external_member_team')
            ->withPivot(['role', 'roles'])
            ->withTimestamps();
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function competitions()
    {
        return $this->hasMany(Competition::class);
    }

    public function trainingPlans()
    {
        return $this->hasMany(TrainingPlan::class);
    }

    public function files()
    {
        return $this->hasMany(File::class);
    }

    public function folders()
    {
        return $this->hasMany(Folder::class);
    }

    public function hasBlockingDependencies(): bool
    {
        return array_sum($this->blockingDependencySummary()) > 0;
    }

    /**
     * @return array<string, int>
     */
    public function blockingDependencySummary(): array
    {
        return array_filter([
            'inventory_items' => $this->inventoryItems()->count(),
            'events' => $this->events()->count(),
            'competitions' => $this->competitions()->count(),
            'training_plans' => $this->trainingPlans()->count(),
            'files' => $this->files()->count(),
            'folders' => $this->folders()->count(),
            'fees' => $this->fees()->count(),
            'pending_transfers' => $this->sourceTransferRequests()->where('status', 'pending')->count()
                + $this->targetTransferRequests()->where('status', 'pending')->count(),
        ], static fn (int $count): bool => $count > 0);
    }

    public function inventoryItems()
    {
        return $this->hasMany(ClubInventoryItem::class);
    }

    public function invitations()
    {
        return $this->hasMany(TeamInvitation::class);
    }

    public function joinRequests()
    {
        return $this->hasMany(TeamJoinRequest::class);
    }

    public function targetTransferRequests()
    {
        return $this->hasMany(TeamTransferRequest::class, 'target_team_id');
    }

    public function sourceTransferRequests()
    {
        return $this->hasMany(TeamTransferRequest::class, 'source_team_id');
    }

    public function penaltyRules()
    {
        return $this->hasMany(TeamPenaltyRule::class);
    }

    public function fees()
    {
        return $this->hasMany(TeamFee::class);
    }
}
