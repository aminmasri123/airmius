<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DirectMessageRequestController extends Controller
{
    public function update(Request $request, Conversation $conversation)
    {
        \App\Support\GuardianConsentState::sync($request->user());
        abort_if($request->user()->fresh()->hasRole('minor_pending_consent'), 403);
        $data = $request->validate(['decision' => ['required', 'in:accepted,declined']]);
        DB::transaction(function () use ($conversation, $request, $data) {
            $conversation = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            abort_unless($conversation->type === 'direct'
                && $conversation->request_sender_id
                && (int) $conversation->request_sender_id !== (int) $request->user()->id
                && $conversation->users()->where('users.id', $request->user()->id)->exists(), 403);
            if ($conversation->request_status === $data['decision']) {
                return;
            }
            abort_unless($conversation->request_status === 'pending', 409);
            if ($data['decision'] === 'accepted') {
                $sender = $conversation->users()->find($conversation->request_sender_id);
                abort_unless($sender && $request->user()->allowsDirectMessagesFrom($sender), 403);
                foreach ($conversation->messages()->get() as $message) {
                    $message->receipts()->firstOrCreate(['user_id' => $request->user()->id]);
                }
            }
            $conversation->forceFill(['request_status' => $data['decision']])->save();
        });

        try {
            broadcast(new \App\Events\ChatConversationUpdated($conversation->fresh(), 'request.updated', $conversation->users()->pluck('users.id')->all()))->toOthers();
        } catch (\Throwable $error) {
            report($error);
        }
        return $request->expectsJson()
            ? response()->json(['data' => ['request_status' => $data['decision']]])
            : ($data['decision'] === 'declined'
                ? redirect()->route('auth.conversations.index')
                : back());
    }
}
