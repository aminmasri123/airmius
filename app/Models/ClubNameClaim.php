<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubNameClaim extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_REJECTED = 'rejected';

    public const OPEN_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_REVIEW,
    ];

    public const ALL_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_REVIEW,
        self::STATUS_RESOLVED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'claimed_name',
        'normalized_name',
        'existing_club_id',
        'requester_id',
        'status',
        'reason',
        'registry_authority',
        'registry_number',
        'official_club_number',
        'website_url',
        'contact_email',
        'contact_phone',
        'proof_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_size',
        'admin_note',
        'decision_reason',
        'reviewed_by',
        'reviewed_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'proof_size' => 'integer',
            'reviewed_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function existingClub(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'existing_club_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
