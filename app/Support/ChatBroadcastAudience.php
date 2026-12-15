<?php

namespace App\Support;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\DB;

final class ChatBroadcastAudience
{
    /** Resolve at delivery time. An authenticated socket may outlive its membership. */
    public static function memberIds(int $conversationId): array
    {
        return DB::table('conversation_users')
            ->where('conversation_id', $conversationId)
            ->pluck('user_id')
            ->all();
    }

    /** @return list<PrivateChannel> */
    public static function channels(int $conversationId): array
    {
        return array_map(
            static fn ($id) => new PrivateChannel("chat.conversation.{$conversationId}.user.{$id}"),
            self::memberIds($conversationId),
        );
    }
}
