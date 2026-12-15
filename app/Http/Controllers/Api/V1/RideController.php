<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\Event;
use App\Models\Ride;
use App\Models\Team;
use App\Models\User;
use App\Services\RideAddressService;
use App\Services\RideAudience;
use App\Services\RidePricingService;
use App\Services\RideService;
use App\Support\AppNotification;
use App\Support\Roles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RideController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private RideService $service) {}

    public function show(Request $request, Ride $ride): JsonResponse
    {
        $this->authorize('view', $ride);

        return response()->json(['data' => $this->freshRideData($ride, $request->user())]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Ride::class);

        $user = $request->user();
        $audience = RideAudience::forUser($user);
        $clubIds = $audience->clubIds;
        $teamIds = $audience->teamIds;

        $rides = Ride::query()
            ->with(Ride::detailsFor($user))
            ->when(! $this->canManageAllRides($user), fn ($query) => $audience->restrict($query, $user))
            ->tap(fn ($query) => app(RideAddressService::class)->filter($query, $request))
            ->orderBy('departure_time')
            ->latest('id')
            ->get()
            ->filter(fn (Ride $ride) => app(RideAddressService::class)->matchesRadius($ride, $request))
            ->map(fn (Ride $ride) => $this->rideData($ride, $user, $audience))
            ->values();

        return response()->json([
            'data' => [
                'rides' => $rides,
                'pricing_catalog' => app(RidePricingService::class)->catalog($user),
                'clubs' => Club::query()
                    ->whereIn('id', $clubIds)
                    ->select(['id', 'name'])
                    ->orderBy('name')
                    ->get(),
                'teams' => Team::query()
                    ->whereIn('id', $teamIds)
                    ->select(['id', 'name', 'club_id'])
                    ->orderBy('name')
                    ->get(),
                'events' => $this->visibleEvents($user),
                'visibilities' => Ride::VISIBILITIES,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Ride::class);

        $data = $this->validatedRideData($request);
        $ride = $this->service->create($request->user(), $data);

        return response()->json([
            ...$this->responseContract('ride_created'),
            'data' => $this->freshRideData($ride, $request->user()),
        ], 201);
    }

    public function update(Request $request, Ride $ride): JsonResponse
    {
        $this->authorize('update', $ride);

        $data = $this->validatedRideData($request);
        abort_if(
            (int) $data['seats'] < $ride->acceptedUsers()->count(),
            422,
            'ride_seats_below_participants',
        );

        $this->service->update($ride, [
            ...$data,
            'club_id' => in_array($data['visibility'], ['club', 'team'], true)
                ? ($data['club_id'] ?? null)
                : null,
            'team_id' => $data['visibility'] === 'team' ? ($data['team_id'] ?? null) : null,
        ]);

        $ride->load('activeUsers');
        $this->notifyParticipants(
            $ride,
            'ride.updated',
            'rides.notifications.updated_title',
            'rides.notifications.updated_body',
            ['from' => $ride->from, 'to' => $ride->to],
            [
                'ride_id' => $ride->id,
                'url' => route('auth.rides.index'),
            ],
            $request->user()->id,
        );

        return response()->json([
            ...$this->responseContract('ride_updated'),
            'data' => $this->freshRideData($ride, $request->user()),
        ]);
    }

    public function join(Request $request, Ride $ride): JsonResponse
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
            'price_version' => ['nullable', 'integer', 'min:0'],
            'price_acknowledged' => ['nullable', 'boolean'],
        ]);
        $ride->loadMissing('users:id,name');
        $user = $request->user();
        $accepted = $ride->users
            ->filter(fn (User $member) => $member->pivot?->status === Ride::MEMBER_STATUS_ACCEPTED);
        $ownPivot = $ride->users->firstWhere('id', $user->id)?->pivot;
        $joinState = $this->resolveJoinState(
            $ride,
            $user,
            $accepted->count(),
            (int) $ride->driver_id === (int) $user->id,
            $ownPivot?->status === Ride::MEMBER_STATUS_ACCEPTED,
            $ownPivot?->status === Ride::MEMBER_STATUS_REQUESTED,
        );

        abort_unless($joinState['can_join'], 422, $joinState['join_block_reason'] ?? 'unavailable');

        $result = $this->service->requestToJoin($ride, $user, $data['message'] ?? null, isset($data['price_version']) ? (int) $data['price_version'] : null, (bool) ($data['price_acknowledged'] ?? false));
        abort_if(in_array($result, [RideService::RESULT_FULL, RideService::RESULT_PAST, RideService::RESULT_NOT_ALLOWED], true), 422, $result);
        abort_unless(
            in_array($result, [
                RideService::RESULT_REQUESTED,
                RideService::RESULT_ALREADY_JOINED,
                RideService::RESULT_ALREADY_REQUESTED,
            ], true),
            422,
            'unavailable',
        );

        if ($result === RideService::RESULT_REQUESTED) {
            AppNotification::sendLocalized(
                $ride->driver_id,
                'ride.requested',
                'rides.notifications.requested_title',
                'rides.notifications.requested_body',
                ['name' => $user->name, 'from' => $ride->from, 'to' => $ride->to],
                [
                    'ride_id' => $ride->id,
                    'url' => route('auth.rides.index'),
                ],
            );
        }

        return response()->json([
            ...$this->responseContract($result),
            'data' => $this->freshRideData($ride, $user),
        ]);
    }

    public function confirmPrice(Request $request, Ride $ride): JsonResponse
    {
        $this->authorize('view', $ride);
        $data = $request->validate(['price_version' => ['required', 'integer', 'min:0'], 'price_acknowledged' => ['required', 'accepted']]);
        if ($this->service->confirmPrice($ride, $request->user(), (int) $data['price_version'])) {
            AppNotification::sendLocalized($ride->driver_id, 'ride.price_confirmed', 'ride_pricing.confirmed_title', 'ride_pricing.confirmed_body', ['name' => $request->user()->name], ['ride_id' => $ride->id]);
        }

        return response()->json(['message' => 'price_confirmed', 'data' => $this->freshRideData($ride, $request->user())]);
    }

    public function leave(Request $request, Ride $ride): JsonResponse
    {
        $user = $request->user();
        abort_if((int) $ride->driver_id === (int) $user->id, 422, 'driver_cannot_leave');

        $status = $this->service->detachParticipant($ride, $user);
        abort_if($status === null, 422, 'not_a_participant');
        abort_unless(in_array($status, Ride::ACTIVE_STATUSES, true), 422, 'membership_action_unavailable');

        $wasAccepted = $status === Ride::MEMBER_STATUS_ACCEPTED;

        if ($wasAccepted) {
            AppNotification::sendLocalized(
                $ride->driver_id,
                'ride.left',
                'rides.notifications.left_title',
                'rides.notifications.left_body',
                ['name' => $user->name, 'from' => $ride->from, 'to' => $ride->to],
                [
                    'ride_id' => $ride->id,
                    'url' => route('auth.rides.index'),
                ],
            );
        }

        $messageKey = $wasAccepted ? 'ride_left' : 'ride_request_withdrawn';

        return response()->json([
            ...$this->responseContract($messageKey),
            'data' => $user->can('view', $ride) ? $this->freshRideData($ride, $user) : null,
        ]);
    }

    public function approveRequest(Request $request, Ride $ride, User $user): JsonResponse
    {
        $this->authorize('update', $ride);

        $result = $this->service->approveRequest($ride, $user);
        abort_if(in_array($result, [RideService::RESULT_FULL, RideService::RESULT_PAST, RideService::RESULT_NOT_ALLOWED], true), 422, $result);
        abort_unless($result === RideService::RESULT_APPROVED, 422, 'request_not_found');

        AppNotification::sendLocalized(
            $user,
            'ride.request_approved',
            'rides.notifications.approved_title',
            'rides.notifications.approved_body',
            ['from' => $ride->from, 'to' => $ride->to],
            [
                'ride_id' => $ride->id,
                'url' => route('auth.rides.index'),
            ],
        );

        return response()->json([
            ...$this->responseContract('request_approved'),
            'data' => $this->freshRideData($ride, $request->user()),
        ]);
    }

    public function rejectRequest(Request $request, Ride $ride, User $user): JsonResponse
    {
        $this->authorize('update', $ride);
        $mayNotify = $user->can('view', $ride);
        abort_unless($this->service->rejectRequest($ride, $user), 422, 'request_not_found');

        if ($mayNotify) {
            AppNotification::sendLocalized(
                $user,
                'ride.request_rejected',
                'rides.notifications.rejected_title',
                'rides.notifications.rejected_body',
                ['from' => $ride->from, 'to' => $ride->to],
                [
                    'ride_id' => $ride->id,
                    'url' => route('auth.rides.index'),
                ],
            );
        }

        return response()->json([
            ...$this->responseContract('request_rejected'),
            'data' => $this->freshRideData($ride, $request->user()),
        ]);
    }

    public function removeMember(Request $request, Ride $ride, User $user): JsonResponse
    {
        $this->authorize('update', $ride);
        $mayNotify = $user->can('view', $ride);
        abort_if((int) $user->id === (int) $ride->driver_id, 422, 'driver_cannot_be_removed');

        $status = $this->service->detachParticipant($ride, $user, acceptedOnly: true);
        abort_unless($status === Ride::MEMBER_STATUS_ACCEPTED, 422, 'accepted_member_not_found');

        if ($mayNotify) {
            AppNotification::sendLocalized(
                $user,
                'ride.member_removed',
                'rides.notifications.removed_title',
                'rides.notifications.removed_body',
                ['from' => $ride->from, 'to' => $ride->to],
                [
                    'ride_id' => $ride->id,
                    'url' => route('auth.rides.index'),
                ],
            );
        }

        return response()->json([
            ...$this->responseContract('member_removed'),
            'data' => $this->freshRideData($ride, $request->user()),
        ]);
    }

    public function destroy(Request $request, Ride $ride): JsonResponse
    {
        $this->authorize('delete', $ride);

        $participants = $ride->users()
            ->where('users.id', '!=', $ride->driver_id)
            ->wherePivotIn('status', [Ride::MEMBER_STATUS_REQUESTED, Ride::MEMBER_STATUS_ACCEPTED])
            ->get();

        foreach ($participants as $participant) {
            if ($participant->cannot('view', $ride)) {
                continue;
            }
            AppNotification::sendLocalized(
                $participant,
                'ride.deleted',
                'rides.notifications.deleted_title',
                'rides.notifications.deleted_body',
                ['from' => $ride->from, 'to' => $ride->to],
                [
                    'ride_id' => $ride->id,
                    'url' => route('auth.rides.index'),
                ],
            );
        }

        $ride->delete();

        return response()->json($this->responseContract('ride_deleted'));
    }

    private function freshRideData(Ride $ride, User $user): array
    {
        return $this->rideData($ride->fresh(Ride::detailsFor($user)), $user);
    }

    private function rideData(Ride $ride, User $user, ?RideAudience $audience = null): array
    {
        $accepted = $ride->users
            ->filter(fn (User $member) => $member->pivot?->status === Ride::MEMBER_STATUS_ACCEPTED)
            ->values();
        $pending = $ride->users
            ->filter(fn (User $member) => $member->pivot?->status === Ride::MEMBER_STATUS_REQUESTED)
            ->values();
        $ownPivot = $ride->users->firstWhere('id', $user->id)?->pivot;
        $isDriver = (int) $ride->driver_id === (int) $user->id;
        $isJoined = $ownPivot?->status === Ride::MEMBER_STATUS_ACCEPTED;
        $hasPending = $ownPivot?->status === Ride::MEMBER_STATUS_REQUESTED;
        $canUpdate = $user->can('update', $ride);
        $canSeePrivate = $isDriver || $isJoined || $canUpdate;
        $joinState = $this->resolveJoinState(
            $ride,
            $user,
            $accepted->count(),
            $isDriver,
            $isJoined,
            $hasPending,
            $audience,
        );

        return [
            'id' => $ride->id,
            'club_id' => $ride->club_id,
            'team_id' => $ride->team_id,
            'club' => $ride->club ? ['id' => $ride->club->id, 'name' => $ride->club->name] : null,
            'team' => $ride->team ? ['id' => $ride->team->id, 'name' => $ride->team->name] : null,
            'event_id' => $ride->event?->id,
            'event' => $ride->event ? [
                'id' => $ride->event->id,
                'title' => $ride->event->title,
                'start_time' => $ride->event->start_time?->toIso8601String(),
            ] : null,
            'driver_id' => $ride->driver_id,
            'driver' => $ride->driver ? ['id' => $ride->driver->id, 'name' => $ride->driver->name] : null,
            'visibility' => $ride->visibility,
            'from' => $ride->from,
            'to' => $ride->to,
            ...app(RideAddressService::class)->payload($ride, $canSeePrivate),
            'pickup_name' => $ride->pickup_name,
            'pickup_street' => $canSeePrivate ? $ride->pickup_street : null,
            'pickup_house_number' => $canSeePrivate ? $ride->pickup_house_number : null,
            'pickup_postal_code' => $ride->pickup_postal_code,
            'pickup_city' => $ride->pickup_city,
            'pickup_country' => $ride->pickup_country,
            'pickup_note' => $canSeePrivate ? $ride->pickup_note : null,
            'pickup_public_label' => $this->pickupPublicLabel($ride),
            'pickup_private_label' => $canSeePrivate ? $this->pickupPrivateLabel($ride) : null,
            'departure_time' => $ride->departure_time?->toIso8601String(),
            'seats' => (int) $ride->seats,
            'contact_details' => $canSeePrivate ? $ride->contact_details : null,
            'users' => $canSeePrivate ? $accepted->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'can_remove' => $canUpdate && (int) $member->id !== (int) $ride->driver_id,
            ])->values() : [],
            'participants_count' => $accepted->count(),
            'available_seats' => max(0, (int) $ride->seats - $accepted->count()),
            'pending_requests' => $isDriver ? $pending->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'message' => $member->pivot?->message,
                'price_confirmation_required' => (bool) $member->pivot?->price_confirmation_required,
                'requested_at' => $member->pivot?->created_at?->toIso8601String(),
            ])->values() : [],
            'pricing' => app(RidePricingService::class)->payload($ride, $ownPivot),
            'is_driver' => $isDriver,
            'is_joined' => $isJoined,
            'has_pending_request' => $hasPending,
            'can_join' => $joinState['can_join'],
            'join_block_reason' => $joinState['join_block_reason'],
            'can_update' => $canUpdate,
            'can_delete' => $user->can('delete', $ride),
        ];
    }

    private function validatedRideData(Request $request): array
    {
        $data = $request->validate([
            'visibility' => ['required', Rule::in(Ride::VISIBILITIES)],
            'club_id' => ['nullable', 'integer', Rule::exists('clubs', 'id')],
            'team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')],
            'from' => ['required', 'string', 'max:255', 'different:to'],
            'to' => ['required', 'string', 'max:255', 'different:from'],
            'pickup_name' => ['nullable', 'string', 'max:255'],
            'pickup_street' => ['nullable', 'string', 'max:255'],
            'pickup_house_number' => ['nullable', 'string', 'max:40'],
            'pickup_postal_code' => ['nullable', 'string', 'max:30'],
            'pickup_city' => ['nullable', 'string', 'max:255'],
            'pickup_country' => ['nullable', 'string', 'size:2'],
            'pickup_note' => ['nullable', 'string', 'max:500'],
            'departure_time' => ['required', 'date', 'after_or_equal:'.now()->addMinutes(10)->toDateTimeString()],
            'seats' => ['required', 'integer', 'min:1', 'max:20'],
            'contact_details' => ['nullable', 'string', 'max:1000'],
        ]);

        $request->validate([
            'club_id' => [$data['visibility'] === 'club' ? 'required' : 'nullable'],
            'team_id' => [$data['visibility'] === 'team' ? 'required' : 'nullable'],
        ]);

        $audience = RideAudience::forUser($request->user());
        $clubIds = $audience->clubIds;
        $teamIds = $audience->teamIds;

        abort_if(! empty($data['club_id']) && ! $clubIds->contains((int) $data['club_id']), 403);
        abort_if(! empty($data['team_id']) && ! $teamIds->contains((int) $data['team_id']), 403);

        if (! empty($data['team_id'])) {
            $team = Team::query()->select(['id', 'club_id'])->findOrFail($data['team_id']);
            abort_if(! empty($data['club_id']) && (int) $data['club_id'] !== (int) $team->club_id, 422, 'team_club_mismatch');
            $data['club_id'] = $team->club_id;
        }

        if (! empty($data['event_id'])) {
            $event = Event::query()->visibleTo($request->user())->find($data['event_id']);
            abort_unless($event, 403);
            abort_if(! empty($data['club_id']) && (int) $data['club_id'] !== (int) $event->club_id, 422, 'event_context_mismatch');
            abort_if(! empty($data['team_id']) && (int) $data['team_id'] !== (int) $event->team_id, 422, 'event_context_mismatch');
        }

        if (isset($data['pickup_country'])) {
            $data['pickup_country'] = strtoupper((string) $data['pickup_country']);
        }

        return [...$data, ...app(RideAddressService::class)->validate($request), ...app(RidePricingService::class)->validate($request)];
    }

    private function visibleEvents(User $user)
    {
        return Event::query()
            ->visibleTo($user)
            ->where('status', 'scheduled')
            ->where('start_time', '>=', now()->subDay())
            ->select(['id', 'title', 'start_time', 'club_id', 'team_id'])
            ->orderBy('start_time')
            ->limit(200)
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'start_time' => $event->start_time?->toIso8601String(),
                'club_id' => $event->club_id,
                'team_id' => $event->team_id,
            ]);
    }

    private function canManageAllRides(User $user): bool
    {
        return $user->hasAnyRole(Roles::FULL_ACCESS)
            || $user->can('system.manage')
            || $user->can('rides.manage');
    }

    private function resolveJoinState(
        Ride $ride,
        User $user,
        int $acceptedCount,
        bool $isDriver,
        bool $isJoined,
        bool $hasPending,
        ?RideAudience $audience = null,
    ): array {
        $canJoinByPolicy = $user->can('join', [$ride, $audience]);
        $full = $acceptedCount >= (int) $ride->seats;
        $past = (bool) $ride->departure_time && now()->gt($ride->departure_time);
        $canJoin = $canJoinByPolicy && ! $isDriver && ! $isJoined && ! $hasPending && ! $full && ! $past;

        return [
            'can_join' => $canJoin,
            'join_block_reason' => $canJoin ? null : match (true) {
                $isDriver => 'driver',
                $isJoined => 'already_joined',
                $hasPending => 'pending_request',
                $full => 'full',
                $past => 'past',
                ! $canJoinByPolicy => 'not_allowed',
                default => 'unavailable',
            },
        ];
    }

    private function pickupPublicLabel(Ride $ride): ?string
    {
        $parts = array_filter([
            $ride->pickup_name,
            trim(implode(' ', array_filter([$ride->pickup_postal_code, $ride->pickup_city]))),
        ]);

        return $parts ? implode(' - ', $parts) : null;
    }

    private function pickupPrivateLabel(Ride $ride): ?string
    {
        $parts = array_filter([
            $ride->pickup_name,
            trim(implode(' ', array_filter([$ride->pickup_street, $ride->pickup_house_number]))),
            trim(implode(' ', array_filter([$ride->pickup_postal_code, $ride->pickup_city]))),
            $ride->pickup_country,
            $ride->pickup_note,
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    private function notifyParticipants(
        Ride $ride,
        string $type,
        string $titleKey,
        string $bodyKey,
        array $replace,
        array $data,
        ?int $excludeUserId = null,
    ): void {
        foreach ($ride->activeUsers as $participant) {
            if ((int) $participant->id === (int) $excludeUserId || $participant->cannot('view', $ride)) {
                continue;
            }

            AppNotification::sendLocalized($participant, $type, $titleKey, $bodyKey, $replace, $data);
        }
    }

    /** @return array{message: string, message_text: string} */
    private function responseContract(string $messageKey): array
    {
        $translationKey = 'rides.responses.'.$messageKey;
        $messageText = __($translationKey);

        return [
            'message' => $messageKey,
            'message_text' => $messageText === $translationKey ? $messageKey : $messageText,
        ];
    }
}
