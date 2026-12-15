<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\Message;
use App\Support\ChatBroadcastAudience;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageReceiptsUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public Conversation $conversation, public array $messageIds) {}

    public function broadcastOn(): array
    {
        return ChatBroadcastAudience::channels($this->conversation->id);
    }

    public function broadcastAs(): string
    {
        return 'message.receipts.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'messages' => Message::query()
                ->where('conversation_id', $this->conversation->id)
                ->whereIn('id', $this->messageIds)
                ->with('receipts:id,message_id,user_id,delivered_at,read_at')
                ->get()
                ->map(fn (Message $message) => [
                    'id' => $message->id,
                    'receipts' => $message->receipts,
                ])
                ->values(),
        ];
    }
}
