<?php

namespace App\Http\Resources\Api\V1;

use App\Support\Performance\ResourceReadCache;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Chat identity only. Account settings and other members' preferences stay private. */
class ChatUserResource extends JsonResource
{
    public const COLUMNS = 'id,name,profile_photo_path,updated_at';

    public function toArray(Request $request): array
    {
        $identity = ResourceReadCache::remember('chat-user:'.$this->id, fn () => [
            'id' => $this->id,
            'name' => $this->name,
            'profile_photo_url' => $this->profile_photo_url,
            'profile_photo_thumb' => $this->profile_photo_thumb,
        ]);

        // The same person can have different roles in two chats in the same response.
        if ($this->relationLoaded('pivot')) {
            $identity['conversation_role'] = $this->pivot?->role;
            $identity['team_role'] = $this->pivot?->role;
        }

        return $identity;
    }
}
