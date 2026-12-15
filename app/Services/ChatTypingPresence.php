<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class ChatTypingPresence
{
    public static function key(int $conversationId, int $userId): string
    {
        return "chat:typing:{$conversationId}:{$userId}";
    }

    /** Read only current participants, and avoid a cache round trip per member. */
    public static function others(Conversation $conversation, int $viewerId): array
    {
        $members = $conversation->relationLoaded('users')
            ? $conversation->users
            : $conversation->users()->get(['users.id', 'users.name']);
        $others = $members->reject(fn (User $member) => (int) $member->id === $viewerId)
            ->keyBy(fn (User $member) => self::key($conversation->id, $member->id));

        $typing = [];
        foreach ($others->chunk(250) as $batch) {
            $active = Cache::many($batch->keys()->all());
            foreach ($batch as $key => $member) {
                if ($active[$key] ?? false) {
                    $typing[] = $member->only(['id', 'name']);
                }
            }
        }

        return $typing;
    }
}
