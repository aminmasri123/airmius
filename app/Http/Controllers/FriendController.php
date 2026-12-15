<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\FriendInvitation;
use App\Models\Friendship;
use App\Models\User;
use App\Notifications\ExternalFriendInvitation;
use App\Support\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class FriendController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if ($request->expectsJson() && $request->query('choices') === 'chat') {
            return $this->chatChoices($request, $user);
        }

        $payload = [
            'friends' => $user->friendships()
                ->with('friend:id,name,email,profile_photo_path')
                ->latest()
                ->get()
                ->map(fn (Friendship $friendship) => [
                    'id' => $friendship->friend->id,
                    'name' => $friendship->friend->name,
                    'email' => $friendship->friend->email,
                    'profile_photo_url' => $friendship->friend->profile_photo_url,
                    'friends_since' => $friendship->created_at,
                ]),
            'receivedInvitations' => $user->receivedFriendInvitations()
                ->where('status', 'pending')
                ->with('sender:id,name,email,profile_photo_path')
                ->latest()
                ->get()
                ->map(fn (FriendInvitation $invitation) => [
                    'id' => $invitation->id,
                    'sender' => [
                        'id' => $invitation->sender->id,
                        'name' => $invitation->sender->name,
                        'email' => $invitation->sender->email,
                        'profile_photo_url' => $invitation->sender->profile_photo_url,
                    ],
                    'created_at' => $invitation->created_at,
                ]),
            'sentInvitations' => $user->sentFriendInvitations()
                ->where('status', 'pending')
                ->with('recipient:id,name,email')
                ->latest()
                ->get()
                ->map(fn (FriendInvitation $invitation) => [
                    'id' => $invitation->id,
                    'recipient' => [
                        'id' => $invitation->recipient?->id,
                        'name' => $invitation->recipient?->name ?: $invitation->email,
                        'email' => $invitation->recipient?->email ?: $invitation->email,
                    ],
                    'created_at' => $invitation->created_at,
                ]),
        ];

        if ($request->expectsJson()) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Auth/Dashboard/Friends/Index', $payload);
    }

    private function chatChoices(Request $request, User $viewer)
    {
        $params = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'q' => ['nullable', 'string', 'max:120'],
            'conversation_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $contacts = User::query()
            ->whereIn('users.id', $viewer->friendships()->select('friend_id'))
            ->whereKeyNot($viewer->id)
            ->whereDoesntHave('blockedUsers', fn ($query) => $query->where('blocked_user_id', $viewer->id))
            ->whereDoesntHave('blockedByUsers', fn ($query) => $query->where('user_id', $viewer->id));

        if (isset($params['conversation_id'])) {
            $group = Conversation::query()->visibleToUser($viewer->id)->where('type', 'group')
                ->find($params['conversation_id']);
            abort_unless($group?->canManageMembers($viewer->id), 403);
            $contacts->whereNotIn('users.id', DB::table('conversation_users')
                ->where('conversation_id', $group->id)->select('user_id'));
        }

        $search = trim($params['q'] ?? '');
        if ($search !== '') {
            $literal = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $contacts->whereRaw("users.name LIKE ? ESCAPE '!'", ["%{$literal}%"]);
        }

        $page = $contacts->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name'], 'page', $params['page'] ?? 1);

        return response()->json([
            'data' => ['friends' => $page->getCollection()->map(fn (User $contact) => [
                'id' => $contact->id,
                'name' => $contact->name,
            ])],
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => ['nullable', 'required_without:user_id', 'email', 'max:255'],
            'user_id' => ['nullable', 'required_without:email', 'integer', 'exists:users,id'],
        ]);

        $sender = $request->user();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $recipient = ! empty($data['user_id'])
            ? User::findOrFail($data['user_id'])
            : User::where('email', $email)->first();

        if (! $recipient) {
            if ($email === strtolower($sender->email)) {
                throw ValidationException::withMessages([
                    'email' => __('social.friends.self_invite'),
                ]);
            }

            $existingInvitation = FriendInvitation::query()
                ->where('sender_id', $sender->id)
                ->where('email', $email)
                ->where('status', 'pending')
                ->latest('id')
                ->first();

            if ($existingInvitation) {
                return $this->duplicateInvitationResponse(
                    $request,
                    $existingInvitation,
                    'already_sent',
                    __('social.friends.already_sent_external'),
                );
            }

            $invitation = FriendInvitation::updateOrCreate(
                [
                    'sender_id' => $sender->id,
                    'email' => $email,
                ],
                [
                    'recipient_id' => null,
                    'token' => Str::random(64),
                    'status' => 'pending',
                    'responded_at' => null,
                ]
            );

            Notification::route('mail', $email)->notify(new ExternalFriendInvitation($invitation->load('sender')));

            if ($request->expectsJson()) {
                return response()->json([
                    'data' => ['invitation_id' => $invitation->id, 'external' => true],
                    'message' => __('social.friends.external_sent'),
                ], 201);
            }

            return back()->with('success', __('social.friends.external_sent'));
        }

        if ($recipient->is($sender)) {
            throw ValidationException::withMessages([
                'email' => __('social.friends.self_invite'),
            ]);
        }

        abort_unless($recipient->allowsFriendRequestsFrom($sender), 403, __('social.friends.requests_blocked'));

        $alreadyFriends = Friendship::query()
            ->where('user_id', $sender->id)
            ->where('friend_id', $recipient->id)
            ->exists();

        if ($alreadyFriends) {
            return $this->duplicateInvitationResponse(
                $request,
                null,
                'already_friends',
                __('social.friends.already_friends'),
            );
        }

        $inversePendingInvitation = FriendInvitation::query()
            ->where('sender_id', $recipient->id)
            ->where(function ($query) use ($sender) {
                $query->where('recipient_id', $sender->id)
                    ->orWhere('email', strtolower($sender->email));
            })
            ->where('status', 'pending')
            ->first();

        if ($inversePendingInvitation) {
            if (! $inversePendingInvitation->recipient_id) {
                $inversePendingInvitation->update(['recipient_id' => $sender->id]);
            }

            return $this->accept($request, $inversePendingInvitation);
        }

        $invitation = FriendInvitation::query()
            ->where('sender_id', $sender->id)
            ->where(function ($query) use ($recipient) {
                $query->where('recipient_id', $recipient->id)
                    ->orWhere('email', strtolower($recipient->email));
            })
            ->first();

        if ($invitation) {
            if ($invitation->status === 'pending') {
                return $this->duplicateInvitationResponse(
                    $request,
                    $invitation,
                    'already_sent',
                    __('social.friends.already_sent'),
                );
            }

            $invitation->update([
                'recipient_id' => $recipient->id,
                'email' => $recipient->email,
                'token' => Str::random(64),
                'status' => 'pending',
                'responded_at' => null,
            ]);
        } else {
            $invitation = FriendInvitation::query()->create([
                'sender_id' => $sender->id,
                'recipient_id' => $recipient->id,
                'email' => $recipient->email,
                'token' => Str::random(64),
                'status' => 'pending',
                'responded_at' => null,
            ]);
        }

        AppNotification::sendLocalized(
            $recipient,
            'friend.invite',
            'social.notifications.invite_title',
            'social.notifications.invite_body',
            ['name' => $sender->name],
            [
            'url' => route('auth.friends.index'),
            'actor_id' => $sender->id,
            'actor_name' => $sender->name,
            'invitation_id' => $invitation->id,
            ],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'recipient_id' => $recipient->id,
                    'external' => false,
                ],
                'message' => __('social.friends.sent'),
            ], 201);
        }

        return back()->with('success', __('social.friends.sent'));
    }

    private function duplicateInvitationResponse(
        Request $request,
        ?FriendInvitation $invitation,
        string $status,
        string $message,
    ) {
        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation?->id,
                    'recipient_id' => $invitation?->recipient_id,
                    'status' => $status,
                ],
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function accept(Request $request, FriendInvitation $invitation)
    {
        abort_unless($invitation->recipient_id === $request->user()->id, 403);
        abort_unless($invitation->status === 'pending', 422);

        DB::transaction(function () use ($invitation) {
            $invitation->update([
                'status' => 'accepted',
                'responded_at' => now(),
            ]);

            Friendship::firstOrCreate([
                'user_id' => $invitation->sender_id,
                'friend_id' => $invitation->recipient_id,
            ]);

            Friendship::firstOrCreate([
                'user_id' => $invitation->recipient_id,
                'friend_id' => $invitation->sender_id,
            ]);
        });

        AppNotification::sendLocalized(
            $invitation->sender_id,
            'friend.accepted',
            'social.notifications.accepted_title',
            'social.notifications.accepted_body',
            ['name' => $request->user()->name],
            [
            'url' => route('auth.friends.index'),
            'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'invitation_id' => $invitation->id,
            ],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'status' => 'accepted',
                    'friend_id' => $invitation->sender_id,
                ],
                'message' => __('social.friends.accepted'),
            ]);
        }

        return back()->with('success', __('social.friends.accepted'));
    }

    public function withdraw(Request $request, FriendInvitation $invitation)
    {
        abort_unless($invitation->sender_id === $request->user()->id, 403);
        abort_unless($invitation->status === 'pending', 422);

        $invitation->update([
            'status' => 'cancelled',
            'responded_at' => now(),
        ]);

        if ($invitation->recipient_id) {
            AppNotification::sendLocalized(
                $invitation->recipient_id,
                'friend.invite_withdrawn',
                'social.notifications.withdrawn_title',
                'social.notifications.withdrawn_body',
                ['name' => $request->user()->name],
                [
                'url' => route('auth.friends.index'),
                'actor_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'invitation_id' => $invitation->id,
                ],
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'status' => $invitation->status,
                ],
                'message' => __('social.friends.withdrawn'),
            ]);
        }

        return back()->with('success', __('social.friends.withdrawn'));
    }

    public function invitationByToken(Request $request, string $token)
    {
        $invitation = $this->pendingInvitationByToken($token);
        $this->assertTokenRecipient($request, $invitation);

        return response()->json([
            'data' => $this->tokenInvitationPayload($invitation),
        ]);
    }

    public function acceptByToken(Request $request, string $token)
    {
        $invitation = $this->pendingInvitationByToken($token);
        $this->assertTokenRecipient($request, $invitation);
        abort_if($invitation->sender_id === $request->user()->id, 422, __('social.friends.self_invite'));

        $alreadyFriends = Friendship::query()
            ->where('user_id', $invitation->sender_id)
            ->where('friend_id', $request->user()->id)
            ->exists();

        abort_if($alreadyFriends, 422, __('social.friends.already_friends'));

        DB::transaction(function () use ($invitation, $request) {
            $invitation->update([
                'recipient_id' => $request->user()->id,
                'status' => 'accepted',
                'responded_at' => now(),
            ]);

            Friendship::firstOrCreate([
                'user_id' => $invitation->sender_id,
                'friend_id' => $request->user()->id,
            ]);

            Friendship::firstOrCreate([
                'user_id' => $request->user()->id,
                'friend_id' => $invitation->sender_id,
            ]);
        });

        AppNotification::sendLocalized(
            $invitation->sender_id,
            'friend.accepted',
            'social.notifications.accepted_title',
            'social.notifications.accepted_body',
            ['name' => $request->user()->name],
            [
            'url' => route('auth.friends.index'),
            'actor_id' => $request->user()->id,
            'actor_name' => $request->user()->name,
            'invitation_id' => $invitation->id,
            ],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'status' => 'accepted',
                    'friend_id' => $invitation->sender_id,
                ],
                'message' => __('social.friends.accepted'),
            ]);
        }

        return redirect()->route('auth.friends.index')->with('success', __('social.friends.accepted'));
    }

    public function declineByToken(Request $request, string $token)
    {
        $invitation = $this->pendingInvitationByToken($token);
        $this->assertTokenRecipient($request, $invitation);

        $invitation->update([
            'recipient_id' => $request->user()->id,
            'status' => 'declined',
            'responded_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'status' => 'declined',
                ],
                'message' => __('social.friends.declined'),
            ]);
        }

        return redirect()->route('auth.friends.index')->with('success', __('social.friends.declined'));
    }

    public function decline(Request $request, FriendInvitation $invitation)
    {
        abort_unless($invitation->recipient_id === $request->user()->id, 403);
        abort_unless($invitation->status === 'pending', 422);

        $invitation->update([
            'status' => 'declined',
            'responded_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'invitation_id' => $invitation->id,
                    'status' => 'declined',
                ],
                'message' => __('social.friends.declined'),
            ]);
        }

        return back()->with('success', __('social.friends.declined'));
    }

    public function destroy(Request $request, User $user)
    {
        $viewer = $request->user();

        abort_if($viewer->is($user), 422, __('social.friends.self_remove'));

        $deleted = Friendship::query()
            ->where(function ($query) use ($viewer, $user) {
                $query->where('user_id', $viewer->id)
                    ->where('friend_id', $user->id);
            })
            ->orWhere(function ($query) use ($viewer, $user) {
                $query->where('user_id', $user->id)
                    ->where('friend_id', $viewer->id);
            })
            ->delete();

        abort_if($deleted === 0, 422, __('social.friends.not_friends'));

        FriendInvitation::query()
            ->where(function ($query) use ($viewer, $user) {
                $query->where(function ($query) use ($viewer, $user) {
                    $query->where('sender_id', $viewer->id)
                        ->where('recipient_id', $user->id);
                })->orWhere(function ($query) use ($viewer, $user) {
                    $query->where('sender_id', $user->id)
                        ->where('recipient_id', $viewer->id);
                });
            })
            ->where('status', 'pending')
            ->update([
                'status' => 'declined',
                'responded_at' => now(),
            ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'friend_id' => $user->id,
                    'deleted' => true,
                ],
                'message' => __('social.friends.ended'),
            ]);
        }

        return back()->with('success', __('social.friends.ended'));
    }

    private function pendingInvitationByToken(string $token): FriendInvitation
    {
        return FriendInvitation::query()
            ->where('token', $token)
            ->where('status', 'pending')
            ->with('sender:id,name,email,profile_photo_path')
            ->firstOrFail();
    }

    private function assertTokenRecipient(Request $request, FriendInvitation $invitation): void
    {
        $email = $invitation->email ?: $invitation->recipient?->email;

        abort_unless(
            filled($email) && strtolower((string) $email) === strtolower((string) $request->user()->email),
            403
        );
    }

    private function tokenInvitationPayload(FriendInvitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'status' => $invitation->status,
            'created_at' => $invitation->created_at,
            'sender' => [
                'id' => $invitation->sender?->id,
                'name' => $invitation->sender?->name,
                'profile_photo_url' => $invitation->sender?->profile_photo_url,
            ],
        ];
    }
}
