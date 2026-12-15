<?php

namespace App\Models;

use App\Support\UploadStorage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    use HasFactory;

    // Internal only. Detaching a task file must never turn it into a club file.
    public const TASK_ATTACHMENT = 'club_task';

    public function scopeOutsideClubTasks($query)
    {
        return $query->where(fn ($files) => $files
            ->whereNull('files.audience')
            ->orWhere('files.audience', '!=', self::TASK_ATTACHMENT));
    }

    public function clubTasks()
    {
        return $this->belongsToMany(ClubTask::class, 'club_task_attachments');
    }

    protected $fillable = [
        'club_id', 'team_id', 'event_id', 'user_id', 'folder_id', 'audience',
        'display_name', 'path', 'thumbnail_path', 'type', 'size',
    ];

    protected $appends = ['url', 'thumbnail_url'];

    public function toArray()
    {
        $data = parent::toArray();
        foreach (['path', 'thumbnail_path'] as $attribute) {
            if ($this->$attribute && str_starts_with($this->$attribute, 'private-post-media/')) {
                $data[$attribute] = UploadStorage::url($this->$attribute);
            }
        }

        return $data;
    }

    public function getUrlAttribute(): ?string
    {
        if (UploadStorage::isPrivate($this->path)) {
            return route('auth.files.preview', $this);
        }

        return UploadStorage::url($this->path);
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        if (UploadStorage::isPrivate($this->thumbnail_path)) {
            return route('auth.files.preview', ['file' => $this, 'thumbnail' => 1]);
        }

        return UploadStorage::url($this->thumbnail_path);
    }

    public function getDisplayNameAttribute($value): string
    {
        $name = trim((string) $value);

        if ($name !== '') {
            return $name;
        }

        return basename(str_replace('\\', '/', (string) $this->path)) ?: 'Datei';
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

    public function folder()
    {
        return $this->belongsTo(Folder::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function posts()
    {
        return $this->belongsToMany(Post::class, 'post_attachments');
    }

    public function messages()
    {
        return $this->belongsToMany(Message::class, 'message_attachments');
    }

    public function externalShares()
    {
        return $this->hasMany(FileShare::class);
    }

    public function policyDocuments()
    {
        return $this->hasMany(ClubPolicyDocument::class);
    }
}
