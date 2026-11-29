<?php

namespace App\Services;

use App\Events\ChatConversationUpdated;
use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\File;
use App\Models\Message;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatService
{
    public function __construct(private MediaOptimizer $mediaOptimizer) {}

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

            $this->broadcastSafely(function () use ($message, $conversation, $user) {
                broadcast(new MessageSent($message))->toOthers();
                broadcast(new ChatConversationUpdated(
                    $conversation,
                    'message.sent',
                    $conversation->users()->pluck('users.id')->all()
                ))->toOthers();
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
        $ids = Message::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->pluck('id');

        $sent = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$sent): void {
                $message = Message::query()
                    ->whereKey($id)
                    ->where('status', 'scheduled')
                    ->lockForUpdate()
                    ->first();

                if (! $message) {
                    return;
                }

                $message->forceFill([
                    'status' => 'sent',
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->save();

                $conversation = $message->conversation()->with('users')->first();
                if (! $conversation) {
                    return;
                }

                $conversation->touch();

                $conversation
                    ->users()
                    ->where('users.id', '!=', $message->sender_id)
                    ->pluck('users.id')
                    ->each(fn ($recipientId) => $message->receipts()->firstOrCreate([
                        'user_id' => $recipientId,
                    ]));

                $message->load(['sender', 'receipts', 'attachments.file', 'reactions.user']);

                $this->broadcastSafely(function () use ($message, $conversation) {
                    broadcast(new MessageSent($message))->toOthers();
                    broadcast(new ChatConversationUpdated(
                        $conversation,
                        'message.sent',
                        $message->receipts->pluck('user_id')->push($message->sender_id)->all()
                    ))->toOthers();
                });

                $sent++;
            });
        }

        return $sent;
    }

    public function publishScheduledMessage(Message $message): ?Message
    {
        return DB::transaction(function () use ($message): ?Message {
            $locked = Message::query()
                ->whereKey($message->id)
                ->where('status', 'scheduled')
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return null;
            }

            $locked->forceFill([
                'status' => 'sent',
                'created_at' => now(),
                'updated_at' => now(),
            ])->save();

            $conversation = $locked->conversation()->with('users')->first();
            if (! $conversation) {
                return $locked;
            }

            $conversation->touch();

            $conversation
                ->users()
                ->where('users.id', '!=', $locked->sender_id)
                ->pluck('users.id')
                ->each(fn ($recipientId) => $locked->receipts()->firstOrCreate([
                    'user_id' => $recipientId,
                ]));

            $locked->load(['sender', 'receipts', 'attachments.file', 'reactions.user']);

            $this->broadcastSafely(function () use ($locked, $conversation) {
                broadcast(new MessageSent($locked))->toOthers();
                broadcast(new ChatConversationUpdated(
                    $conversation,
                    'message.sent',
                    $locked->receipts->pluck('user_id')->push($locked->sender_id)->all()
                ))->toOthers();
            });

            return $locked;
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
