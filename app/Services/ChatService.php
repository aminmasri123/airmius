<?php

namespace App\Services;

use App\Events\ChatConversationUpdated;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\File;
use App\Models\Message;
use App\Models\MessageReceipt;
use App\Models\User;
use App\Support\Api\V1\IdempotentCreation;
use App\Support\UploadStorage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatService
{
    public function __construct(private MediaOptimizer $mediaOptimizer) {}

    public function markRead(User $user, Conversation $conversation, ?int $through): array
    {
        $visible = Message::query()
            ->where('conversation_id', $conversation->id)
            ->visibleInChat($user->id)
            ->when($through !== null, fn ($query) => $query->where('messages.id', '<=', $through))
            ->select('messages.id');

        $receipts = MessageReceipt::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->whereIn('message_id', $visible);
        $ids = $receipts->pluck('message_id')->all();
        if ($ids) {
            $receipts->whereIn('message_id', $ids)->update(['delivered_at' => now(), 'read_at' => now()]);
        }

        $user->appNotifications()
            ->where('type', 'chat.message')
            ->where('read', false)
            ->where('data->conversation_id', $conversation->id)
            ->where(function ($alerts) use ($visible) {
                // Older chat alerts only identify the conversation.
                $alerts->whereNull('data->message_id')->orWhereIn('data->message_id', $visible);
            })
            ->update(['read' => true]);

        return $ids;
    }

    public function findOrCreateDirectConversation(
        User $first,
        User $second,
        ?int $clubId = null,
    ): Conversation {
        abort_if($first->id === $second->id, 422, 'Ein Direktchat benötigt zwei verschiedene Personen.');

        return DB::transaction(function () use ($first, $second, $clubId) {
            abort_unless($second->allowsDirectMessagesFrom($first), 403, __('server.chat.direct_messages_forbidden'));
            // Stable lock order serializes simultaneous requests from either participant.
            User::whereIn('id', [$first->id, $second->id])->orderBy('id')->lockForUpdate()->get();
            $conversation = Conversation::query()
                ->where('type', 'direct')
                ->whereHas('users', fn ($query) => $query->where('users.id', $first->id))
                ->whereHas('users', fn ($query) => $query->where('users.id', $second->id))
                ->lockForUpdate()
                ->first();

            if (! $conversation) {
                $conversation = Conversation::create([
                    'type' => 'direct',
                    'club_id' => $clubId,
                ]);
                $conversation->forceFill([
                    'request_sender_id' => $first->id,
                    'request_status' => $second->isFriendsWith($first) ? 'accepted' : 'pending',
                ])->save();
                $conversation->users()->attach([
                    $first->id => ['joined_at' => now()],
                    $second->id => ['joined_at' => now()],
                ]);
            } else {
                $conversation->touch();
            }

            return $conversation->fresh(['users']);
        });
    }

    public function sendFromRequest(Request $request, Conversation $conversation, array $data): Message
    {
        $attachments = $request->file('attachments', []);
        $send = fn () => $this->sendMessage($request->user(), $conversation->id, $data['message'] ?? null, $attachments);
        if (! isset($data['client_id'])) {
            return $send();
        }

        // A multipart retry has a new boundary. Compare the content and retain only the message ID.
        $files = array_map(fn ($file) => [
            $file->getClientOriginalName(), hash_file('sha256', $file->getRealPath()),
        ], $attachments);
        $request->attributes->set(IdempotentCreation::class, new IdempotentCreation(
            $data['client_id'], 'user:'.$request->user()->id, 'chat:send',
            hash('sha256', json_encode([$conversation->id, $data['message'] ?? null, $files], JSON_THROW_ON_ERROR)),
        ));

        return IdempotentCreation::run($request, $send, fn (int $id) => $conversation->messages()
            ->where('sender_id', $request->user()->id)
            ->visibleInChat($request->user()->id)
            ->findOrFail($id));
    }

    public function sendMessage($user, $conversationId, ?string $text, array $attachments = [])
    {
        return DB::transaction(function () use ($user, $conversationId, $text, $attachments) {
            $conversation = Conversation::whereKey($conversationId)->lockForUpdate()->firstOrFail();
            abort_unless($conversation->canSendMessages((int) $user->id), 403, __('server.chat.request_wait'));
            if ($conversation->request_status === 'pending') {
                // A locking read also sees messages committed after an outer transaction began.
                abort_if($conversation->messages()->withTrashed()->lockForUpdate()->first(), 403, __('server.chat.request_wait'));
            }
            if ($conversation->type === 'direct') {
                $recipient = $conversation->users()->where('users.id', '!=', $user->id)->first();
                abort_unless($recipient?->allowsDirectMessagesFrom($user), 403, __('server.chat.direct_messages_forbidden'));
                if ($conversation->request_status === 'pending' && ($attachments || ! filled($text))) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['message' => __('server.chat.request_text_only')]);
                }
            }
            $message = Message::create([
                'conversation_id' => $conversationId,
                'sender_id' => $user->id,
                'message' => $text,
                'status' => 'sent',
            ]);

            $conversation = $message->conversation;
            $conversation->touch();
            $event = $conversation->event;

            foreach ($attachments as $attachment) {
                $optimized = $this->mediaOptimizer->store(
                    $attachment,
                    UploadStorage::privatePath($this->directoryFor($user->id, $conversation, $event)),
                    UploadStorage::privateDisk(),
                    'private',
                );

                $file = File::create([
                    'club_id' => $conversation->club_id,
                    'team_id' => $conversation->team_id,
                    'event_id' => $event?->id,
                    'user_id' => $user->id,
                    'display_name' => $this->displayNameForUpload($attachment),
                    ...$optimized,
                ]);

                $message->attachments()->create(['file_id' => $file->id]);
            }

            if ($conversation->request_status !== 'pending') {
                $conversation->users()->where('users.id', '!=', $user->id)->pluck('users.id')
                    ->each(fn ($recipientId) => $message->receipts()->create(['user_id' => $recipientId]));
            } else {
                \App\Support\AppNotification::sendLocalized($recipient, 'chat.request',
                    'server.chat.request_title', 'server.chat.request_received', [], [
                        'url' => route('auth.conversations.index', ['conversation' => $conversation->id]),
                        'conversation_id' => $conversation->id,
                        'actor_id' => $user->id,
                    ], ['dedupe_key' => 'chat-request:'.$conversation->id]);
            }

            $message->load(['sender', 'receipts', 'attachments.file', 'reactions.user']);

            $this->broadcastSafely(function () use ($message, $conversation) {
                broadcast(new MessageSent($message))->toOthers();
                broadcast(new ChatConversationUpdated($conversation, 'message.sent'))->toOthers();
            });

            return $message;
        });
    }

    public function scheduleMessage(User $user, Conversation $conversation, string $text, Carbon $scheduledAt): Message
    {
        abort_if($conversation->request_status !== 'accepted', 403, __('server.chat.request_wait'));
        return Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $user->id,
            'message' => $text,
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAt,
        ]);
    }

    public function publishScheduledMessages(int $limit = 200): int
    {
        $sent = 0;
        $due = Message::query()->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')->where('scheduled_at', '<=', now())
            ->where('moderation_status', '!=', 'removed')
            ->orderBy('scheduled_at')->orderBy('id');

        // Skipping an ineligible sender must not prevent the next due chat from running.
        $last = null;
        while ($sent < $limit) {
            $batch = (clone $due)->when($last, fn ($query) => $query->where(function ($next) use ($last) {
                $next->where('scheduled_at', '>', $last->scheduled_at)
                    ->orWhere(fn ($same) => $same->where('scheduled_at', $last->scheduled_at)->where('id', '>', $last->id));
            }))->limit(min($limit, 200))->get();
            if ($batch->isEmpty()) {
                break;
            }
            foreach ($batch as $plan) {
                if ($this->publishScheduledMessage($plan, true)) {
                    $sent++;
                    if ($sent === $limit) {
                        break;
                    }
                }
            }
            $last = $batch->last();
        }

        return $sent;
    }

    public function cancelScheduledMessage(Message $message, int $userId): void
    {
        DB::transaction(function () use ($message, $userId) {
            $locked = Message::query()->lockForUpdate()->findOrFail($message->id);
            abort_unless((int) $locked->sender_id === $userId, 403);
            abort_unless($locked->status === 'scheduled', 422);
            $locked->delete();
        });
    }

    public function publishScheduledMessage(Message $message, bool $automatic = false): ?Message
    {
        return DB::transaction(function () use ($message, $automatic): ?Message {
            $conversation = Conversation::query()->lockForUpdate()->find($message->conversation_id);
            $locked = Message::query()
                ->whereKey($message->id)
                ->where('conversation_id', $message->conversation_id)
                ->where('sender_id', $message->sender_id)
                ->where('status', 'scheduled')
                ->whereNotNull('scheduled_at')
                ->where('moderation_status', '!=', 'removed')
                ->lockForUpdate()->first();

            if (! $conversation || ! $locked || ($automatic && $locked->scheduled_at->isFuture())) {
                return null;
            }

            $conversation->load('users');
            $sender = $conversation->users->firstWhere('id', $locked->sender_id);
            $recipient = $conversation->users->firstWhere('id', '!=', $locked->sender_id);
            if (! $sender || $sender->hasRole('minor_pending_consent')
                || $conversation->request_status !== 'accepted'
                || ! $conversation->canSendMessages((int) $locked->sender_id)
                || ($conversation->type === 'group' && $sender->pivot->joined_at
                    && $locked->created_at->lt($sender->pivot->joined_at))
                || ($conversation->type === 'direct' && ! $recipient?->allowsDirectMessagesFrom($sender))) {
                abort_unless($automatic, 403, __('server.chat.posting_restricted'));

                return null;
            }

            // Clients advance their read/delta cursor by ID. An older plan must enter
            // the timeline after any messages or legacy clear markers that passed it.
            $overtaken = $conversation->messages()->withTrashed()
                ->where('status', '!=', 'scheduled')->where('id', '>', $locked->id)->exists()
                || $conversation->users->contains(fn (User $user) => $user->pivot->cleared_message_id >= $locked->id);
            $published = $overtaken ? $locked->replicate() : $locked;
            $published->forceFill([
                'status' => 'sent',
                'created_at' => now(),
                'updated_at' => now(),
            ])->save();

            if ($overtaken) {
                // Scheduled text has no recipients yet. Preserve any existing
                // attachment, moderation or user references before retiring the plan.
                foreach (['attachments', 'receipts', 'reactions', 'hides'] as $relation) {
                    $locked->{$relation}()->update(['message_id' => $published->id]);
                }
                $locked->moderationFlags()->update(['flaggable_id' => $published->id]);
                $locked->reports()->update(['reportable_id' => $published->id]);
                $locked->delete();
            }

            $conversation->touch();
            $conversation->users->where('id', '!=', $published->sender_id)
                ->each(fn (User $recipient) => $published->receipts()->firstOrCreate([
                    'user_id' => $recipient->id,
                ]));
            $published->load(['sender', 'receipts', 'attachments.file', 'reactions.user']);

            $this->broadcastSafely(function () use ($published, $conversation) {
                broadcast(new MessageSent($published))->toOthers();
                broadcast(new ChatConversationUpdated($conversation, 'message.sent'))->toOthers();
            });

            return $published;
        });
    }

    private function broadcastSafely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            Log::warning('Chat realtime broadcast failed; message was saved.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function directoryFor(int $userId, $conversation, $event): string
    {
        if ($event) {
            return 'events/'.$event->id.'/chat';
        }

        if ($conversation->team_id) {
            return 'teams/'.$conversation->team_id.'/chat';
        }

        if ($conversation->club_id) {
            return 'clubs/'.$conversation->club_id.'/chat';
        }

        return 'users/'.$userId.'/chat';
    }

    private function displayNameForUpload(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $name));

        return Str::limit($name !== '' ? $name : 'Datei', 180, '');
    }
}
