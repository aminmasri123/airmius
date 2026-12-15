<?php

namespace App\Events;

use App\Models\Conversation;
use App\Support\ChatBroadcastAudience;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatConversationUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Conversation $conversation,
        public string $action,
        public array $userIds = [],
    ) {}

    public function broadcastOn(): array
    {
        $ids = ChatBroadcastAudience::memberIds($this->conversation->id);
        // Invitees and removed members need to refresh their own inbox too.
        $ids = array_merge($ids, $this->userIds);

        return array_map(
            static fn ($id) => new PrivateChannel('chat.user.'.$id),
            array_values(array_unique(array_filter($ids))),
        );
    }

    public function broadcastAs(): string
    {
        return 'chat.conversation.updated';
    }

    public function broadcastWith(): array
    {
        // No conversation metadata for recipients outside the active chat.
        return [];
    }
}
