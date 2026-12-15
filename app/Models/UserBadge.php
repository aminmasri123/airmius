<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserBadge extends Model
{
    protected $fillable = [
        'user_id',
        'badge_id',
        'awardable_type',
        'awardable_id',
        'reason',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /** Keep the original API keys and resolve their labels in the viewer's locale. */
    public function displayLabels(): array
    {
        $labels = __('awards');
        $reason = $this->reason ?: $this->badge?->trigger;
        $type = $this->badge?->actor_type;

        return [
            'reason_label' => $labels[$reason] ?? $reason,
            'actor_label' => $labels[$type] ?? $type,
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function badge()
    {
        return $this->belongsTo(Badge::class);
    }

    public function awardable()
    {
        return $this->morphTo();
    }
}
