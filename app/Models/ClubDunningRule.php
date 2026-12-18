<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubDunningRule extends Model
{
    protected $fillable = [
        'club_id',
        'name',
        'level',
        'days_overdue',
        'grace_days',
        'fee_amount',
        'is_active',
        'message_template',
        'created_by',
    ];

    protected $casts = [
        'level' => 'integer',
        'days_overdue' => 'integer',
        'grace_days' => 'integer',
        'fee_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
