<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewerId = (int) $request->user()?->id;
        $membership = $this->pivot ?? ($this->relationLoaded('users')
            ? $this->users->firstWhere('id', $viewerId)?->pivot : null);
        $viewerRole = (int) $this->owner_id === $viewerId && $viewerId > 0
            ? Conversation::ROLE_OWNER
            : ($this->relationLoaded('users')
                ? $this->users->firstWhere('id', $viewerId)?->pivot?->role
                : $this->resource->roleFor($viewerId));
        $isOwner = $viewerRole === Conversation::ROLE_OWNER;
        $canManage = $isOwner || $viewerRole === Conversation::ROLE_MODERATOR;
        $canPost = $this->type === 'group'
            ? $this->posting_policy !== Conversation::POSTING_MANAGEMENT || $canManage
            : $this->resource->canSendMessages($viewerId);
        $directDetail = $this->type === 'direct' && $request->route('conversation')
            && $request->user() && $this->resource->relationLoaded('users');
        $peer = $directDetail ? $this->users->first(fn ($user) => (int) $user->id !== $viewerId) : null;

        return [
            'id' => $this->id,
            'request_status' => $this->request_status ?? 'accepted',
            'request_sender_id' => $this->request_sender_id,
            'can_respond_to_request' => $this->type === 'direct' && $this->request_status === 'pending'
                && (int) $this->request_sender_id !== $viewerId,
            'can_send_messages' => $canPost
                && (! $directDetail || $peer?->allowsDirectMessagesFrom($request->user())),
            'club_id' => $this->club_id,
            'team_id' => $this->team_id,
            'owner_id' => $this->owner_id,
            'type' => $this->type,
            'name' => $this->name,
            'description' => $this->description,
            'posting_policy' => $this->posting_policy ?? 'all',
            'scheduled_at' => $this->scheduled_at?->toJSON(),
            'owner' => new ChatUserResource($this->whenLoaded('owner')),
            'team' => $this->whenLoaded('team', fn () => $this->team->only(['id', 'club_id', 'name'])),
            'users' => ChatUserResource::collection($this->whenLoaded('users')),
            'viewer_role' => $this->when(
                $request->user() && $this->type === 'group',
                fn () => $viewerRole,
            ),
            'permissions' => $this->when(
                $request->user() && $this->type === 'group',
                fn () => [
                    'can_edit_group' => $isOwner,
                    'can_manage_members' => $canManage,
                    'can_manage_roles' => $isOwner,
                    'can_delete_group' => $isOwner,
                    'can_send_messages' => $canPost,
                ],
            ),
            'direct_peer_has_blocked' => $this->when(
                $directDetail,
                fn () => (bool) $request->user()->hasBlocked($peer),
            ),
            'messages_count' => $this->whenCounted('messages'),
            'unread_messages_count' => $this->when(isset($this->unread_messages_count), $this->unread_messages_count),
            'latest_message' => $this->when(
                $this->resource->relationLoaded('latestVisibleMessage'),
                fn () => $this->latestVisibleMessage
                    ? new MessageResource($this->latestVisibleMessage)
                    : null,
            ),
            'joined_at' => $this->pivot?->joined_at,
            'muted_until' => $membership?->muted_until,
            'mute_sort_at' => $membership?->mute_sort_at,
            'cleared_at' => $this->pivot?->cleared_at,
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
        ];
    }
}
