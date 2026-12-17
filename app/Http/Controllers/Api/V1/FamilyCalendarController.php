<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClubStaffAssignment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\FamilyCalendarEntry;
use App\Models\Team;
use App\Models\User;
use App\Services\FamilyCalendarService;
use App\Support\EventAttendance;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FamilyCalendarController extends Controller
{
    public function index(Request $request, FamilyCalendarService $calendar)
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $timezone = in_array($request->user()->timezone, timezone_identifiers_list(), true)
            ? $request->user()->timezone : config('app.timezone', 'UTC');
        $month = $data['month'] ?? CarbonImmutable::now($timezone)->format('Y-m');
        $localStart = CarbonImmutable::parse($month.'-01', $timezone)->startOfMonth();
        $start = $localStart->utc();
        $end = $localStart->endOfMonth()->utc();
        $relationships = $calendar->relationships($request->user());
        $events = collect();
        $services = collect();
        $append = function (User $person, ?int $clubId = null) use ($calendar, $start, $end, &$events): void {
            $rows = $calendar->participantEvents($person)
                ->when($clubId, fn ($q) => $q->where(fn ($q) => $q->where('club_id', $clubId)->orWhereHas('team', fn ($t) => $t->where('club_id', $clubId))))
                ->inCalendarWindow($start, $end)
                ->with(['participantRecords' => fn ($q) => $q->where('user_id', $person->id)])
                ->orderBy('start_time')->get()
                ->map(fn (Event $event) => [
                    'id' => $event->id, 'person_id' => $person->id, 'person_name' => $person->name,
                    'title' => $event->title, 'type' => $event->type, 'club_id' => $event->club_id, 'team_id' => $event->team_id, 'starts_at' => $event->start_time?->toJSON(), 'ends_at' => $event->end_time?->toJSON(),
                    'location' => $event->location_name ?: $event->location, 'status' => $event->status,
                    'response_status' => $event->participantRecords->first()?->status,
                    'can_respond' => Gate::forUser($person)->allows('join', $event) && ! $event->participant_response_deadline_at?->isPast(),
                    'participation_requirements' => $event->participation_requirements,
                    'participation_consent_required' => (bool) $event->participation_consent_required,
                    'participation_consent_version' => $event->participation_consent_version,
                    'requires_camp_details' => $event->type === 'camp' || ! empty($event->camp_groups)
                        || (bool) $event->camp_privacy_notice_version || (bool) $event->camp_travel_consent_required
                        || ! empty($event->camp_emergency_contacts),
                    'camp_groups' => $event->camp_groups ?? [],
                    'camp_privacy_notice_version' => $event->camp_privacy_notice_version,
                    'camp_travel_consent_required' => (bool) $event->camp_travel_consent_required,
                    'camp_guardian_consent_required' => (bool) $event->camp_guardian_consent_required,
                    'camp_emergency_contact_required' => ! empty($event->camp_emergency_contacts) || (bool) $event->camp_travel_consent_required,
                    'camp_group_key' => $event->participantRecords->first()?->camp_group_key,
                ]);
            $events = $events->concat($rows);
        };
        $append($request->user());
        $appendServices = function (User $person, ?int $clubId = null) use ($start, $end, &$services): void {
            $rows = ClubStaffAssignment::query()
                ->with(['club:id,name', 'latestAcceptedChange'])
                ->where(fn ($query) => $query->where('user_id', $person->id)
                    ->orWhere('substitute_user_id', $person->id))
                ->whereIn('status', ['planned', 'confirmed', 'swap_requested'])
                ->when($clubId, fn ($query) => $query->where('club_id', $clubId))
                ->where('starts_at', '<=', $end)
                ->where(fn ($q) => $q->where('starts_at', '>=', $start)->orWhere('ends_at', '>', $start))
                ->orderBy('starts_at')
                ->get()
                ->filter(fn (ClubStaffAssignment $assignment) => $assignment->servingUserId() === (int) $person->id)
                ->map(fn (ClubStaffAssignment $assignment) => [
                    'is_substitute' => (int) $assignment->user_id !== (int) $person->id,
                    'id' => $assignment->id,
                    'club_id' => $assignment->club_id,
                    'club_name' => $assignment->club?->name,
                    'person_id' => $person->id,
                    'person_name' => $person->name,
                    'title' => $assignment->role,
                    'starts_at' => $assignment->starts_at?->toJSON(),
                    'ends_at' => $assignment->ends_at?->toJSON(),
                    'location' => $assignment->location,
                    'status' => $assignment->status,
                    'slot_type' => $assignment->slot_type ?: 'primary',
                    'mobile_url' => "airmius://clubs/{$assignment->club_id}/staff-scheduling",
                ]);
            $services = $services->concat($rows);
        };
        $appendServices($request->user());
        foreach ($relationships->unique(fn ($row) => $row->child_user_id.':'.$row->club_id) as $relationship) {
            $append($relationship->child, $relationship->club_id);
            $appendServices($relationship->child, $relationship->club_id);
        }
        $sharedTeamIds = FamilyCalendarEntry::query()
            ->where('shared_with_team', true)
            ->whereNotNull('team_id')
            ->where('starts_at', '<=', $end)
            ->where(fn ($q) => $q->where('starts_at', '>=', $start)->orWhere('ends_at', '>', $start))
            ->distinct()->pluck('team_id');
        $visibleSharedTeamIds = $calendar->teamsAllowedToViewSharedEntries($request->user(), $sharedTeamIds)->modelKeys();
        $entries = FamilyCalendarEntry::query()->with('user:id,name')
            ->where('starts_at', '<=', $end)
            ->where(fn ($q) => $q->where('starts_at', '>=', $start)->orWhere('ends_at', '>', $start))
            ->where(fn ($q) => $q->where('user_id', $request->user()->id)
                ->orWhere(fn ($shared) => $shared->where('shared_with_team', true)->whereIn('team_id', $visibleSharedTeamIds)))
            ->orderBy('starts_at')->get()
            ->filter(fn ($entry) => ! $entry->child_user_id || $relationships->contains(fn ($row) => $row->child_user_id === $entry->child_user_id && $row->club_id === $entry->club_id))
            ->map(fn (FamilyCalendarEntry $entry) => [
                ...$entry->only(['id', 'child_user_id', 'club_id', 'shared_with_team', 'team_id', 'title', 'location', 'starts_at', 'ends_at']),
                'owner_name' => $entry->user?->name,
                'can_edit' => (int) $entry->user_id === (int) $request->user()->id,
            ])->values();
        $shareableTeams = $calendar->shareableTeams($request->user())->map(fn (Team $team) => [
            'id' => $team->id, 'name' => $team->name, 'club_id' => $team->club_id, 'club_name' => $team->club?->name,
        ])->values();

        return response()->json(['data' => [
            'month' => $month, 'self' => ['id' => $request->user()->id, 'name' => $request->user()->name],
            'children' => $relationships->map(fn ($row) => ['id' => $row->child_user_id, 'name' => $row->child->name, 'club_id' => $row->club_id])->values(),
            'teams' => $shareableTeams,
            'events' => $events->unique(fn ($row) => $row['id'].':'.$row['person_id'])->sortBy('starts_at')->values(),
            'services' => $services->unique(fn ($row) => $row['id'].':'.$row['person_id'])->sortBy('starts_at')->values(),
            'entries' => $entries,
        ]]);
    }

    public function store(Request $request, FamilyCalendarService $calendar)
    {
        return $this->save($request, $calendar);
    }

    public function update(Request $request, FamilyCalendarEntry $entry, FamilyCalendarService $calendar)
    {
        abort_unless($entry->user_id === $request->user()->id, 404);

        return $this->save($request, $calendar, $entry);
    }

    public function destroy(Request $request, FamilyCalendarEntry $entry)
    {
        abort_unless($entry->user_id === $request->user()->id, 404);
        $entry->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function respond(Request $request, Event $event, int $person, FamilyCalendarService $calendar, EventController $events)
    {
        return DB::transaction(function () use ($request, $event, $person, $calendar, $events) {
            $participant = $request->user();
            if ($person !== $participant->id) {
                $clubId = $event->resolvedClub()?->id;
                abort_unless($clubId, 403);
                $participant = $calendar->authorizeChild($participant, $person, $clubId);
            }
            abort_unless($calendar->participantEvents($participant)->whereKey($event->id)->exists(), 404);
            $before = EventParticipant::where('event_id', $event->id)->where('user_id', $person)->first();
            $state = $before ? EventAttendance::state($before) : null;
            $events->respondFor($request, $event, $participant);
            $saved = EventParticipant::where('event_id', $event->id)->where('user_id', $person)->firstOrFail();
            $saved->forceFill(['response_mode' => 'family'])->save();
            EventAttendance::recordCorrection($event, $saved, $state, $request->user(), 'family');

            return response()->json(['data' => ['event_id' => $event->id, 'person_id' => $person, 'response_status' => $saved->status]]);
        });
    }

    private function save(Request $request, FamilyCalendarService $calendar, ?FamilyCalendarEntry $entry = null)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'location' => ['nullable', 'string', 'max:200'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'child_user_id' => ['nullable', 'integer'], 'club_id' => ['nullable', 'integer', 'required_with:child_user_id'],
            'share_with_team' => ['sometimes', 'boolean'],
            'team_id' => ['nullable', 'integer', Rule::requiredIf(fn () => $request->boolean('share_with_team'))],
        ]);
        $data['starts_at'] = CarbonImmutable::parse($data['starts_at'])->utc();
        $data['ends_at'] = CarbonImmutable::parse($data['ends_at'])->utc();
        if (! empty($data['child_user_id'])) {
            $calendar->authorizeChild($request->user(), $data['child_user_id'], $data['club_id']);
        } else {
            $data['child_user_id'] = null;
            $data['club_id'] = null;
        }
        $shareWithTeam = (bool) ($data['share_with_team'] ?? $entry?->shared_with_team ?? false);
        $teamId = $data['team_id'] ?? $entry?->team_id;
        if ($shareWithTeam && $data['child_user_id']) {
            throw ValidationException::withMessages(['share_with_team' => __('validation.prohibited')]);
        }
        if ($shareWithTeam) {
            $team = Team::query()->visibleTo($request->user())->whereKey($teamId)->firstOrFail();
            abort_unless($team->users()->where('users.id', $request->user()->id)->exists(), 403);
        } else {
            $teamId = null;
        }
        $created = ! $entry;
        $entry ??= new FamilyCalendarEntry;
        unset($data['share_with_team']);
        $entry->fill($data)->fill([
            'user_id' => $request->user()->id,
            'shared_with_team' => $shareWithTeam,
            'team_id' => $teamId,
        ])->save();

        return response()->json(['data' => $entry], $created ? 201 : 200);
    }
}
