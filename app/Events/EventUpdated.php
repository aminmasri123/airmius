<?php

namespace App\Events;

use App\Models\Event;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EventUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Event $event,
        public string $action,
    ) {
        $this->event->loadMissing('team');
    }

    public function broadcastOn(): array
    {
        $channels = [];

        if ($this->event->team_id) {
            $channels[] = new PrivateChannel('events.team.'.$this->event->team_id);
        }

        if ($this->event->resolvedClub()) {
            $channels[] = new PrivateChannel('events.club.'.$this->event->resolvedClub()->id);
        }

        if ($this->event->visibility === 'public') {
            $channels[] = new Channel('events.public');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'event.updated';
    }

    public function broadcastWith(): array
    {
        // Existing subscribers only need a signal to reload their own authorized calendar.
        return [];
    }
}
