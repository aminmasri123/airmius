<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ride extends Model
{
    use HasFactory;

    public const VISIBILITIES = ['public', 'friends', 'club', 'team'];

    public const MEMBER_STATUS_ACCEPTED = 'accepted';

    public const MEMBER_STATUS_REQUESTED = 'requested';

    public const MEMBER_STATUS_REJECTED = 'rejected';

    public const ACTIVE_STATUSES = [self::MEMBER_STATUS_REQUESTED, self::MEMBER_STATUS_ACCEPTED];

    public const MEMBER_STATUS_PENDING = self::MEMBER_STATUS_REQUESTED;

    public const MEMBER_STATUS_CONFIRMED = self::MEMBER_STATUS_ACCEPTED;

    protected $fillable = [
        'cost_mode', 'cost_amount_minor', 'cost_currency', 'price_version',
        'club_id',
        'team_id',
        'event_id',
        'driver_id',
        'visibility',
        'from',
        'to',
        'pickup_area_latitude',
        'pickup_area_longitude',
        'destination_area_latitude',
        'destination_area_longitude',
        'destination_street',
        'destination_house_number',
        'destination_postal_code',
        'destination_city',
        'destination_country',
        'pickup_name',
        'pickup_street',
        'pickup_house_number',
        'pickup_postal_code',
        'pickup_city',
        'pickup_country',
        'pickup_note',
        'departure_time',
        'seats',
        'contact_details',
    ];

    protected function casts(): array
    {
        return [
            'price_version' => 'integer',
            'cost_amount_minor' => 'integer',
            'departure_time' => 'datetime',
        ];
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'ride_users')
            ->withPivot(['status', 'message', 'responded_at', 'agreed_cost_mode', 'agreed_cost_amount_minor', 'agreed_cost_currency', 'agreed_price_version', 'price_confirmation_required'])
            ->withTimestamps();
    }

    public function acceptedUsers()
    {
        return $this->users()->wherePivot('status', self::MEMBER_STATUS_ACCEPTED);
    }

    public function activeUsers()
    {
        return $this->users()->wherePivotIn('status', self::ACTIVE_STATUSES);
    }

    public static function detailsFor(User $viewer): array
    {
        return [
            'driver:id,name',
            'users' => fn ($users) => $users->select(['users.id', 'users.name'])->wherePivotIn('status', self::ACTIVE_STATUSES),
            'club:id,name',
            'team:id,name',
            'event' => fn ($event) => $event->visibleTo($viewer)->select(['id', 'title', 'start_time', 'club_id', 'team_id']),
        ];
    }

    public function pendingUsers()
    {
        return $this->users()->wherePivot('status', self::MEMBER_STATUS_REQUESTED);
    }
}
