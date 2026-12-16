<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SportMatchingResource;
use App\Models\Sport;
use App\Models\SportMatching;
use App\Models\SportMatchingApplication;
use App\Models\SportMatchingAttendance;
use App\Models\Team;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ChatService;
use App\Support\AppNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SportMatchingController extends Controller
{
    public function __construct(private readonly ChatService $chatService) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'matching_id' => ['nullable', 'integer', 'min:1'],
            'mode' => ['nullable', Rule::in(SportMatching::MODES)],
            'sport_id' => ['nullable', 'integer', 'exists:sports,id'],
            'city' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:120'],
            'radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'skill_level' => ['nullable', Rule::in(SportMatching::SKILL_LEVELS)],
            'status' => ['nullable', Rule::in(SportMatching::STATUSES)],
            'starts_from' => ['nullable', 'date'],
            'starts_before' => ['nullable', 'date', Rule::when($request->filled('starts_from'), 'after:starts_from')],
        ]);

        $query = SportMatching::query()
            ->when($filters['matching_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->with(['user:id,name,profile_photo_path', 'sport:id,name,slug', 'team.club', 'applications.user', 'applications.team', 'applications.attendance', 'attendances'])
            ->withCount([
                'applications',
                'applications as accepted_count' => fn ($q) => $q->where('status', 'accepted'),
            ])
            ->addSelect([
                'my_application' => SportMatchingApplication::query()
                    ->select('status')
                    ->whereColumn('sport_matching_id', 'sport_matchings.id')
                    ->where('user_id', $request->user()->id)
                    ->limit(1),
            ])
            ->whereDoesntHave('dismissals', fn ($q) => $q->where('user_id', $request->user()->id))
            ->whereNotIn('user_id', UserBlock::query()->select('blocked_user_id')->where('user_id', $request->user()->id))
            ->whereNotIn('user_id', UserBlock::query()->select('user_id')->where('blocked_user_id', $request->user()->id))
            ->when($filters['mode'] ?? null, fn ($q, $value) => $q->where('mode', $value))
            ->when($filters['sport_id'] ?? null, fn ($q, $value) => $q->where('sport_id', $value))
            ->when($filters['location'] ?? $filters['city'] ?? null, function ($q, $value) {
                $q->where(function ($query) use ($value) {
                    $query->where('city', 'like', '%'.$value.'%')
                        ->orWhere('postal_code', 'like', '%'.$value.'%')
                        ->orWhere('location_name', 'like', '%'.$value.'%');
                });
            })
            ->when($filters['postal_code'] ?? null, fn ($q, $value) => $q->where('postal_code', 'like', '%'.$value.'%'))
            ->when($filters['skill_level'] ?? null, fn ($q, $value) => $q->whereIn('skill_level', [$value, 'all']))
            ->forListing($request->user()->id, $filters['status'] ?? null)
            ->startingBetween($filters);

        if (isset($filters['latitude'], $filters['longitude'])) {
            $lat = (float) $filters['latitude'];
            $lng = (float) $filters['longitude'];
            $cosine = 'cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))';
            $clamped = DB::getDriverName() === 'sqlite'
                ? 'min(1, max(-1, '.$cosine.'))'
                : 'least(1, greatest(-1, '.$cosine.'))';
            $distance = '(6371 * acos('.$clamped.'))';
            $query->whereNotNull('latitude')->whereNotNull('longitude')
                ->whereRaw($distance.' <= ?', [$lat, $lng, $lat, (int) ($filters['radius_km'] ?? 25)])
                ->orderByRaw($distance.' asc', [$lat, $lng, $lat]);
        }
        $query->orderBy('starts_at');

        return SportMatchingResource::collection($query->paginate(min(max($request->integer('per_page', 20), 1), 50)))
            ->additional($this->catalogs($request));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['user_id'] = $request->user()->id;
        $data['title'] = blank($data['title'] ?? null)
            ? $this->defaultTitle($data)
            : $data['title'];
        $this->validateTeam($request, $data);

        return (new SportMatchingResource(
            SportMatching::create($data)->load(['user', 'sport', 'team.club'])
        ))->response()->setStatusCode(201);
    }

    public function update(Request $request, SportMatching $sportMatching)
    {
        abort_unless($sportMatching->user_id === $request->user()->id, 403, __('sport_matching.errors.owner_only'));
        abort_if($sportMatching->starts_at?->isPast(), 422, 'This offer has already started.');

        $data = $this->validated($request);
        $this->validateTeam($request, $data);
        DB::transaction(function () use ($sportMatching, $data): void {
            $offer = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
            $accepted = $offer->applications()->where('status', 'accepted')->count();
            abort_if($data['participants_needed'] < $accepted, 422, 'Too many participants already accepted.');
            if (in_array($offer->status, ['open', 'matched'], true)) {
                $offer->status = $accepted >= $data['participants_needed'] ? 'matched' : 'open';
            }
            $offer->fill($data)->save();
        });

        return (new SportMatchingResource($sportMatching->fresh()->load(['user', 'sport', 'team.club'])))->response();
    }

    public function destroy(Request $request, SportMatching $sportMatching)
    {
        abort_unless($sportMatching->user_id === $request->user()->id, 403, __('sport_matching.errors.owner_only'));
        $sportMatching->delete();

        return response()->json(['data' => ['id' => $sportMatching->id, 'deleted' => true]]);
    }

    public function apply(Request $request, SportMatching $sportMatching)
    {
        abort_if(
            $sportMatching->status !== 'open' || $sportMatching->user_id === $request->user()->id || $sportMatching->starts_at?->isPast(),
            422,
            __('sport_matching.errors.not_open_or_own'),
        );
        $data = $request->validate([
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'team_size' => ['nullable', 'integer', 'min:1', 'max:500'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_if(
            UserBlock::query()->where('user_id', $request->user()->id)->where('blocked_user_id', $sportMatching->user_id)->exists()
                || UserBlock::query()->where('user_id', $sportMatching->user_id)->where('blocked_user_id', $request->user()->id)->exists(),
            403,
        );
        if ($sportMatching->mode === 'team') {
            abort_if(empty($data['team_id']), 422, __('sport_matching.errors.team_required'));
            $this->assertTeamMember($request, (int) $data['team_id']);
            if ($data['team_id'] === $sportMatching->team_id) {
                abort(422, 'The opposing team must be different.');
            }
            $size = (int) ($data['team_size'] ?? $sportMatching->team_size);
            abort_if(!$size, 422, 'Opponent team size is required.');
            $fits = $sportMatching->opponent_size_type === 'minimum'
                ? $size >= $sportMatching->team_size
                : $size === $sportMatching->team_size;
            abort_unless($fits, 422, 'Opponent team size does not match this offer.');
            $data['team_size'] = $size;
        } else {
            $data['team_id'] = null;
            $data['team_size'] = null;
        }

        $application = DB::transaction(function () use ($sportMatching, $request, $data) {
            $offer = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
            abort_unless($offer->status === 'open', 422, 'This offer is no longer open.');
            $application = $offer->applications()->firstOrNew([
                'user_id' => $request->user()->id,
                'team_id' => $data['team_id'] ?? null,
            ]);
            abort_if($application->status === 'accepted', 422, 'Already accepted.');
            $application->fill(['message' => $data['message'] ?? null, 'team_size' => $data['team_size'], 'status' => 'pending'])->save();
            return $application;
        });
        AppNotification::sendLocalized(
            $sportMatching->user_id,
            'sport_matching.application',
            'sport_matching.notifications.application_title',
            'sport_matching.notifications.application_body',
            ['user' => $request->user()->name, 'matching' => $sportMatching->title],
            [
                'matching_id' => $sportMatching->id,
                'url' => route('auth.sport-matching.index', ['matching_id' => $sportMatching->id]),
                'mobile_url' => 'airmius://sport-matching?matching_id='.$sportMatching->id,
                'deep_link' => 'airmius://sport-matching?matching_id='.$sportMatching->id,
            ],
        );

        return response()->json(['data' => $application->load(['user', 'team'])]);
    }

    public function dismiss(Request $request, SportMatching $sportMatching)
    {
        abort_if(
            $sportMatching->user_id === $request->user()->id,
            422,
            __('sport_matching.errors.own_offer_cannot_be_dismissed'),
        );

        $data = $request->validate([
            'dismissed' => ['sometimes', 'boolean'],
        ]);

        if (($data['dismissed'] ?? true) === false) {
            $sportMatching->dismissals()->where('user_id', $request->user()->id)->delete();
        } else {
            $sportMatching->dismissals()->firstOrCreate(['user_id' => $request->user()->id]);
        }

        return response()->json(['data' => ['matching_id' => $sportMatching->id, 'dismissed' => ($data['dismissed'] ?? true)]]);
    }

    public function withdraw(Request $request, SportMatching $sportMatching)
    {
        $application = $sportMatching->applications()
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')->firstOrFail();
        abort_unless($sportMatching->applications()->whereKey($application->id)->where('status', 'pending')->delete(), 409);

        return response()->json(['data' => ['matching_id' => $sportMatching->id, 'withdrawn' => true]]);
    }

    public function decide(Request $request, SportMatching $sportMatching, SportMatchingApplication $application)
    {
        abort_unless(
            $sportMatching->user_id === $request->user()->id
                && $application->sport_matching_id === $sportMatching->id,
            403,
            __('sport_matching.errors.owner_only'),
        );
        $data = $request->validate(['status' => ['required', Rule::in(['accepted', 'declined'])]]);
        abort_if($sportMatching->starts_at?->isPast(), 422, 'This event has already started.');
        $application->loadMissing('user');
        $previousStatus = $application->status;
        if ($data['status'] === 'accepted') {
            if ($previousStatus === 'accepted') {
                return response()->json(['data' => $application->fresh(['user', 'team'])]);
            }
            $claimed = DB::transaction(function () use ($sportMatching, $application): bool {
                $locked = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
                if ($application->refresh()->status === 'accepted') {
                    return false;
                }
                abort_unless($locked->status === 'open', 422, 'This offer is no longer open.');
                $accepted = $locked->applications()->where('status', 'accepted')->count();
                abort_if($accepted >= $locked->participants_needed, 422, 'This offer is full.');
                $application->update(['status' => 'accepted']);
                if ($accepted + 1 >= $locked->participants_needed) {
                    $locked->update(['status' => 'matched']);
                }
                return true;
            });
            if (! $claimed) {
                return response()->json(['data' => $application->fresh(['user', 'team'])]);
            }
        }
        if ($data['status'] === 'declined') {
            DB::transaction(function () use ($sportMatching, $application): void {
                $offer = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
                if ($application->refresh()->status === 'accepted' && $offer->status === 'matched') {
                    $offer->update(['status' => 'open']);
                }
                $application->update(['status' => 'declined']);
                $offer->attendances()->where('user_id', $application->user_id)
                    ->whereIn('status', ['pending', 'confirmed'])->update(['status' => 'cancelled']);
            });
        }

        $conversation = null;

        if ($data['status'] === 'accepted') {
            $this->ensureAttendance($sportMatching, $request->user());
            $attendance = $this->ensureAttendance($sportMatching, $application->user, $application);
            if ($attendance->status === 'cancelled') {
                $attendance->update(['status' => 'pending', 'confirmed_at' => null]);
            }

            if ($application->user->allowsDirectMessagesFrom($request->user())) {
                $direct = $this->chatService->findOrCreateDirectConversation(
                    $request->user(),
                    $application->user,
                    $sportMatching->team?->club_id,
                );
                $conversation = $direct->request_status === 'declined' ? null : $direct;
            }
            if ($conversation?->canSendMessages($request->user()->id)) {
                $this->chatService->sendMessage(
                    $request->user(),
                    $conversation->id,
                    __('sport_matching.chat.accepted'),
                );
            }

        }

        if ($previousStatus !== $data['status']) {
            $accepted = $data['status'] === 'accepted';
            AppNotification::sendLocalized(
                $application->user_id,
                'sport_matching.decision',
                $accepted
                    ? 'sport_matching.notifications.accepted_title'
                    : 'sport_matching.notifications.declined_title',
                $accepted
                    ? ($conversation ? 'sport_matching.notifications.accepted_body' : 'sport_matching.notifications.accepted_no_chat_body')
                    : 'sport_matching.notifications.declined_body',
                ['matching' => $sportMatching->title],
                [
                    'url' => $conversation
                        ? route('auth.conversations.show', $conversation->public_id)
                        : route('auth.sport-matching.index'),
                    'matching_id' => $sportMatching->id,
                    'conversation_id' => $conversation?->id,
                ],
            );
        }

        return response()->json([
            'data' => $application->fresh(['user', 'team']),
            'conversation_id' => $conversation?->id,
            'conversation_url' => $conversation
                ? route('auth.conversations.show', $conversation->public_id)
                : null,
        ]);
    }

    public function updateAttendance(Request $request, SportMatching $sportMatching)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['confirm', 'cancel', 'check_in'])],
        ]);
        $action = $data['action'];
        $attendance = DB::transaction(function () use ($sportMatching, $request, $action) {
            $offer = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
            $attendance = $this->participantAttendance($offer, $request->user());
            $this->changeAttendance($attendance, $action);

            // A pre-event withdrawal releases the place and requires a new application.
            if ($action === 'cancel' && $offer->user_id !== $request->user()->id
                && $offer->starts_at?->isFuture()) {
                $offer->applications()->where('user_id', $request->user()->id)
                    ->where('status', 'accepted')->delete();
                if ($offer->status === 'matched') {
                    $offer->update(['status' => 'open']);
                }
            }

            return $attendance;
        });

        $this->notifyAttendanceParticipants($sportMatching, $request->user(), $action);

        return response()->json(['data' => $this->attendancePayload($attendance->fresh())]);
    }

    private function changeAttendance(SportMatchingAttendance $attendance, string $action): void
    {

        if ($action === 'check_in') {
            abort_if($attendance->status !== 'confirmed', 422, __('sport_matching.errors.confirm_first'));
            $attendance->forceFill([
                'status' => 'checked_in',
                'checked_in_at' => now(),
            ])->save();
        } elseif ($action === 'confirm') {
            abort_if($attendance->status === 'checked_in', 422, __('sport_matching.errors.already_checked_in'));
            $attendance->forceFill([
                'status' => 'confirmed',
                'confirmed_at' => $attendance->confirmed_at ?: now(),
                'no_show_reported_at' => null,
                'no_show_reported_by' => null,
                'no_show_reason' => null,
            ])->save();
        } else {
            abort_if($attendance->status === 'checked_in', 422, __('sport_matching.errors.checked_in_cannot_cancel'));
            $attendance->forceFill(['status' => 'cancelled'])->save();
        }
    }

    public function reportNoShow(Request $request, SportMatching $sportMatching)
    {
        $data = $request->validate([
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $reporterAttendance = $this->participantAttendance($sportMatching, $request->user());
        abort_if($request->user()->id === (int) $data['target_user_id'], 422, __('sport_matching.errors.self_no_show'));
        abort_if($sportMatching->starts_at?->isFuture(), 422, __('sport_matching.errors.no_show_after_start'));
        abort_if(
            ! in_array($reporterAttendance->status, ['confirmed', 'checked_in'], true),
            422,
            __('sport_matching.errors.reporter_confirm_first'),
        );

        $target = $sportMatching->attendances()
            ->where('user_id', $data['target_user_id'])
            ->firstOrFail();
        abort_if($target->status === 'checked_in', 422, __('sport_matching.errors.target_checked_in'));
        abort_if($target->status === 'cancelled', 422, __('sport_matching.errors.target_cancelled'));

        $target->forceFill([
            'status' => 'no_show',
            'no_show_reported_at' => now(),
            'no_show_reported_by' => $request->user()->id,
            'no_show_reason' => $data['reason'] ?? null,
        ])->save();

        AppNotification::sendLocalized(
            $target->user_id,
            'sport_matching.no_show_reported',
            'sport_matching.notifications.no_show_title',
            'sport_matching.notifications.no_show_body',
            ['matching' => $sportMatching->title],
            [
                'url' => route('auth.sport-matching.index'),
                'matching_id' => $sportMatching->id,
            ],
        );

        return response()->json(['data' => $this->attendancePayload($target->fresh())]);
    }

    public function cancel(Request $request, SportMatching $sportMatching)
    {
        abort_unless(
            $sportMatching->user_id === $request->user()->id,
            403,
            __('sport_matching.errors.owner_only'),
        );
        $recipients = DB::transaction(function () use ($sportMatching) {
            $offer = SportMatching::query()->lockForUpdate()->findOrFail($sportMatching->id);
            if ($offer->status === 'cancelled') {
                return collect();
            }
            $offer->update(['status' => 'cancelled']);

            return $offer->applications()->whereIn('status', ['pending', 'accepted'])
                ->where('user_id', '!=', $offer->user_id)->distinct()->pluck('user_id');
        });
        foreach ($recipients as $recipient) {
            AppNotification::sendLocalized(
                $recipient,
                'sport_matching.closed',
                'sport_matching.notifications.closed_title',
                'sport_matching.notifications.closed_body',
                ['matching' => $sportMatching->title],
                ['url' => route('auth.sport-matching.index'), 'matching_id' => $sportMatching->id],
            );
        }

        return response()->json(['data' => ['id' => $sportMatching->id, 'status' => 'cancelled']]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'mode' => ['required', Rule::in(SportMatching::MODES)],
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'title' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:2000'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'location_name' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:240'],
            'country_code' => ['required', 'string', 'size:2'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_km' => ['required', 'integer', 'min:1', 'max:500'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'participants_needed' => ['required', 'integer', 'min:1', 'max:500'],
            'team_size' => ['nullable', 'required_if:mode,team', 'integer', 'min:1', 'max:500'],
            'own_team_size' => ['nullable', 'integer', 'min:1', 'max:500'],
            'opponent_size_type' => ['nullable', Rule::in(['exact', 'minimum'])],
            'skill_level' => ['required', Rule::in(SportMatching::SKILL_LEVELS)],
        ], [
            'mode.required' => __('sport_matching.validation.mode_required'),
            'sport_id.required' => __('sport_matching.validation.sport_required'),
            'sport_id.exists' => __('sport_matching.validation.sport_invalid'),
            'city.required' => __('sport_matching.validation.city_required'),
            'country_code.required' => __('sport_matching.validation.country_required'),
            'country_code.size' => __('sport_matching.validation.country_invalid'),
            'radius_km.required' => __('sport_matching.validation.radius_required'),
            'radius_km.min' => __('sport_matching.validation.radius_min'),
            'radius_km.max' => __('sport_matching.validation.radius_max'),
            'starts_at.required' => __('sport_matching.validation.starts_at_required'),
            'starts_at.date' => __('sport_matching.validation.starts_at_invalid'),
            'starts_at.after' => __('sport_matching.validation.starts_at_after'),
            'ends_at.date' => __('sport_matching.validation.ends_at_invalid'),
            'ends_at.after' => __('sport_matching.validation.ends_at_after'),
            'participants_needed.required' => __('sport_matching.validation.participants_required'),
            'participants_needed.min' => __('sport_matching.validation.participants_min'),
            'participants_needed.max' => __('sport_matching.validation.participants_max'),
            'skill_level.required' => __('sport_matching.validation.skill_required'),
        ]);
    }

    private function validateTeam(Request $request, array &$data): void
    {
        if ($data['mode'] === 'team') {
            abort_if(empty($data['team_id']), 422, __('sport_matching.errors.team_required'));
            $this->assertTeamMember($request, (int) $data['team_id']);
            $data['participants_needed'] = 1;
            $data['own_team_size'] ??= $data['team_size'];
            $data['opponent_size_type'] ??= 'exact';
        } else {
            $data['team_id'] = null;
            $data['team_size'] = null;
            $data['own_team_size'] = null;
            $data['opponent_size_type'] = 'exact';
        }
    }

    private function defaultTitle(array $data): string
    {
        $sportName = Sport::query()->whereKey($data['sport_id'])->value('name')
            ?: __('sport_matching.defaults.sport');

        return $data['mode'] === 'team'
            ? __('sport_matching.defaults.team_title', ['sport' => $sportName])
            : __('sport_matching.defaults.partner_title', ['sport' => $sportName]);
    }

    private function assertTeamMember(Request $request, int $teamId): void
    {
        abort_unless(
            Team::query()->whereKey($teamId)
                ->whereHas('users', fn ($q) => $q->where('users.id', $request->user()->id))
                ->exists(),
            403,
            __('sport_matching.errors.team_membership_required'),
        );
    }

    private function catalogs(Request $request): array
    {
        return ['meta' => [
            'sports' => Sport::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'slug']),
            'teams' => Team::query()->whereHas('users', fn ($q) => $q->where('users.id', $request->user()->id))
                ->orderBy('name')->get(['id', 'name', 'sport_type']),
            'modes' => SportMatching::MODES,
            'skill_levels' => SportMatching::SKILL_LEVELS,
        ]];
    }

    private function ensureAttendance(
        SportMatching $sportMatching,
        User $user,
        ?SportMatchingApplication $application = null,
    ): SportMatchingAttendance {
        $attendance = SportMatchingAttendance::firstOrCreate(
            [
                'sport_matching_id' => $sportMatching->id,
                'user_id' => $user->id,
            ],
            [
                'sport_matching_application_id' => $application?->id,
                'status' => 'pending',
            ],
        );

        if ($application && ! $attendance->sport_matching_application_id) {
            $attendance->update(['sport_matching_application_id' => $application->id]);
        }

        return $attendance;
    }

    private function participantAttendance(SportMatching $sportMatching, User $user): SportMatchingAttendance
    {
        abort_if($sportMatching->status === 'cancelled', 422, __('sport_matching.flash.closed'));
        abort_unless(
            (int) $sportMatching->user_id === (int) $user->id
                || $sportMatching->applications()->where('user_id', $user->id)->where('status', 'accepted')->exists(),
            403,
            __('sport_matching.errors.participant_only'),
        );

        $application = $sportMatching->applications()->where('user_id', $user->id)->where('status', 'accepted')->first();

        return $this->ensureAttendance($sportMatching, $user, $application);
    }

    private function notifyAttendanceParticipants(SportMatching $sportMatching, User $actor, string $action): void
    {
        $keys = [
            'confirm' => ['attendance_confirm_title', 'attendance_confirm_body'],
            'cancel' => ['attendance_cancel_title', 'attendance_cancel_body'],
            'check_in' => ['attendance_check_in_title', 'attendance_check_in_body'],
        ];
        [$titleKey, $bodyKey] = $keys[$action];

        $sportMatching->attendances()
            ->where('user_id', '!=', $actor->id)
            ->where('status', '!=', 'cancelled')
            ->pluck('user_id')
            ->each(fn ($recipientId) => AppNotification::sendLocalized(
                $recipientId,
                'sport_matching.attendance',
                "sport_matching.notifications.{$titleKey}",
                "sport_matching.notifications.{$bodyKey}",
                ['user' => $actor->name],
                [
                    'url' => route('auth.sport-matching.index'),
                    'matching_id' => $sportMatching->id,
                ],
            ));
    }

    private function attendancePayload(?SportMatchingAttendance $attendance): ?array
    {
        if (! $attendance) {
            return null;
        }

        return [
            'id' => $attendance->id,
            'user_id' => $attendance->user_id,
            'status' => $attendance->status,
            'confirmed_at' => $attendance->confirmed_at?->toJSON(),
            'checked_in_at' => $attendance->checked_in_at?->toJSON(),
            'no_show_reported_at' => $attendance->no_show_reported_at?->toJSON(),
            'no_show_reported_by' => $attendance->no_show_reported_by,
            'no_show_reason' => $attendance->no_show_reason,
        ];
    }
}
