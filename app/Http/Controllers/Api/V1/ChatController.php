<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\ChatTyping;
use App\Events\MessageDeleted;
use App\Events\MessageReactionUpdated;
use App\Events\MessageReceiptsUpdated;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ConversationController as WebConversationController;
use App\Http\Resources\Api\V1\ChatUserResource;
use App\Http\Resources\Api\V1\ConversationResource;
use App\Http\Resources\Api\V1\MessageResource;
use App\Models\Conversation;
use App\Models\ConversationInvitation;
use App\Models\Message;
use App\Models\MessageHide;
use App\Models\MessageReaction;
use App\Models\MessageReceipt;
use App\Models\Team;
use App\Models\User;
use App\Services\ChatLatestMessageLoader;
use App\Services\ChatService;
use App\Services\ChatTypingPresence;
use App\Services\ModerationService;
use App\Support\AppNotification;
use App\Support\GuardianConsentState;
use App\Support\Performance\ResourceReadCache;
use App\Support\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    private const MESSAGE_RELATIONS = [
        'sender:'.ChatUserResource::COLUMNS, 'receipts', 'attachments.file', 'reactions.user:'.ChatUserResource::COLUMNS,
    ];

    public function __construct(
        private readonly ChatService $chatService,
        private readonly ModerationService $moderation,
        private readonly ChatLatestMessageLoader $latestMessageLoader,
    ) {}

    public function index(Request $request)
    {
        $this->authorizeGuardianConsent($request);

        $request->validate([
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'inbox_filter' => ['sometimes', 'in:all,requests,unread,direct,team,group,event'],
        ]);

        $userId = $request->user()->id;
        $filter = $request->query('inbox_filter');
        $unread = fn ($messages) => $messages->unreadInChat($userId);
        $lastVisible = Message::query()
            ->selectRaw('MAX(messages.created_at)')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->visibleInChat($userId)
            ->toBase();
        $conversationsQuery = $request->user()
            ->conversations()
            ->visibleToUser($userId)
            ->with(['users:'.ChatUserResource::COLUMNS, 'team:id,name,club_id', 'owner:'.ChatUserResource::COLUMNS])
            ->withCount([
                'messages' => fn ($query) => $query->visibleInChat($userId),
                'messages as unread_messages_count' => $unread,
            ])
            ->orderByRaw(
                'CASE WHEN conversation_users.muted_until > ? AND conversation_users.mute_sort_at IS NOT NULL '
                .'THEN conversation_users.mute_sort_at ELSE COALESCE(('.$lastVisible->toSql().'), conversations.created_at) END DESC',
                [now(), ...$lastVisible->getBindings()]
            )
            ->orderByDesc('conversations.id');

        if ($filter !== null) {
            $conversationsQuery->where('request_status', $filter === 'requests' ? '!=' : '=', 'accepted');
            if ($filter === 'unread') {
                $conversationsQuery->whereHas('messages', $unread);
            } elseif (in_array($filter, ['direct', 'team', 'group', 'event'], true)) {
                $conversationsQuery->where('conversations.type', $filter);
            }
        } elseif ($request->has('requests')) {
            $conversationsQuery->where('request_status', $request->boolean('requests') ? '!=' : '=', 'accepted');
        }
        if ($request->filled('team_id')) {
            $conversationsQuery->where(
                'conversations.team_id',
                (int) $request->input('team_id'),
            );
        }

        $conversations = $conversationsQuery->paginate($this->perPage($request));
        $this->latestMessageLoader->attach(
            $conversations->getCollection(),
            (int) $request->user()->id,
            self::MESSAGE_RELATIONS,
        );

        return ResourceReadCache::render(
            $request,
            fn () => ConversationResource::collection($conversations)->additional([
                'meta' => [
                    ...($filter !== null
                        ? $this->inboxCounts($request, $unread)
                        : ['request_count' => $request->user()->conversations()->visibleToUser($userId)->where('request_status', 'pending')->count()]),
                    'unread_count' => MessageReceipt::visibleUnreadFor($userId)->count(),
                ],
            ])->toResponse($request),
        );
    }

    private function inboxCounts(Request $request, \Closure $unread): array
    {
        // Count conversations for the tabs, independently of message totals and pagination.
        $visible = Conversation::query()->visibleToUser($request->user()->id)
            ->when($request->filled('team_id'), fn ($query) => $query->where('team_id', $request->integer('team_id')))
            ->select(['type', 'request_status'])
            ->withExists(['messages as has_unread' => $unread]);
        $groups = DB::query()->fromSub($visible, 'inbox')
            ->select(['type', 'request_status'])
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN has_unread THEN 1 ELSE 0 END) as unread')
            ->groupBy('type', 'request_status')->get();
        $counts = array_fill_keys(['all', 'requests', 'unread', 'direct', 'group', 'team', 'event'], 0);
        $pending = 0;
        foreach ($groups as $group) {
            if ($group->request_status !== 'accepted') {
                $counts['requests'] += (int) $group->total;
                if ($group->request_status === 'pending') {
                    $pending += (int) $group->total;
                }
                continue;
            }
            $counts['all'] += (int) $group->total;
            $counts[$group->type] += (int) $group->total;
            $counts['unread'] += (int) $group->unread;
        }

        return ['request_count' => $pending, 'filter_counts' => $counts];
    }

    public function invitations(Request $request)
    {
        $invitations = ConversationInvitation::query()
            ->where('recipient_id', $request->user()->id)
            ->where('status', 'pending')
            ->with([
                'inviter:id,name',
                'conversation' => fn ($query) => $query->withCount('users'),
            ])
            ->latest('id')
            ->get()
            ->map(fn (ConversationInvitation $invitation) => [
                'id' => $invitation->id,
                'status' => $invitation->status,
                'created_at' => optional($invitation->created_at)->toIso8601String(),
                'inviter' => $invitation->inviter ? [
                    'id' => $invitation->inviter->id,
                    'name' => $invitation->inviter->name,
                ] : null,
                'conversation' => $invitation->conversation ? [
                    'id' => $invitation->conversation->id,
                    'name' => $invitation->conversation->name,
                    'description' => $invitation->conversation->description,
                    'members_count' => $invitation->conversation->users_count,
                ] : null,
            ])
            ->values();

        return response()->json(['data' => $invitations]);
    }

    public function show(Request $request, string $conversation)
    {
        $conversation = Conversation::query()->visibleToUser((int) $request->user()->id)->where(ctype_digit($conversation) ? 'id' : 'public_id', $conversation)
            ->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))->firstOrFail();
        $this->authorizeGuardianConsent($request);
        $this->authorizeParticipant($conversation, $request);

        return new ConversationResource(
            $this->conversationPayload($conversation, $request)
        );
    }

    public function store(Request $request)
    {
        $this->authorizeGuardianConsent($request);

        $data = $request->validate([
            'type' => ['required', 'in:direct,group,team'],
            'club_id' => ['nullable', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:type,team', 'exists:teams,id'],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer', 'exists:users,id'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'message' => ['nullable', 'string', 'max:4000'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $conversation = DB::transaction(function () use ($request, $data) {
            $scheduledAt = filled($data['scheduled_at'] ?? null)
                ? Carbon::parse($data['scheduled_at'])
                : null;
            $participantIds = collect($data['participant_ids'] ?? [])
                ->push($request->user()->id)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            abort_if($data['type'] === 'direct' && $participantIds->count() !== 2, 422);
            abort_if($data['type'] === 'group' && $participantIds->count() < 3, 422);

            if ($data['type'] === 'team') {
                $team = Team::query()
                    ->whereHas('users', fn ($query) => $query->where('users.id', $request->user()->id))
                    ->findOrFail($data['team_id']);

                $conversation = Conversation::firstOrCreate(
                    ['type' => 'team', 'team_id' => $team->id],
                    [
                        'club_id' => $team->club_id,
                        'name' => filled($data['name'] ?? null) ? trim($data['name']) : null,
                        'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                        'scheduled_at' => $scheduledAt,
                    ]
                );
                $conversation->fill([
                    'name' => filled($data['name'] ?? null) ? trim($data['name']) : $conversation->name,
                    'description' => filled($data['description'] ?? null) ? trim($data['description']) : $conversation->description,
                    'scheduled_at' => $scheduledAt ?? $conversation->scheduled_at,
                ])->save();
                $this->attachNewParticipantsWithJoinedAt(
                    $conversation,
                    $team->users()->pluck('users.id')->push($request->user()->id)
                );
            } elseif ($data['type'] === 'direct') {
                $this->authorizeClubContext($data['club_id'] ?? null, $participantIds);
                $recipient = User::findOrFail($participantIds->first(fn ($id) => $id !== $request->user()->id));

                abort_unless($recipient->allowsDirectMessagesFrom($request->user()), 403, __('server.chat.direct_messages_forbidden'));

                $conversation = $this->chatService->findOrCreateDirectConversation($request->user(), $recipient, $data['club_id'] ?? null);
                if ($scheduledAt && $conversation->request_status === 'accepted') {
                    $conversation->forceFill(['scheduled_at' => $scheduledAt])->save();
                }
            } else {
                $this->authorizeClubContext($data['club_id'] ?? null, $participantIds);
                $this->authorizeGroupParticipants($request, $participantIds->reject(fn ($id) => (int) $id === $request->user()->id));

                $conversation = Conversation::create([
                    'type' => 'group',
                    'club_id' => $data['club_id'] ?? null,
                    'owner_id' => $request->user()->id,
                    'name' => filled($data['name'] ?? null) ? trim($data['name']) : null,
                    'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                    'scheduled_at' => $scheduledAt,
                ]);
                $conversation->users()->attach($this->participantsWithJoinedAt($participantIds));
                $conversation->users()->updateExistingPivot($request->user()->id, [
                    'role' => Conversation::ROLE_OWNER,
                ]);
            }

            if (! empty($data['message'])) {
                $message = $scheduledAt && $scheduledAt->isFuture()
                    ? $this->chatService->scheduleMessage($request->user(), $conversation, $data['message'], $scheduledAt)
                    : $this->chatService->sendMessage($request->user(), $conversation->id, $data['message']);
                $this->moderation->flagIfNeeded($message, $message->message, $request->user()->id);
            }

            return $conversation;
        });

        return (new ConversationResource(
            $this->conversationPayload($conversation->fresh(), $request)
        ))->response()->setStatusCode(201);
    }

    public function messages(Request $request, Conversation $conversation)
    {
        $this->authorizeGuardianConsent($request);
        $this->authorizeParticipant($conversation, $request);

        if ($request->has('after_id')) {
            $data = $request->validate(['after_id' => ['required', 'integer', 'min:0']]);
            $messages = $conversation->messages()
                ->visibleInChat((int) $request->user()->id)
                ->where('id', '>', $data['after_id'])
                ->with(self::MESSAGE_RELATIONS)
                ->orderBy('id')->limit(100)->get();

            // Receipt metadata keeps outgoing ticks current without resending message bodies.
            $outgoing = $conversation->messages()->where('sender_id', $request->user()->id)
                ->visibleInChat((int) $request->user()->id)->where('id', '<=', $data['after_id'])
                ->latest('id')->limit(100)->with('receipts')->get();

            return ResourceReadCache::render($request, fn () => MessageResource::collection($messages)->additional(['chat' => [
                'typing_users' => ChatTypingPresence::others($conversation, (int) $request->user()->id),
                'delivery_updates' => $outgoing->map(fn ($message) => [
                    'id' => $message->id, 'delivery_status' => $message->delivery_status,
                ])->values(),
            ]])->toResponse($request));
        }

        $messages = $conversation->messages()
            ->visibleInChat((int) $request->user()->id)
            ->with(self::MESSAGE_RELATIONS)
            ->latest()
            ->latest('id')
            ->paginate($this->perPage($request));

        $scheduledMessages = $conversation->messages()
            ->where('moderation_status', '!=', 'removed')
            ->when($this->groupJoinedAt($conversation, $request), fn ($query, $joined) => $query->where('created_at', '>=', $joined))
            ->where('sender_id', $request->user()->id)
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->with(self::MESSAGE_RELATIONS)
            ->orderBy('scheduled_at')
            ->get();

        return ResourceReadCache::render($request, fn () => MessageResource::collection($messages)->additional([
            'chat' => [
                'typing_users' => ChatTypingPresence::others($conversation, (int) $request->user()->id),
                'scheduled_messages' => MessageResource::collection($scheduledMessages),
            ],
        ])->toResponse($request));
    }

    /**
     * Resolve a protected message deep link without exposing messages that the
     * current participant has hidden or could not see when joining a group.
     */
    public function message(Request $request, Message $message)
    {
        $this->authorizeGuardianConsent($request);
        $this->authorizeMessageAccess($message, $request);

        abort_if(
            $message->hides()->where('user_id', $request->user()->id)->exists(),
            404,
            __('server.chat.message_unavailable')
        );

        return new MessageResource(
            $message->loadMissing([...self::MESSAGE_RELATIONS, 'conversation'])
        );
    }

    public function sendMessage(Request $request, Conversation $conversation)
    {
        $this->authorizeGuardianConsent($request);
        $this->authorizeParticipant($conversation, $request);
        abort_unless($conversation->canSendMessages((int) $request->user()->id), 403, __('server.chat.posting_restricted'));

        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'regex:/^[0-9a-f]{32}$/D'],
            'message' => ['nullable', 'required_without:attachments', 'string', 'max:4000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240'],
        ]);

        if ($conversation->type === 'direct') {
            $recipient = $conversation->users()
                ->where('users.id', '!=', $request->user()->id)
                ->first();

            abort_unless($recipient?->allowsDirectMessagesFrom($request->user()), 403, __('server.chat.direct_messages_forbidden'));
        }

        $message = $this->chatService->sendFromRequest($request, $conversation, $data);
        if ($message->wasRecentlyCreated) {
            $this->notifyAndModerate($request, $conversation, $message);
        }

        return (new MessageResource(
            $message->loadMissing(self::MESSAGE_RELATIONS)
        ))->response()->setStatusCode(201);
    }

    private function notifyAndModerate(Request $request, Conversation $conversation, Message $message): void
    {
        $this->moderation->flagIfNeeded($message, $message->message, $request->user()->id);

        $sender = $request->user();
        $conversation->users()
            ->where('users.id', '!=', $sender->id)
            ->get()
            ->each(function (User $recipient) use ($conversation, $message, $sender) {
                if ($conversation->request_status === 'pending' || $this->recipientHasMutedConversation($recipient)) {
                    return;
                }

                AppNotification::sendLocalized($recipient, 'chat.message',
                    'server.chat.notifications.message_title',
                    $message->message ? null : 'server.chat.notifications.attachment',
                    ['sender' => $sender->name], [
                        'body' => $message->message ? str($message->message)->limit(120)->toString() : null,
                        'url' => route('auth.conversations.index', ['conversation' => $conversation->id]),
                        'actor_id' => $sender->id,
                        'actor_name' => $sender->name,
                        'conversation_id' => $conversation->id,
                        'message_id' => $message->id,
                    ], [
                        'dedupe_key' => 'chat-message:'.$message->id,
                    ]);
            });
    }

    public function typing(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation, $request);
        if ($conversation->request_status !== 'accepted') {
            return response()->json(['data' => ['typing_users' => []]]);
        }

        $data = $request->validate([
            'typing' => ['required', 'boolean'],
        ]);

        $cacheKey = ChatTypingPresence::key($conversation->id, $request->user()->id);
        if ((bool) $data['typing']) {
            Cache::put($cacheKey, true, now()->addSeconds(8));
        } else {
            Cache::forget($cacheKey);
        }

        broadcast(new ChatTyping($conversation, $request->user(), (bool) $data['typing']))->toOthers();

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'typing' => (bool) $data['typing'],
                'typing_users' => ChatTypingPresence::others($conversation, (int) $request->user()->id),
            ],
        ]);
    }

    public function markRead(Request $request, Conversation $conversation)
    {
        $this->authorizeParticipant($conversation, $request);

        $validated = $request->validate(['through_message_id' => ['sometimes', 'integer', 'min:1']]);
        $messageIds = $this->chatService->markRead(
            $request->user(), $conversation, $validated['through_message_id'] ?? null
        );

        if ($messageIds) {
            $this->broadcastSafely(fn () => broadcast(new MessageReceiptsUpdated($conversation, $messageIds))->toOthers());
        }

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'read_message_ids' => $messageIds,
                'read_count' => count($messageIds),
            ],
        ]);
    }

    public function react(Request $request, Message $message)
    {
        abort_if($message->conversation->request_status !== 'accepted', 403);
        $this->authorizeMessageAccess($message, $request);

        $data = $request->validate([
            'reaction' => ['required', 'in:like,heart,ok'],
        ]);

        $reaction = MessageReaction::query()
            ->where('message_id', $message->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($reaction?->reaction === $data['reaction']) {
            $reaction->delete();
        } else {
            MessageReaction::updateOrCreate(
                ['message_id' => $message->id, 'user_id' => $request->user()->id],
                ['reaction' => $data['reaction']]
            );
        }

        $message->load('reactions.user:id,name');
        $this->broadcastSafely(fn () => broadcast(new MessageReactionUpdated($message))->toOthers());

        return response()->json([
            'success' => true,
            'reactions' => $message->reactions,
        ]);
    }

    public function hideForMe(Request $request, Message $message)
    {
        $this->authorizeMessageAccess($message, $request);

        MessageHide::firstOrCreate([
            'message_id' => $message->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['success' => true]);
    }

    public function deleteMessage(Request $request, Message $message)
    {
        $this->authorizeMessageAccess($message, $request, allowScheduled: true);
        if ($message->status === 'scheduled' || $request->boolean('scheduled_only')) {
            $this->chatService->cancelScheduledMessage($message, $request->user()->id);

            return response()->json(['success' => true]);
        }
        abort_unless($message->sender_id === $request->user()->id || $request->user()->can('user.manage'), 403);
        abort_if($message->receipts()->whereNotNull('read_at')->exists(), 422, __('server.chat.message_already_read'));

        $message->load('attachments.file');

        foreach ($message->attachments as $attachment) {
            if ($attachment->file?->path) {
                foreach (array_filter([$attachment->file->path, $attachment->file->thumbnail_path]) as $path) {
                    Storage::disk(UploadStorage::disk($path))->delete($path);
                }
            }

            $attachment->file?->delete();
            $attachment->delete();
        }

        $message->delete();
        $this->broadcastSafely(fn () => broadcast(new MessageDeleted($message))->toOthers());

        return response()->json(['success' => true]);
    }

    public function sendScheduledNow(Request $request, Message $message)
    {
        $this->authorizeGuardianConsent($request);
        $this->authorizeMessageAccess($message, $request, allowScheduled: true);
        abort_unless($message->sender_id === $request->user()->id, 403);
        abort_unless($message->status === 'scheduled', 422);

        $published = $this->chatService->publishScheduledMessage($message);
        abort_unless($published, 404);

        return (new MessageResource($published))->response()->setStatusCode(201);
    }

    public function updateConversation(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->update($request, $conversation);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function muteConversation(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->mute($request, $conversation);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function leaveConversation(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->leave($request, $conversation);

        return response()->json(['message' => __('server.chat.left')]);
    }

    public function clearConversation(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->clear($request, $conversation);

        return response()->json(['message' => __('server.chat.cleared')]);
    }

    public function deleteConversationForMe(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->deleteForMe($request, $conversation);

        return response()->json(['message' => __('server.chat.deleted_for_me')]);
    }

    public function inviteMembers(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->addMembers($request, $conversation);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function acceptInvitation(Request $request, ConversationInvitation $invitation)
    {
        app(WebConversationController::class)->acceptInvitation($request, $invitation);

        return new ConversationResource($this->conversationPayload($invitation->conversation->fresh(), $request));
    }

    public function declineInvitation(Request $request, ConversationInvitation $invitation)
    {
        app(WebConversationController::class)->declineInvitation($request, $invitation);

        return response()->json(['message' => __('server.chat.invitation_declined')]);
    }

    public function removeMember(Request $request, Conversation $conversation, User $user)
    {
        app(WebConversationController::class)->removeMember($request, $conversation, $user);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function transferOwner(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->transferOwner($request, $conversation);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function updateMemberRole(Request $request, Conversation $conversation, User $user)
    {
        app(WebConversationController::class)->updateMemberRole($request, $conversation, $user);

        return new ConversationResource($this->conversationPayload($conversation->fresh(), $request));
    }

    public function destroyConversation(Request $request, Conversation $conversation)
    {
        app(WebConversationController::class)->destroy($request, $conversation);

        return response()->json(['message' => __('server.chat.group_deleted')]);
    }

    private function conversationPayload(Conversation $conversation, Request $request): Conversation
    {
        return $conversation->loadMissing(['users', 'team', 'owner'])
            ->loadCount(['messages' => fn ($messages) => $messages->visibleInChat($request->user()->id)]);
    }

    private function authorizeParticipant(Conversation $conversation, Request $request): void
    {
        abort_unless(
            $conversation->users()->where('users.id', $request->user()->id)->exists(),
            403
        );
    }

    private function authorizeGuardianConsent(Request $request): void
    {
        GuardianConsentState::sync($request->user());
        abort_if($request->user()->fresh()->hasRole('minor_pending_consent'), 403, __('server.guardian.consent_required'));
    }

    private function authorizeClubContext(?int $clubId, $participantIds): void
    {
        if (! $clubId) {
            return;
        }

        $participantIds = collect($participantIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $activeMembers = DB::table('club_user')
            ->where('club_id', $clubId)
            ->whereIn('user_id', $participantIds)
            ->where(function ($query) {
                $query->whereNull('membership_status')
                    ->orWhere('membership_status', 'active');
            })
            ->distinct()
            ->count('user_id');

        abort_unless($activeMembers === $participantIds->count(), 422, __('server.chat.club_context_members_only'));
    }

    private function participantsWithJoinedAt($participantIds): array
    {
        $joinedAt = now();

        return collect($participantIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->mapWithKeys(fn ($id) => [$id => ['joined_at' => $joinedAt]])
            ->all();
    }

    private function attachNewParticipantsWithJoinedAt(Conversation $conversation, $participantIds): void
    {
        $participantIds = collect($participantIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($participantIds->isEmpty()) {
            return;
        }

        $existingIds = $conversation->users()
            ->whereIn('users.id', $participantIds)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id);

        $newParticipantIds = $participantIds->diff($existingIds)->values();

        if ($newParticipantIds->isNotEmpty()) {
            $conversation->users()->syncWithoutDetaching($this->participantsWithJoinedAt($newParticipantIds));
        }
    }

    private function authorizeGroupParticipants(Request $request, $participantIds): void
    {
        $participantIds = collect($participantIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($participantIds->isEmpty()) {
            return;
        }

        $participants = User::query()
            ->whereIn('id', $participantIds)
            ->get()
            ->keyBy('id');

        abort_if($participants->count() !== $participantIds->count(), 422, __('server.chat.participants_missing'));

        foreach ($participants as $participant) {
            abort_unless(
                $request->user()->isFriendsWith($participant) && $participant->allowsDirectMessagesFrom($request->user()),
                403,
                __('server.chat.group_friends_only')
            );
        }
    }

    private function authorizeMessageAccess(Message $message, Request $request, bool $allowScheduled = false): void
    {
        $conversation = $message->conversation;
        $this->authorizeParticipant($conversation, $request);

        abort_if($message->moderation_status === 'removed', 404, __('server.chat.message_unavailable'));
        abort_if(! $allowScheduled && $message->status === 'scheduled', 404, __('server.chat.message_unavailable'));

        $joinedAt = $this->groupJoinedAt($conversation, $request);
        abort_if($joinedAt && $message->created_at->lessThan($joinedAt), 403);

        $clearedMessageId = DB::table('conversation_users')
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id)
            ->value('cleared_message_id');

        abort_if($message->status !== 'scheduled' && $clearedMessageId !== null && $message->id <= $clearedMessageId, 404, __('server.chat.message_unavailable'));
    }

    private function groupJoinedAt(Conversation $conversation, Request $request): ?string
    {
        if ($conversation->type !== 'group') {
            return null;
        }

        return DB::table('conversation_users')
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id)
            ->value('joined_at');
    }

    private function recipientHasMutedConversation(User $recipient): bool
    {
        $mutedUntil = $recipient->pivot?->muted_until;

        return $mutedUntil && Carbon::parse($mutedUntil)->isFuture();
    }

    private function broadcastSafely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable) {
            // Realtime failures must not break mobile chat actions.
        }
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->integer('per_page', 25), 1), 100);
    }
}
