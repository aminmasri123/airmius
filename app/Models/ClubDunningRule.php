<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubDunningRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'club_id',
        'version',
        'name',
        'stages',
        'exceptions',
        'channel_requirements',
        'level',
        'days_overdue',
        'grace_days',
        'fee_amount',
        'is_active',
        'message_template',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'stages' => 'array',
            'exceptions' => 'array',
            'channel_requirements' => 'array',
            'level' => 'integer',
            'days_overdue' => 'integer',
            'grace_days' => 'integer',
            'fee_amount' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
