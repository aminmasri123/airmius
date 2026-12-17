<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\Club;
use App\Models\Sport;
use App\Models\Team;
use App\Models\User;
use App\Support\Api\V1\IdempotentCreation;
use App\Support\AppNotification;
use App\Support\ClubPermissions;
use App\Support\Roles;
use App\Support\TeamRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChallengeController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'section' => ['nullable', Rule::in(['public', 'mine', 'invited', 'club_team'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'upcoming', 'finished', 'cancelled'])],
            'visibility' => ['nullable', Rule::in(Challenge::VISIBILITIES)],
            'sport_id' => ['nullable', 'integer', 'exists:sports,id'],
        ]);

        $viewer = $request->user();
        $participating = fn (Builder $query) => $query->where('user_id', $viewer->id)
            ->whereIn('status', ['pending', 'accepted']);
        // Keep the original page size for clients without the section selector.
        $pageSize = isset($filters['section']) ? 24 : 100;
        $page = Challenge::query()
            ->visibleTo($viewer)
            ->when($filters['section'] ?? null, function (Builder $query, string $section) use ($viewer, $participating) {
                return match ($section) {
                    'public' => $query->whereIn('visibility', ['public', 'official'])->where('status', '!=', 'draft'),
                    'mine' => $query->where('creator_id', $viewer->id),
                    'invited' => $query->where('creator_id', '!=', $viewer->id)
                        ->whereHas('participants', $participating),
                    'club_team' => $query->where('creator_id', '!=', $viewer->id)
                        ->whereIn('visibility', ['club', 'team'])->whereDoesntHave('participants', $participating),
                };
            })
            ->with($this->relations($viewer))
            ->withCount(['participants as accepted_participants_count' => fn ($query) => $query->where('status', 'accepted'), 'comments'])
            ->when($filters['visibility'] ?? null, fn ($query, $value) => $query->where('visibility', $value))
            ->when($filters['sport_id'] ?? null, fn ($query, $value) => $query->where('sport_id', $value))
            ->when($filters['status'] ?? null, function ($query, $status) {
                match ($status) {
                    'draft' => $query->where('status', 'draft'),
                    'active' => $query->where('status', 'published')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today()),
                    'upcoming' => $query->where('status', 'published')->whereDate('starts_on', '>', today()),
                    'finished' => $query->where('status', 'published')->whereDate('ends_on', '<', today()),
                    'cancelled' => $query->where('status', 'cancelled'),
                };
            })
            ->orderByRaw("CASE WHEN status = 'published' AND starts_on <= ? AND ends_on >= ? THEN 0 WHEN starts_on > ? THEN 1 ELSE 2 END", [today(), today(), today()])
            ->when(($filters['section'] ?? null) === 'mine',
                fn (Builder $query) => $query->reorder()->orderByDesc('id'),
                fn (Builder $query) => $query->orderBy('starts_on')->orderByDesc('id'))
            ->simplePaginate($pageSize);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Challenge $challenge) => $this->challengeData($challenge, $viewer)),
            'meta' => $this->catalogs($viewer) + ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function show(Request $request, Challenge $challenge)
    {
        $this->assertVisible($challenge, $request->user());
        $challenge->load($this->relations($request->user()))->loadCount([
            'participants as accepted_participants_count' => fn ($query) => $query->where('status', 'accepted'),
            'comments',
        ]);

        return response()->json(['data' => $this->challengeData($challenge, $request->user(), true)]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedChallengeData($request);

        $user = $request->user();
        $this->authorizeCreationScope($user, $data);
        $invitees = User::query()->whereIn('id', $data['invitee_ids'] ?? [])->get();
        $recipients = $this->invitationRecipients($user, $data, $invitees);
        foreach ($recipients as $recipient) {
            $this->authorizeInvitee($user, $recipient, $data);
        }

        $newInvitees = collect();
        $challenge = IdempotentCreation::run($request, function () use ($data, $user, $recipients, &$newInvitees) {
            $challenge = Challenge::create([
                ...collect($data)->except('invitee_ids')->all(),
                'creator_id' => $user->id,
                'club_id' => $data['visibility'] === 'club' ? $data['club_id'] : null,
                'team_id' => $data['visibility'] === 'team' ? $data['team_id'] : null,
                'unit' => $data['unit'] ?? $this->defaultUnit($data['metric']),
                'checkin_slots' => $data['frequency'] === 'daily'
                    ? ($data['checkin_slots'] ?? ['anytime'])
                    : ['anytime'],
                'status' => $data['status'],
            ]);
            $challenge->participants()->create([
                'user_id' => $user->id,
                'invited_by' => $user->id,
                'status' => 'accepted',
                'responded_at' => now(),
                'joined_at' => now(),
            ]);
            if ($data['status'] === 'published') {
                $newInvitees = $this->syncInvitationParticipants($challenge, $user, $recipients);
            }

            return $challenge;
        }, fn (int $id) => Challenge::query()->where('creator_id', $user->id)->visibleTo($user)->findOrFail($id));

        if ($challenge->wasRecentlyCreated && $data['status'] === 'published') {
            $this->notifyInvitees($challenge, $user, $newInvitees);
        }

        $challenge->load($this->relations($user))->loadCount('comments');

        $headers = $challenge->wasRecentlyCreated ? [] : ['X-Idempotent-Replay' => 'true'];

        return response()->json(['data' => $this->challengeData($challenge, $user, true)], 201, $headers);
    }

    public function update(Request $request, Challenge $challenge)
    {
        abort_unless($this->canEdit($request->user(), $challenge), 403);

        $request->validate(['edit_version' => ['sometimes', 'string', 'size:64']]);
        $data = $this->validatedChallengeData($request);
        $this->authorizeCreationScope($request->user(), $data);
        $invitees = User::query()->whereIn('id', $data['invitee_ids'] ?? [])->get();
        $recipients = $this->invitationRecipients($request->user(), $data, $invitees);
        foreach ($recipients as $recipient) {
            $this->authorizeInvitee($request->user(), $recipient, $data);
        }

        $newInvitees = collect();
        $challenge = DB::transaction(function () use ($challenge, $data, $request, $recipients, &$newInvitees) {
            $challenge = Challenge::query()->lockForUpdate()->findOrFail($challenge->id);
            abort_unless($this->canEdit($request->user(), $challenge), 403);
            abort_if($this->isClosed($challenge), 422, __('challenges.errors.not_active'));
            if ($request->has('edit_version')) {
                abort_unless(hash_equals($this->editVersion($challenge), $request->input('edit_version')),
                    409, __('challenges.errors.changed'));
            }

            $challenge->update([
                ...collect($data)->except('invitee_ids')->all(),
                'club_id' => $data['visibility'] === 'club' ? $data['club_id'] : null,
                'team_id' => $data['visibility'] === 'team' ? $data['team_id'] : null,
                'unit' => $data['unit'] ?? $this->defaultUnit($data['metric']),
                'checkin_slots' => $data['frequency'] === 'daily'
                    ? ($data['checkin_slots'] ?? ['anytime'])
                    : ['anytime'],
            ]);

            if ($data['status'] === 'published') {
                $newInvitees = $this->syncInvitationParticipants($challenge, $request->user(), $recipients);
            } else {
                $challenge->participants()
                    ->where('user_id', '!=', $request->user()->id)
                    ->where('status', 'pending')
                    ->delete();
            }

            return $challenge;
        });

        if ($data['status'] === 'published') {
            $this->notifyInvitees($challenge, $request->user(), $newInvitees);
        }

        $challenge->load($this->relations($request->user()))->loadCount('comments');

        return response()->json(['data' => $this->challengeData($challenge, $request->user(), true)]);
    }

    public function destroy(Request $request, Challenge $challenge)
    {
        abort_unless($this->canDelete($request->user(), $challenge), 403);
        $challenge->delete();

        return response()->json(['data' => ['id' => $challenge->id, 'deleted' => true]]);
    }

    private function validatedChallengeData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:3000'],
            'sport_id' => ['nullable', 'integer', 'exists:sports,id'],
            'visibility' => ['required', Rule::in(Challenge::VISIBILITIES)],
            'club_id' => ['nullable', 'required_if:visibility,club', 'integer', 'exists:clubs,id'],
            'team_id' => ['nullable', 'required_if:visibility,team', 'integer', 'exists:teams,id'],
            'metric' => ['required', Rule::in(Challenge::METRICS)],
            'target_value' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'unit' => ['nullable', 'string', 'max:24'],
            'frequency' => ['required', Rule::in(Challenge::FREQUENCIES)],
            'checkin_slots' => ['nullable', 'array', 'min:1', 'max:4'],
            'checkin_slots.*' => ['string', 'distinct', Rule::in(['anytime', 'morning', 'midday', 'evening'])],
            'verification' => ['required', Rule::in(Challenge::VERIFICATIONS)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
            'invitee_ids' => ['nullable', 'array', 'max:100'],
            'invitee_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $data['status'] = filled($data['status'] ?? null) ? $data['status'] : 'published';

        return $data;
    }

    private function notifyInvitees(Challenge $challenge, User $user, $invitees): void
    {
        $invitees->where('id', '!=', $user->id)->each(fn (User $invitee) => AppNotification::sendLocalized(
            $invitee,
            'challenge.invitation',
            'challenges.notifications.invitation_title',
            'challenges.notifications.invitation_body',
            ['user' => $user->name, 'challenge' => $challenge->title],
            ['url' => route('auth.challenges.index'), 'deep_link' => 'airmius://challenges/'.$challenge->id, 'challenge_id' => $challenge->id],
        ));
    }

    private function invitationRecipients(User $creator, array $data, Collection $explicitInvitees): Collection
    {
        $recipients = $explicitInvitees;

        if ($data['visibility'] === 'club' && ! empty($data['club_id'])) {
            $clubMembers = User::query()
                ->whereHas('clubs', fn (Builder $query) => $query->whereKey((int) $data['club_id'])
                    ->where('club_user.membership_status', 'active'))
                ->get(['id', 'name', 'email', 'language', 'notification_channels', 'notification_quiet_time']);
            $recipients = $recipients->merge($clubMembers);
        }

        if ($data['visibility'] === 'team' && ! empty($data['team_id'])) {
            $teamMembers = User::query()
                ->whereHas('teams', fn (Builder $query) => $query->whereKey((int) $data['team_id']))
                ->get(['id', 'name', 'email', 'language', 'notification_channels', 'notification_quiet_time']);
            $recipients = $recipients->merge($teamMembers);
        }

        return $recipients
            ->where('id', '!=', $creator->id)
            ->unique('id')
            ->values();
    }

    private function syncInvitationParticipants(Challenge $challenge, User $creator, Collection $recipients): Collection
    {
        $recipientIds = $recipients->pluck('id')->unique()->values();

        $stalePendingParticipants = $challenge->participants()
            ->where('user_id', '!=', $creator->id)
            ->where('status', 'pending');
        if ($recipientIds->isNotEmpty()) {
            $stalePendingParticipants->whereNotIn('user_id', $recipientIds);
        }
        $stalePendingParticipants->delete();

        $newInviteeIds = collect();
        foreach ($recipients as $recipient) {
            $participant = $challenge->participants()->firstOrCreate(
                ['user_id' => $recipient->id],
                [
                    'invited_by' => $creator->id,
                    'status' => 'pending',
                ],
            );

            if ($participant->wasRecentlyCreated) {
                $newInviteeIds->push($recipient->id);
            }
        }

        return $recipients->whereIn('id', $newInviteeIds)->values();
    }

    public function join(Request $request, Challenge $challenge)
    {
        return $this->changeParticipation($request, $challenge, 'accepted', true);
    }

    public function respond(Request $request, Challenge $challenge)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'declined'])]]);

        return $this->changeParticipation($request, $challenge, $data['status'], false);
    }

    private function changeParticipation(Request $request, Challenge $challenge, string $status, bool $joining)
    {
        $user = $request->user();
        [$participant, $notify] = DB::transaction(function () use ($challenge, $user, $status, $joining) {
            $locked = Challenge::query()->lockForUpdate()->findOrFail($challenge->id);
            $this->assertVisible($locked, $user);
            abort_if($locked->status !== 'published' || $locked->ends_on->isBefore(today()), 422, __('challenges.errors.not_joinable'));
            abort_if($joining && $locked->visibility === 'invite_only', 403, __('challenges.errors.invitation_required'));

            $query = $locked->participants()->where('user_id', $user->id);
            $participant = $joining ? $query->firstOrNew(['user_id' => $user->id]) : $query->firstOrFail();
            if ($participant->status === $status) {
                return [$participant, false];
            }

            $leaving = $participant->status === 'accepted' && $status === 'declined';
            $participant->fill([
                'status' => $status,
                'responded_at' => now(),
                'joined_at' => $status === 'accepted' ? now() : null,
            ])->save();

            return [$participant, ! $leaving];
        });

        if ($notify && (int) $challenge->creator_id !== (int) $user->id) {
            AppNotification::sendLocalized(
                $challenge->creator_id,
                'challenge.response',
                $status === 'accepted' ? 'challenges.notifications.accepted_title' : 'challenges.notifications.declined_title',
                $status === 'accepted' ? 'challenges.notifications.accepted_body' : 'challenges.notifications.declined_body',
                ['user' => $request->user()->name, 'challenge' => $challenge->title],
                ['url' => route('auth.challenges.index'), 'deep_link' => 'airmius://challenges/'.$challenge->id, 'challenge_id' => $challenge->id],
            );
        }

        return response()->json(['data' => $this->participantData($participant->load('user'))]);
    }

    public function checkin(Request $request, Challenge $challenge, string $date)
    {
        // Serialize corrections with the invitation, editing and cancellation paths.
        return DB::transaction(function () use ($request, $challenge, $date) {
            $challenge = Challenge::query()->lockForUpdate()->findOrFail($challenge->id);
            $this->assertVisible($challenge, $request->user());
            $participant = $challenge->participants()->where('user_id', $request->user()->id)->where('status', 'accepted')->first();
            abort_unless($participant, 403, __('challenges.errors.participant_required'));
            abort_if($challenge->status !== 'published' || $challenge->ends_on->isBefore(today()), 422, __('challenges.errors.not_active'));
            abort_if($challenge->verification === 'automatic', 422, __('challenges.errors.automatic_only'));

            try {
                $checkinDate = CarbonImmutable::createFromFormat('Y-m-d', $date)->startOfDay();
            } catch (\Throwable) {
                throw ValidationException::withMessages(['date' => __('challenges.errors.invalid_date')]);
            }
            if ($checkinDate->format('Y-m-d') !== $date || $checkinDate->isBefore($challenge->starts_on) || $checkinDate->isAfter($challenge->ends_on) || $checkinDate->isAfter(today())) {
                throw ValidationException::withMessages(['date' => __('challenges.errors.invalid_date')]);
            }
            $checkinDate = $this->periodDate($challenge, $checkinDate);
            $data = $request->validate([
                'slot' => ['nullable', 'string', Rule::in($challenge->checkinSlots())],
                'completed' => ['sometimes', 'boolean'],
                'value' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
                'note' => ['nullable', 'string', 'max:1000'],
            ]);
            if (! isset($data['slot']) && $challenge->checkinSlots() !== ['anytime']) {
                throw ValidationException::withMessages(['slot' => __('validation.required', ['attribute' => 'slot'])]);
            }
            $completed = (bool) ($data['completed'] ?? true);
            if (array_key_exists('value', $data) && $data['value'] !== null) {
                $completed = (float) $data['value'] >= (float) $challenge->target_value;
            }

            $slot = $data['slot'] ?? 'anytime';
            $checkin = $challenge->checkins()
                ->whereDate('checkin_date', $checkinDate->toDateString())
                ->updateOrCreate(
                    ['user_id' => $request->user()->id, 'slot' => $slot],
                    [
                        'checkin_date' => $checkinDate->toDateString(),
                        'value' => $data['value'] ?? null,
                        'completed' => $completed,
                        'source' => 'manual',
                        ...array_intersect_key($data, ['note' => true]),
                    ],
                );

            return response()->json(['data' => $this->checkinData($checkin)]);
        });
    }

    public function comments(Request $request, Challenge $challenge)
    {
        $this->assertVisible($challenge, $request->user());
        $comments = $this->recentComments($challenge);

        return response()->json(['data' => $comments->map(fn ($comment) => $this->commentData($comment))]);
    }

    private function recentComments(Challenge $challenge): Collection
    {
        $comments = $challenge->comments()->with('user:id,name,profile_photo_path')
            ->latest('id')->limit(200)->get()->reverse()->values();
        $targetId = request()->integer('comment_id');
        if ($targetId && ! $comments->contains('id', $targetId)) {
            $target = $challenge->comments()->with('user:id,name,profile_photo_path')->find($targetId);
            if ($target) $comments->push($target);
        }

        return $comments->sortBy('id')->values();
    }

    public function comment(Request $request, Challenge $challenge)
    {
        $this->assertVisible($challenge, $request->user());
        abort_unless($challenge->participants()->where('user_id', $request->user()->id)->where('status', 'accepted')->exists(), 403, __('challenges.errors.participant_required'));
        $data = $request->validate(['content' => ['required', 'string', 'max:1500']]);
        $author = $request->user()->id;
        $comment = IdempotentCreation::run(
            $request,
            fn () => $challenge->comments()->create(['user_id' => $author, 'content' => $data['content']]),
            fn (int $id) => $challenge->comments()->where('user_id', $author)->findOrFail($id),
        );
        $comment->load('user:id,name,profile_photo_path');
        if (! $comment->wasRecentlyCreated) {
            return response()->json(['data' => $this->commentData($comment)], 201, ['X-Idempotent-Replay' => 'true']);
        }

        $recipients = $challenge->participants()->where('status', 'accepted')->where('user_id', '!=', $request->user()->id);
        if (in_array($challenge->visibility, ['club', 'team'], true)) {
            $members = $challenge->visibility === 'club'
                ? $challenge->club->users()->wherePivot('membership_status', 'active')
                : $challenge->team->users();
            $recipients->where(fn (Builder $query) => $query->where('user_id', $challenge->creator_id)
                ->orWhereIn('user_id', $members->select('users.id')->getQuery()));
        }
        $recipients->pluck('user_id')
            ->each(fn ($recipient) => AppNotification::sendLocalized(
                $recipient,
                'challenge.comment',
                'challenges.notifications.comment_title',
                'challenges.notifications.comment_body',
                ['user' => $request->user()->name, 'challenge' => $challenge->title],
                ['url' => route('auth.challenges.index', ['challenge_id' => $challenge->id, 'comment_id' => $comment->id]), 'deep_link' => 'airmius://challenges/'.$challenge->id.'?comment_id='.$comment->id, 'challenge_id' => $challenge->id, 'comment_id' => $comment->id],
            ));

        return response()->json(['data' => $this->commentData($comment)], 201);
    }

    public function cancel(Request $request, Challenge $challenge)
    {
        DB::transaction(function () use ($request, $challenge) {
            $current = Challenge::query()->lockForUpdate()->findOrFail($challenge->id);
            abort_unless($this->canCancel($request->user(), $current), 403);
            if ($current->status === 'cancelled') {
                return;
            }
            abort_if($current->status !== 'published' || $this->isClosed($current), 422, __('challenges.errors.not_active'));
            $current->update(['status' => 'cancelled']);
        });

        return response()->json(['data' => ['id' => $challenge->id, 'status' => 'cancelled']]);
    }

    private function relations(User $viewer): array
    {
        return [
            'creator:id,name,profile_photo_path', 'sport:id,name,slug', 'club:id,name', 'team:id,name,club_id',
            'participants.user:id,name,profile_photo_path',
            'checkins' => fn ($query) => $query->where('user_id', $viewer->id)->orderBy('checkin_date'),
        ];
    }

    // Include pending invitations, but not unrelated progress or comments. A timestamp
    // alone misses two edits made during the same second.
    private function editVersion(Challenge $challenge): string
    {
        return hash('sha256', json_encode([
            $challenge->id,
            $challenge->only($challenge->getFillable()),
            $challenge->participants->where('status', 'pending')->pluck('user_id')->sort()->values(),
        ], JSON_THROW_ON_ERROR));
    }

    private function challengeData(Challenge $challenge, User $viewer, bool $includeComments = false): array
    {
        $mine = $challenge->participants->firstWhere('user_id', $viewer->id);
        $myCheckins = $challenge->checkins->where('user_id', $viewer->id)->values();
        $slots = $challenge->checkinSlots();
        $periods = $this->periodCount($challenge) * count($slots);
        $completed = $myCheckins->where('completed', true)->count();
        $state = match (true) {
            $challenge->status === 'draft' => 'draft',
            $challenge->status === 'cancelled' => 'cancelled',
            $challenge->starts_on->isAfter(today()) => 'upcoming',
            $challenge->ends_on->isBefore(today()) => 'finished',
            default => 'active',
        };
        $editor = $this->canEdit($viewer, $challenge);
        $canEdit = $editor && ! $this->isClosed($challenge);
        // Pending invitations and declined responses are private to the editor and recipient.
        $participants = $challenge->participants->filter(fn ($person) => $editor
            || $person->status === 'accepted' || (int) $person->user_id === (int) $viewer->id);
        $payload = [
            'id' => $challenge->id,
            ...($canEdit ? ['edit_version' => $this->editVersion($challenge)] : []),
            'title' => $challenge->title,
            'description' => $challenge->description,
            'visibility' => $challenge->visibility,
            'metric' => $challenge->metric,
            'target_value' => $challenge->target_value,
            'unit' => $challenge->unit,
            'frequency' => $challenge->frequency,
            'checkin_slots' => $slots,
            'verification' => $challenge->verification,
            'starts_on' => $challenge->starts_on->toDateString(),
            'ends_on' => $challenge->ends_on->toDateString(),
            'status' => $challenge->status,
            'state' => $state,
            'creator' => $challenge->creator,
            'sport' => $challenge->sport,
            'club' => $challenge->club,
            'team' => $challenge->team,
            'participants' => $participants->map(fn ($participant) => $this->participantData($participant))->values(),
            'participants_count' => (int) ($challenge->accepted_participants_count ?? $challenge->participants->where('status', 'accepted')->count()),
            'comments_count' => (int) ($challenge->comments_count ?? 0),
            'my_participation' => $mine ? $this->participantData($mine) : null,
            'my_checkins' => $myCheckins->map(fn ($checkin) => $this->checkinData($checkin))->values(),
            'checkin_today' => today()->toDateString(),
            'week_start' => CarbonImmutable::MONDAY,
            'progress' => ['completed' => $completed, 'total' => $periods, 'percentage' => $periods > 0 ? min(100, (int) round($completed / $periods * 100)) : 0],
            'can_join' => (! $mine || $mine->status === 'declined') && $challenge->visibility !== 'invite_only' && $challenge->status === 'published' && ! $challenge->ends_on->isBefore(today()),
            'can_checkin' => $mine?->status === 'accepted' && $state === 'active' && $challenge->verification !== 'automatic',
            'can_comment' => $mine?->status === 'accepted',
            'can_cancel' => in_array($state, ['active', 'upcoming'], true) && $this->canCancel($viewer, $challenge),
            'can_edit' => $canEdit,
            'can_delete' => $editor,
            'can_publish' => $canEdit && $challenge->status === 'draft',
        ];
        if ($includeComments) {
            $payload['comments'] = $this->recentComments($challenge)->map(fn ($comment) => $this->commentData($comment));
        }

        return $payload;
    }

    private function participantData(ChallengeParticipant $participant): array
    {
        return [
            'id' => $participant->id,
            'user' => $participant->user ? ['id' => $participant->user->id, 'name' => $participant->user->name, 'profile_photo_url' => $participant->user->profile_photo_url] : null,
            'status' => $participant->status,
            'joined_at' => $participant->joined_at?->toIso8601String(),
        ];
    }

    private function checkinData($checkin): array
    {
        return ['id' => $checkin->id, 'date' => $checkin->checkin_date->toDateString(), 'slot' => $checkin->slot ?: 'anytime', 'value' => $checkin->value, 'completed' => $checkin->completed, 'source' => $checkin->source, 'note' => $checkin->note];
    }

    private function commentData($comment): array
    {
        return ['id' => $comment->id, 'content' => $comment->content, 'created_at' => $comment->created_at?->toIso8601String(), 'user' => ['id' => $comment->user->id, 'name' => $comment->user->name, 'profile_photo_url' => $comment->user->profile_photo_url]];
    }

    private function assertVisible(Challenge $challenge, User $user): void
    {
        abort_unless(Challenge::query()->visibleTo($user)->whereKey($challenge->id)->exists(), 404);
    }

    private function canPublishPublic(User $user): bool
    {
        return $user->hasAnyRole(Roles::FULL_ACCESS) || $user->can('community.moderate');
    }

    private function authorizeCreationScope(User $user, array $data): void
    {
        if ($data['visibility'] === 'official') {
            abort_unless($user->hasAnyRole(Roles::FULL_ACCESS), 403, __('challenges.errors.official_forbidden'));
        }
        if ($data['visibility'] === 'public') {
            abort_unless($this->canPublishPublic($user), 403, __('challenges.errors.public_forbidden'));
        }
        if (in_array($data['visibility'], ['club', 'team'], true) && $this->canPublishPublic($user)) {
            return;
        }
        if ($data['visibility'] === 'club') {
            abort_unless($this->canManageClub($user, (int) $data['club_id']), 403, __('challenges.errors.club_forbidden'));
        }
        if ($data['visibility'] === 'team') {
            abort_unless($this->canManageTeam($user, (int) $data['team_id']), 403, __('challenges.errors.team_forbidden'));
        }
    }

    private function authorizeInvitee(User $creator, User $invitee, array $data): void
    {
        abort_if($creator->hasBlocked($invitee) || $creator->isBlockedBy($invitee), 422, __('challenges.errors.invitee_forbidden'));
        if ($data['visibility'] === 'club') {
            abort_unless($invitee->clubs()->whereKey((int) $data['club_id'])->wherePivot('membership_status', 'active')->exists(), 422, __('challenges.errors.invitee_forbidden'));
        }
        if ($data['visibility'] === 'team') {
            abort_unless($invitee->teams()->whereKey((int) $data['team_id'])->exists(), 422, __('challenges.errors.invitee_forbidden'));
        }
        if ($data['visibility'] === 'invite_only') {
            $sharedTeam = $creator->teams()->whereHas('users', fn (Builder $query) => $query->where('users.id', $invitee->id))->exists();
            $sharedClub = $creator->clubs()->whereHas('users', fn (Builder $query) => $query->where('users.id', $invitee->id))->exists();
            abort_unless($creator->isFriendsWith($invitee) || $sharedTeam || $sharedClub, 422, __('challenges.errors.invitee_forbidden'));
        }
    }

    private function canManageClub(User $user, int $clubId): bool
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        $club = Club::query()->find($clubId);

        return $club
            ? ClubPermissions::allows($club, $user, ClubPermissions::EVENTS_EDIT)
            : false;
    }

    private function canManageTeam(User $user, int $teamId): bool
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        $team = Team::query()->find($teamId);

        return $team && (
            ClubPermissions::allowsForTeam($team, $user, ClubPermissions::EVENTS_EDIT)
            || (! ClubPermissions::explicitlyDenies($team->club, $user, ClubPermissions::EVENTS_EDIT)
                && $team->users()
                    ->where('users.id', $user->id)
                    ->wherePivotIn('role', TeamRoles::TEAM_STAFF_ROLES)
                    ->exists())
        );
    }

    private function canCancel(User $user, Challenge $challenge): bool
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        return match ($challenge->visibility) {
            'club' => $this->canPublishPublic($user) || ($challenge->club_id && $this->canManageClub($user, (int) $challenge->club_id)),
            'team' => $this->canPublishPublic($user) || ($challenge->team_id && $this->canManageTeam($user, (int) $challenge->team_id)),
            'public' => $this->canPublishPublic($user) || (int) $challenge->creator_id === (int) $user->id,
            'official' => false,
            default => (int) $challenge->creator_id === (int) $user->id,
        };
    }

    private function canEdit(User $user, Challenge $challenge): bool
    {
        if ($user->hasAnyRole(Roles::FULL_ACCESS)) {
            return true;
        }

        return match ($challenge->visibility) {
            'club' => $this->canPublishPublic($user) || ($challenge->club_id && $this->canManageClub($user, (int) $challenge->club_id)),
            'team' => $this->canPublishPublic($user) || ($challenge->team_id && $this->canManageTeam($user, (int) $challenge->team_id)),
            'public' => $this->canPublishPublic($user) || (int) $challenge->creator_id === (int) $user->id,
            'official' => false,
            default => (int) $challenge->creator_id === (int) $user->id,
        };
    }

    private function canDelete(User $user, Challenge $challenge): bool
    {
        return $this->canEdit($user, $challenge);
    }

    private function catalogs(User $user): array
    {
        $platform = $this->canPublishPublic($user);
        $clubs = Club::query();
        $teams = Team::query();
        if (! $platform) {
            $clubs->where(fn ($query) => $query->where('owner_id', $user->id)
                ->orWhereIn('id', $user->clubs()->select('clubs.id')));
            $teams->where(fn ($query) => $query->whereIn('club_id', (clone $clubs)->select('id'))
                ->orWhereIn('id', $user->teams()->select('teams.id')));
        }

        return [
            'sports' => Sport::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug']),
            'friends' => $user->friendships()->with('friend:id,name,profile_photo_path')->get()->map(fn ($friendship) => ['id' => $friendship->friend->id, 'name' => $friendship->friend->name, 'profile_photo_url' => $friendship->friend->profile_photo_url])->values(),
            'people' => $this->inviteablePeople($user),
            'clubs' => $clubs->get(['id', 'name'])->map(fn ($club) => ['id' => $club->id, 'name' => $club->name, 'can_create' => $platform || $this->canManageClub($user, $club->id)])->values(),
            'teams' => $teams->get(['id', 'name'])->map(fn ($team) => ['id' => $team->id, 'name' => $team->name, 'can_create' => $platform || $this->canManageTeam($user, $team->id)])->values(),
            'metrics' => Challenge::METRICS,
            'frequencies' => Challenge::FREQUENCIES,
            'visibilities' => Challenge::VISIBILITIES,
            'can_create_public' => $platform,
            'can_create_official' => $user->hasAnyRole(Roles::FULL_ACCESS),
        ];
    }

    private function inviteablePeople(User $user)
    {
        $friendIds = $user->friendships()->pluck('friend_id');
        $clubMemberIds = User::query()
            ->whereHas('clubs', fn (Builder $query) => $query->whereIn('clubs.id', $user->clubs()->select('clubs.id')))
            ->whereKeyNot($user->id)
            ->pluck('id');
        $teamMemberIds = User::query()
            ->whereHas('teams', fn (Builder $query) => $query->whereIn('teams.id', $user->teams()->select('teams.id')))
            ->whereKeyNot($user->id)
            ->pluck('id');

        return User::query()
            ->whereKey($friendIds->merge($clubMemberIds)->merge($teamMemberIds)->unique()->values())
            ->orderBy('name')
            ->get(['id', 'name', 'profile_photo_path'])
            ->map(fn (User $person) => [
                'id' => $person->id,
                'name' => $person->name,
                'profile_photo_url' => $person->profile_photo_url,
            ])
            ->values();
    }

    private function defaultUnit(string $metric): string
    {
        return match ($metric) {
            'steps' => 'Schritte', 'distance_meters' => 'm', 'duration_minutes' => 'Minuten',
            'sessions' => 'Einheiten', 'repetitions' => 'Wiederholungen', 'calories' => 'kcal', default => '',
        };
    }

    private function periodDate(Challenge $challenge, CarbonImmutable $date): CarbonImmutable
    {
        if ($challenge->frequency === 'once') {
            return CarbonImmutable::parse($challenge->starts_on);
        }
        if ($challenge->frequency === 'weekly') {
            $week = $date->startOfWeek(CarbonImmutable::MONDAY);

            return $week->isBefore($challenge->starts_on) ? CarbonImmutable::parse($challenge->starts_on) : $week;
        }

        return $date;
    }

    private function isClosed(Challenge $challenge): bool
    {
        return $challenge->status === 'cancelled'
            || ($challenge->status === 'published' && $challenge->ends_on->isBefore(today()));
    }

    private function periodCount(Challenge $challenge): int
    {
        $first = CarbonImmutable::instance($challenge->starts_on);
        $last = CarbonImmutable::instance($challenge->ends_on)->min(today());
        // Cancellation is terminal. Do not keep adding missed days to a frozen result.
        if ($challenge->status === 'cancelled' && $challenge->updated_at) {
            $last = $last->min($challenge->updated_at->copy()->startOfDay());
        }
        if ($last->isBefore($first)) {
            return 0;
        }
        if ($challenge->frequency === 'weekly') {
            // The first partial week and each following Monday are separate periods.
            $firstWeek = $first->startOfWeek(CarbonImmutable::MONDAY);
            $lastWeek = $last->startOfWeek(CarbonImmutable::MONDAY);

            return 1 + (int) $firstWeek->diffInWeeks($lastWeek);
        }

        return $challenge->frequency === 'once' ? 1 : (int) $first->diffInDays($last) + 1;
    }
}
