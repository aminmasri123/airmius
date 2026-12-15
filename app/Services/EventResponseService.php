<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\User;
use App\Support\MinorSafety;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventResponseService
{
    public function __construct(private CapacityBookingRuleService $bookingRules) {}

    /** A repeated selection in the web form withdraws the previous answer. */
    public function respond(Event $event, User $user, array $data, bool $toggleExisting = false): ?EventParticipant
    {
        return DB::transaction(function () use ($event, $user, $data, $toggleExisting) {
            $lockedEvent = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->can('join', $lockedEvent), 403);
            $this->expireWaitlistOffers($lockedEvent);

            if ($lockedEvent->participant_response_deadline_at?->isPast()) {
                throw ValidationException::withMessages([
                    'status' => __('server.events.response_deadline_expired'),
                ]);
            }

            $existing = EventParticipant::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing && ($existing->cancelled_at || $existing->payment_id && $existing->status !== $data['status'])) {
                throw ValidationException::withMessages(['status' => __('server.events.lifecycle_already_closed')]);
            }

            if ($toggleExisting && $existing?->status === $data['status']) {
                $this->removeResponse($lockedEvent, $existing);

                return null;
            }

            if ($lockedEvent->participant_response_required
                && $data['status'] === 'no' && blank($data['response_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'response_reason' => __('server.events.response_reason_required'),
                ]);
            }

            $this->assertRegistrationAllowed($lockedEvent, $user, $data);

            [$status, $waitlistPosition, $promotedAt, $offerExpiresAt] = $this->bookingRules
                ->eventResponseStatus($lockedEvent, $user, $existing, $data['status']);

            if ($status === 'waitlist') {
                $waitlistPosition = $existing?->waitlist_position ?? $waitlistPosition
                    ?? ((int) $lockedEvent->participantRecords()->where('status', 'waitlist')->max('waitlist_position') + 1);
            }

            $result = EventParticipant::query()->updateOrCreate(
                [
                    'event_id' => $lockedEvent->id,
                    'user_id' => $user->id,
                ],
                [
                    'status' => $status,
                    'rsvp_status' => in_array($status, Event::RSVP_STATUSES, true) ? $status : null,
                    'response_reason' => $data['response_reason'] ?? null,
                    'absence_reason' => $data['absence_reason'] ?? null,
                    'camp_group_key' => in_array($status, ['yes', 'waitlist'], true) ? ($data['camp_group_key'] ?? null) : null,
                    'camp_privacy_notice_accepted_at' => ! empty($data['camp_privacy_notice_accepted']) ? now() : null,
                    'camp_travel_consent_accepted_at' => ! empty($data['camp_travel_consent_accepted']) ? now() : null,
                    'camp_guardian_consent_verified_at' => ($lockedEvent->camp_guardian_consent_required || $lockedEvent->camp_travel_consent_required) && MinorSafety::isUnderConsentAge($user) ? now() : null,
                    'camp_emergency_contact_snapshot' => $data['camp_emergency_contact'] ?? null,
                    'camp_dietary_notes' => $data['camp_dietary_notes'] ?? null,
                    'response_mode' => $toggleExisting ? 'self' : 'mobile',
                    'responded_at' => now(),
                    'waitlist_position' => $status === 'waitlist' ? $waitlistPosition : null,
                    'waitlist_promoted_at' => $promotedAt,
                    'waitlist_offer_expires_at' => $offerExpiresAt,
                ]
            );

            if ($existing?->status === 'yes' && $status !== 'yes') {
                $this->promoteNextWaitlistedParticipant($lockedEvent);
            }

            return $result;
        }, attempts: 5);
    }

    public function withdraw(Event $event, User $user): bool
    {
        return DB::transaction(function () use ($event, $user): bool {
            $lockedEvent = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->can('join', $lockedEvent), 403);
            $this->expireWaitlistOffers($lockedEvent);
            if ($lockedEvent->participant_response_deadline_at?->isPast()) {
                throw ValidationException::withMessages(['status' => __('server.events.response_deadline_expired')]);
            }

            $existing = EventParticipant::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $existing) {
                return false;
            }

            $this->removeResponse($lockedEvent, $existing);

            return true;
        });
    }

    private function removeResponse(Event $event, EventParticipant $participant): void
    {
        // A simple RSVP must never erase a payment, check-in or attendance history.
        if ($participant->payment_id || $participant->attendance_status || $participant->checked_in_at || $participant->cancelled_at) {
            throw ValidationException::withMessages(['status' => __('server.events.lifecycle_already_closed')]);
        }

        $participant->delete();
        if ($participant->status === 'yes') {
            $this->promoteNextWaitlistedParticipant($event);
        }
    }

    public function assertReplacementAllowed(Event $event, User $replacement, EventParticipant $original): void
    {
        abort_unless($replacement->can('join', $event)
            && Event::query()->visibleTo($replacement)->whereKey($event->id)->exists(), 403);

        // A transfer reuses the occupied seat. Never reuse the first person's consents.
        $this->assertRegistrationAllowed($event, $replacement, ['status' => 'yes']);
        $this->bookingRules->eventResponseStatus($event, $replacement, $original, 'yes');
    }

    private function assertRegistrationAllowed(Event $event, User $user, array $data): void
    {
        $isMember = $this->isEventMember($event, $user);

        if (($event->registration_audience ?: 'members_and_guests') === 'members_only' && ! $isMember) {
            throw ValidationException::withMessages([
                'status' => __('server.events.members_only_registration'),
            ]);
        }

        // Waitlisted users can be promoted automatically without another response.
        if (! in_array($data['status'], ['yes', 'waitlist'], true)) {
            return;
        }

        if (! empty($event->participation_requirements) && empty($data['requirements_accepted'])) {
            throw ValidationException::withMessages([
                'requirements_accepted' => __('server.events.requirements_acceptance_required'),
            ]);
        }

        $this->validateCampParticipation($event, $user, $data);

        if ($event->participation_consent_required) {
            $expectedVersion = (string) ($event->participation_consent_version ?: '');
            if (empty($data['consent_accepted']) || ($expectedVersion !== '' && ($data['consent_version'] ?? null) !== $expectedVersion)) {
                throw ValidationException::withMessages([
                    'consent_accepted' => __('server.events.consent_acceptance_required'),
                ]);
            }
        }
    }

    private function validateCampParticipation(Event $event, User $user, array $data): void
    {
        $groups = collect($event->camp_groups ?? []);
        if ($groups->isNotEmpty()) {
            $key = $data['camp_group_key'] ?? null;
            $group = $groups->firstWhere('key', $key);

            if (! $group) {
                throw ValidationException::withMessages(['camp_group_key' => __('server.events.camp_group_required')]);
            }

            $capacity = (int) ($group['capacity'] ?? 0);
            if ($capacity > 0) {
                $booked = EventParticipant::query()
                    ->where('event_id', $event->id)
                    ->where('camp_group_key', $key)
                    ->whereIn('status', ['yes', 'waitlist'])
                    ->lockForUpdate()
                    ->count();

                if ($booked >= $capacity) {
                    throw ValidationException::withMessages(['camp_group_key' => __('server.events.camp_group_full')]);
                }
            }
        }

        if ($event->camp_privacy_notice_version) {
            $acceptedVersion = (string) ($data['camp_privacy_notice_version'] ?? '');
            if (empty($data['camp_privacy_notice_accepted']) || $acceptedVersion !== (string) $event->camp_privacy_notice_version) {
                throw ValidationException::withMessages(['camp_privacy_notice_accepted' => __('server.events.camp_privacy_notice_required')]);
            }
        }

        if ($event->camp_travel_consent_required && empty($data['camp_travel_consent_accepted'])) {
            throw ValidationException::withMessages(['camp_travel_consent_accepted' => __('server.events.camp_travel_consent_required')]);
        }

        if (($event->camp_guardian_consent_required || $event->camp_travel_consent_required) && MinorSafety::isUnderConsentAge($user) && ! MinorSafety::hasResolvedGuardianConsent($user)) {
            throw ValidationException::withMessages(['camp_guardian_consent_required' => __('server.events.camp_guardian_consent_required')]);
        }

        if (($event->camp_emergency_contacts || $event->camp_travel_consent_required) && empty($data['camp_emergency_contact'])) {
            throw ValidationException::withMessages(['camp_emergency_contact' => __('server.events.camp_emergency_contact_required')]);
        }
    }

    private function isEventMember(Event $event, User $user): bool
    {
        $clubId = $event->club_id ?: $event->team?->club_id;

        if ($clubId && $user->clubs()->where('clubs.id', $clubId)->wherePivot('membership_status', 'active')->exists()) {
            return true;
        }

        return $event->team_id
            && $event->team?->users()->where('users.id', $user->id)->exists();
    }

    public function expireOffers(Event $event): void
    {
        if (! $event->max_participants || $event->status === 'cancelled') {
            return;
        }

        DB::transaction(function () use ($event): void {
            $lockedEvent = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->expireWaitlistOffers($lockedEvent);
        });
    }

    private function expireWaitlistOffers(Event $event): void
    {
        if ($event->status === 'cancelled' || ! $event->max_participants) {
            return;
        }

        $expiredOffers = EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('status', 'yes')
            ->whereNotNull('waitlist_offer_expires_at')
            ->where('waitlist_offer_expires_at', '<', now())
            ->orderBy('waitlist_promoted_at')
            ->lockForUpdate()
            ->get();

        foreach ($expiredOffers as $expiredOffer) {
            $lastPosition = (int) EventParticipant::query()
                ->where('event_id', $event->id)
                ->where('status', 'waitlist')
                ->max('waitlist_position');

            $expiredOffer->forceFill([
                'status' => 'waitlist',
                'rsvp_status' => 'waitlist',
                'waitlist_position' => $lastPosition + 1,
                'waitlist_promoted_at' => null,
                'waitlist_offer_expires_at' => null,
            ])->save();

            $this->promoteNextWaitlistedParticipant($event);
        }
    }

    /** The caller must hold the event lock until the seat has been reassigned. */
    public function promoteNextWaitlistedParticipant(Event $event): ?EventParticipant
    {
        if (! $event->max_participants) {
            return null;
        }

        $yesCount = EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('status', 'yes')
            ->count();

        if ($yesCount >= $event->max_participants) {
            return null;
        }

        $next = EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('status', 'waitlist')
            ->when($event->visibility === 'organization', fn ($query) => $query
                ->whereHas('user.clubs', fn ($clubs) => $clubs->where('clubs.id', $event->club_id)
                    ->where('club_user.membership_status', 'active')))
            ->orderBy('waitlist_position')
            ->orderBy('responded_at')
            ->lockForUpdate()
            ->first();

        if (! $next) {
            return null;
        }

        $next->forceFill([
            'status' => 'yes',
            'rsvp_status' => 'yes',
            'waitlist_promoted_at' => now(),
            'waitlist_offer_expires_at' => $event->waitlistOfferExpiresAt(),
        ])->save();

        return $next;
    }
}
