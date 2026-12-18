<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Folder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'club_id',
        'team_id',
        'event_id',
        'name',
        'system_key',
        'is_custom_name',
        'audience',
        'parent_id',
    ];

    protected $casts = [
        'is_custom_name' => 'boolean',
    ];

    public function getNameAttribute(?string $value): string
    {
        $systemKey = $this->attributes['system_key'] ?? null;
        $isCustomName = (bool) ($this->attributes['is_custom_name'] ?? false);

        if (! $isCustomName && filled($systemKey)) {
            $translationKey = 'file_manager.default_folders.'.$systemKey;
            $translated = __($translationKey);

            if (is_string($translated) && $translated !== $translationKey) {
                return $translated;
            }
        }

        return (string) ($value ?? '');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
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

    public function parent()
    {
        return $this->belongsTo(Folder::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Folder::class, 'parent_id');
    }

    public function files()
    {
        return $this->hasMany(File::class);
    }
}
