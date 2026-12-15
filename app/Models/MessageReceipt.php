<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessageReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'message_id',
        'user_id',
        'delivered_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function scopeVisibleUnreadFor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereHas('message', fn ($messages) => $messages->visibleInChat($userId)
                ->whereHas('conversation', fn ($chats) => $chats->visibleToUser($userId)));
    }

    public function message()
    {
        return $this->belongsTo(Message::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
