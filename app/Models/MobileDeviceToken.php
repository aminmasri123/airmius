<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MobileDeviceToken extends Model
{
    protected $hidden = ['token', 'token_hash', 'personal_access_token_id'];

    protected $fillable = [
        'personal_access_token_id',
        'user_id',
        'device_id',
        'platform',
        'provider',
        'token',
        'token_hash',
        'device_name',
        'app_version',
        'build_number',
        'locale',
        'timezone',
        'channels',
        'permissions',
        'last_seen_at',
        'disabled_at',
    ];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'permissions' => 'array',
            'last_seen_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    public function scopeActiveForPush(Builder $query): Builder
    {
        // Old installations stay in the inbox only until the app refreshes its registration.
        return $query->whereNull('disabled_at')->whereExists(function ($session) {
            $session->selectRaw('1')->from('personal_access_tokens')
                ->whereColumn('personal_access_tokens.id', 'mobile_device_tokens.personal_access_token_id')
                // Only full app sessions issue and retain registrations, not integration tokens.
                ->whereJsonContains('personal_access_tokens.abilities', '*')
                ->where('tokenable_type', (new User)->getMorphClass())
                ->whereColumn('tokenable_id', 'mobile_device_tokens.user_id')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            if ($minutes = config('sanctum.expiration')) {
                $session->where('personal_access_tokens.created_at', '>', now()->subMinutes((int) $minutes));
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
