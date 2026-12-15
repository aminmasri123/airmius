<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SportMatching extends Model
{
    use HasFactory;

    public const MODES = ['partner', 'team'];
    public const SKILL_LEVELS = ['all', 'beginner', 'recreational', 'advanced', 'competitive'];
    public const STATUSES = ['open', 'matched', 'cancelled'];

    protected $fillable = [
        'user_id', 'sport_id', 'team_id', 'mode', 'title', 'description',
        'city', 'postal_code', 'location_name', 'address', 'country_code', 'latitude', 'longitude', 'radius_km',
        'starts_at', 'ends_at', 'participants_needed', 'team_size', 'own_team_size', 'opponent_size_type',
        'skill_level', 'status',
    ];

    public function scopeForListing(\Illuminate\Database\Eloquent\Builder $query, int $viewer, ?string $status)
    {
        $now = now();
        return $query->whereIn('status', $status ? [$status] : ['open', 'matched'])
            ->where(fn ($visible) => $visible
                ->where(fn ($public) => $public->where('status', 'open')->where('starts_at', '>=', $now))
                ->orWhere(fn ($members) => $members
                    ->where(fn ($time) => $time->where('starts_at', '>=', $now)->orWhere('ends_at', '>', $now))
                    ->where(fn ($access) => $access->where('user_id', $viewer)
                        ->orWhereHas('applications', fn ($applications) => $applications
                            ->where('user_id', $viewer)->where('status', 'accepted')))));
    }

    public function scopeStartingBetween(\Illuminate\Database\Eloquent\Builder $query, array $filters)
    {
        return $query->when($filters['starts_from'] ?? null, fn ($q, $from) => $q->where('starts_at', '>=', Carbon::parse($from)->utc()))
            ->when($filters['starts_before'] ?? null, fn ($q, $until) => $q->where('starts_at', '<', Carbon::parse($until)->utc()));
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function sport() { return $this->belongsTo(Sport::class); }
    public function team() { return $this->belongsTo(Team::class); }
    public function applications() { return $this->hasMany(SportMatchingApplication::class); }
    public function attendances() { return $this->hasMany(SportMatchingAttendance::class); }
    public function dismissals() { return $this->hasMany(SportMatchingDismissal::class); }
}
