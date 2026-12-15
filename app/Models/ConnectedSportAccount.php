<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConnectedSportAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'provider',
        'provider_user_id',
        'display_name',
        'status',
        'scopes',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'last_synced_at',
        'sync_summary',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'sync_summary' => 'array',
        ];
    }

    /** Existing rows may contain raw provider error bodies from an older synchronization. */
    public function publicSyncSummary(): array
    {
        $summary = $this->sync_summary ?? [];
        $reason = $summary['sync_error'] ?? null;
        if ($this->status === 'error' || $reason === 'reconnect') {
            $reason = 'reconnect';
        } elseif ($reason === 'temporary' || array_intersect(['strava_error', 'google_error', 'strava_status', 'google_status'], array_keys($summary))) {
            $reason = 'temporary';
        }
        if (in_array($reason, ['temporary', 'reconnect'], true)) {
            return ['sync_error' => $reason, 'message' => __('sport_integrations.summary.'.$reason)];
        }

        return array_intersect_key($summary, array_flip([
            'message', 'imported', 'bucket_count', 'from', 'to', 'created_track', 'contract',
        ]));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function activities()
    {
        return $this->hasMany(ConnectedSportActivity::class);
    }
}
