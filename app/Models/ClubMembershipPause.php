<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubMembershipPause extends Model
{
    protected $fillable = [
        'club_id',
        'user_id',
        'club_external_member_id',
        'membership_request_id',
        'paused_from',
        'paused_until',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'paused_from' => 'date',
        'paused_until' => 'date',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function externalMember(): BelongsTo
    {
        return $this->belongsTo(ClubExternalMember::class, 'club_external_member_id');
    }
}
