<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = ['moderation_status','conversation_id','sender_id','message', 'kind', 'metadata', 'status', 'read_at', 'scheduled_at'];
    protected $appends = ['delivery_status'];

    protected $casts = [
        'metadata' => 'array',
        'read_at' => 'datetime',
        'scheduled_at' => 'datetime',
    ];

    public function scopeVisibleInChat(Builder $query, int $userId): Builder
    {
        return $query->visibleSinceGroupJoin($userId)
            ->where('messages.status', '!=', 'scheduled')
            ->where('messages.moderation_status', '!=', 'removed')
            ->whereDoesntHave('hides', fn ($hides) => $hides->where('user_id', $userId));
    }

    public function scopeUnreadInChat(Builder $query, int $userId): Builder
    {
        return $query->visibleInChat($userId)
            ->whereHas('receipts', fn ($query) => $query->where('user_id', $userId)->whereNull('read_at'));
    }

    public function scopeVisibleSinceGroupJoin(Builder $query, int $userId): Builder
    {
        return $query->whereExists(function ($membership) use ($userId) {
            $membership->selectRaw('1')
                ->from('conversation_users as history_membership')
                ->join('conversations as history_conversation', 'history_conversation.id', '=', 'history_membership.conversation_id')
                ->whereColumn('history_membership.conversation_id', 'messages.conversation_id')
                ->where('history_membership.user_id', $userId)
                ->where(function ($visible) {
                    $visible->where('history_conversation.type', '!=', 'group')
                        ->orWhereNull('history_membership.joined_at')
                        ->orWhereColumn('messages.created_at', '>=', 'history_membership.joined_at');
                })
                ->where(function ($visible) {
                    $visible->whereNull('history_membership.cleared_message_id')
                        ->orWhereColumn('messages.id', '>', 'history_membership.cleared_message_id');
                });
        });
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receipts()
    {
        return $this->hasMany(MessageReceipt::class);
    }

    public function attachments()
    {
        return $this->hasMany(MessageAttachment::class);
    }

    public function files()
    {
        return $this->belongsToMany(File::class, 'message_attachments');
    }

    public function reactions()
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function hides()
    {
        return $this->hasMany(MessageHide::class);
    }

    public function moderationFlags()
    {
        return $this->morphMany(ModerationFlag::class, 'flaggable');
    }

    public function reports()
    {
        return $this->morphMany(ContentReport::class, 'reportable');
    }

    public function getDeliveryStatusAttribute(): string
    {
        if ($this->sender_id !== auth()->id()) {
            return '';
        }

        if (!$this->relationLoaded('receipts') || $this->receipts->isEmpty()) {
            return 'sent';
        }

        if ($this->receipts->every(fn ($receipt) => $receipt->read_at !== null)) {
            return 'read';
        }

        if ($this->receipts->every(fn ($receipt) => $receipt->delivered_at !== null)) {
            return 'delivered';
        }

        return 'sent';
    }

    public function markAsRead()
    {
        if ($this->status !== 'read') {
            $this->update([
                'status' => 'read',
                'read_at' => now(),
            ]);
        }
    }
}
