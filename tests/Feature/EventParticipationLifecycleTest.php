<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\TrainingAvailabilityStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventParticipationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_participation_cancellation_is_idempotent_and_refunds_once(): void
    {
        [$event, $participant, $payment] = $this->paidParticipant();

        Sanctum::actingAs($participant->user);

        $payload = [
            'reason' => 'Illness',
            'refund' => true,
            'idempotency_key' => 'cancel-event-seat-1',
        ];

        $this->postJson("/api/v1/events/{$event->id}/participation/cancel", $payload)
            ->assertOk()
            ->assertJsonPath('data.my_participation_status', 'no');

        $this->postJson("/api/v1/events/{$event->id}/participation/cancel", $payload)
            ->assertOk()
            ->assertJsonPath('data.my_participation_status', 'no');

        $participant->refresh();

        $this->assertSame('refunded', $participant->lifecycle_status);
        $this->assertNotNull($participant->refund_payment_id);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseHas('payments', [
            'id' => $participant->refund_payment_id,
            'club_id' => $payment->club_id,
            'user_id' => $participant->user_id,
            'amount' => '-15',
            'status' => 'refunded',
            'purpose' => 'event_refund',
        ]);
    }

    public function test_substitute_assigns_payment_to_replacement_once(): void
    {
        [$event, $participant, $payment] = $this->paidParticipant();
        $replacement = User::factory()->create();
        $event->club->users()->attach($replacement->id, ['role' => 'member', 'membership_status' => 'active']);

        Sanctum::actingAs($participant->user);

        $payload = [
            'replacement_user_id' => $replacement->id,
            'reason' => 'Seat transferred',
            'idempotency_key' => 'substitute-event-seat-1',
        ];

        $this->postJson("/api/v1/events/{$event->id}/participation/substitute", $payload)
            ->assertOk();
        $this->postJson("/api/v1/events/{$event->id}/participation/substitute", $payload)
            ->assertOk();

        $participant->refresh();
        $replacementParticipant = EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('user_id', $replacement->id)
            ->sole();

        $this->assertSame('replacement_assigned', $participant->lifecycle_status);
        $this->assertSame('confirmed', $replacementParticipant->lifecycle_status);
        $this->assertSame($payment->id, $replacementParticipant->payment_id);
        $this->assertSame($participant->id, $replacementParticipant->replacement_for_participant_id);
        $this->assertSame(1, EventParticipant::query()
            ->where('event_id', $event->id)
            ->where('replacement_for_participant_id', $participant->id)
            ->count());
    }

    public function test_substitute_cannot_create_a_second_seat_from_a_decline_or_replay(): void
    {
        [$event, $original] = $this->paidParticipant(['max_participants' => 1]);
        [$waiting, $other] = User::factory()->count(2)->create();
        foreach ([$waiting, $other] as $user) {
            $event->club->users()->attach($user->id, ['role' => 'member', 'membership_status' => 'active']);
        }
        $url = "/api/v1/events/{$event->id}/participation/substitute";
        $record = EventParticipant::create([
            'event_id' => $event->id, 'user_id' => $waiting->id,
            'status' => 'waitlist', 'rsvp_status' => 'waitlist', 'waitlist_position' => 1,
        ]);
        $this->actingAs($waiting);
        foreach (['waitlist', 'no', 'maybe', 'late'] as $status) {
            $record->update(['status' => $status]);
            $this->postJson($url, ['replacement_user_id' => $other->id])->assertUnprocessable();
        }
        $record->update(['status' => 'waitlist']);
        $this->actingAs($original->user);
        $this->postJson($url, ['replacement_user_id' => $other->id, 'from_waitlist' => true])->assertUnprocessable();
        $this->postJson($url, ['replacement_user_id' => $waiting->id, 'from_waitlist' => true, 'idempotency_key' => 'replace-a'])
            ->assertOk()->assertJsonPath('data.yes_count', 1)->assertJsonPath('data.waitlist_count', 0)
            ->assertJsonPath('data.can_join', false);
        $this->assertNull($record->refresh()->waitlist_position);
        $this->assertSame($original->payment_id, $record->payment_id);
        foreach (['replace-a', 'replace-b'] as $key) {
            $this->postJson($url, ['replacement_user_id' => $other->id, 'idempotency_key' => $key])->assertUnprocessable();
        }
        $this->assertSame([$waiting->id], $event->participantRecords()->where('status', 'yes')->pluck('user_id')->all());
    }

    public function test_replacement_respects_current_visibility_consent_deadline_and_check_in(): void
    {
        [$event, $original] = $this->paidParticipant();
        $other = User::factory()->create();
        $url = "/api/v1/events/{$event->id}/participation/substitute";
        $payload = ['replacement_user_id' => $other->id];
        $this->actingAs($original->user);
        $this->postJson($url, $payload)->assertForbidden();
        $event->club->users()->attach($other->id, ['role' => 'member', 'membership_status' => 'inactive']);
        $this->postJson($url, $payload)->assertForbidden();
        $event->club->users()->updateExistingPivot($other->id, ['membership_status' => 'active']);
        $event->forceFill(['participation_consent_required' => true])->save();
        $this->postJson($url, $payload)->assertUnprocessable();
        $event->forceFill(['participation_consent_required' => false, 'participant_response_deadline_at' => now()->subMinute()])->save();
        $this->postJson($url, $payload)->assertUnprocessable();
        $event->forceFill(['participant_response_deadline_at' => null])->save();
        $original->forceFill(['checked_in_at' => now()])->save();
        $this->postJson($url, $payload)->assertUnprocessable();
        $this->assertSame('yes', $original->fresh()->status);
        $this->assertSame(1, $event->participantRecords()->count());
    }

    public function test_cancelling_a_paid_place_promotes_the_waitlist_before_checking_minimum_attendance(): void
    {
        [$event, $original] = $this->paidParticipant(['max_participants' => 1, 'min_participants' => 1]);
        $next = User::factory()->create();
        $event->club->users()->attach($next->id, ['role' => 'member', 'membership_status' => 'active']);
        $this->actingAs($next)->postJson("/api/v1/events/{$event->id}/participation", ['status' => 'yes'])
            ->assertOk()->assertJsonPath('data.my_participation_status', 'waitlist');
        $this->actingAs($original->user)->postJson("/api/v1/events/{$event->id}/participation/cancel", ['refund' => false])
            ->assertOk()->assertJsonPath('data.status', 'scheduled')->assertJsonPath('data.yes_count', 1)
            ->assertJsonPath('data.waitlist_count', 0);
        $promoted = $event->participantRecords()->where('user_id', $next->id)->sole();
        $this->assertSame('yes', $promoted->status);
        $this->assertNull($promoted->payment_id);
    }

    public function test_explicit_waitlisting_cannot_skip_the_consent_needed_when_a_seat_opens(): void
    {
        [$event] = $this->paidParticipant(['max_participants' => 1, 'participation_consent_required' => true]);
        $next = User::factory()->create();
        $event->club->users()->attach($next->id, ['role' => 'member', 'membership_status' => 'active']);
        $this->actingAs($next)->postJson("/api/v1/events/{$event->id}/participation", ['status' => 'waitlist'])
            ->assertUnprocessable()->assertJsonValidationErrors('consent_accepted');
        $this->post(route('auth.events.join', $event), ['status' => 'waitlist'])
            ->assertSessionHasErrors('consent_accepted');
        $this->assertSame(1, $event->participantRecords()->count());
    }

    public function test_waitlist_respects_unavailability_for_the_training_day(): void
    {
        [$event] = $this->paidParticipant(['max_participants' => 1]);
        $next = User::factory()->create();
        $event->club->users()->attach($next->id, ['role' => 'member', 'membership_status' => 'active']);
        TrainingAvailabilityStatus::create([
            'user_id' => $next->id, 'created_by' => $next->id, 'status' => 'unavailable',
            'visibility' => 'trainer', 'starts_on' => $event->start_time->toDateString(),
        ]);
        $this->actingAs($next)->postJson("/api/v1/events/{$event->id}/participation", ['status' => 'waitlist'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame(1, $event->participantRecords()->count());
    }

    public function test_cancellation_below_minimum_cancels_event_state(): void
    {
        [$event, $participant] = $this->paidParticipant(['min_participants' => 2]);
        $second = User::factory()->create();

        EventParticipant::query()->create([
            'event_id' => $event->id,
            'user_id' => $second->id,
            'status' => 'yes',
            'lifecycle_status' => 'confirmed',
        ]);

        Sanctum::actingAs($participant->user);

        $this->postJson("/api/v1/events/{$event->id}/participation/cancel", [
            'reason' => 'Cannot attend',
            'refund' => false,
            'idempotency_key' => 'minimum-cancel-1',
        ])->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('cancelled', $event->fresh()->status);
        $this->assertSame('minimum_participants_not_reached', $event->fresh()->cancellation_reason);
    }

    public function test_both_channels_cancel_once_and_notify_only_eligible_registrations(): void
    {
        foreach (['web', 'api'] as $channel) {
            [$event, $confirmed] = $this->paidParticipant();
            $club = $event->club;
            $owner = User::findOrFail($event->user_id);
            $expected = [$confirmed->user_id];
            foreach (['late', 'waitlist', 'no', 'inactive'] as $status) {
                $user = User::factory()->create();
                $club->users()->attach($user->id, [
                    'role' => 'member',
                    'membership_status' => $status === 'inactive' ? 'inactive' : 'active',
                ]);
                $event->participants()->attach($user->id, ['status' => $status === 'inactive' ? 'yes' : $status]);
                if (in_array($status, ['late', 'waitlist'], true)) {
                    $expected[] = $user->id;
                }
            }

            $this->actingAs($owner);
            $web = route('auth.events.cancel', $event);
            $api = '/api/v1/events/'.$event->id.'/cancel';
            $reason = 'Wasserschaden';
            if ($channel === 'web') {
                $this->post($web, ['reason' => $reason])->assertRedirect();
                $this->postJson($api)->assertOk();
            } else {
                $this->postJson($api, ['reason' => $reason])->assertOk();
                $this->post($web)->assertRedirect();
            }

            $this->get(route('auth.events.calendar', $event))->assertOk()->assertSee('STATUS:CANCELLED', false);
            $this->assertSame($reason, $event->fresh()->cancellation_reason);
            $this->assertSame('event_cancelled', $confirmed->fresh()->lifecycle_status);
            $this->assertSame(1, Payment::where('user_id', $confirmed->user_id)->where('purpose', 'event_refund')->count());
            $messages = Notification::where('type', 'event.cancelled')->get()
                ->filter(fn ($row) => $row->data['event_id'] === $event->id);
            $this->assertEqualsCanonicalizing($expected, $messages->pluck('user_id')->all());
            foreach ($messages as $message) {
                $this->assertSame(route('auth.events.show', $event), $message->data['url']);
                $this->assertSame('airmius://events/'.$event->id, $message->data['mobile_url']);
                $this->assertStringNotContainsString($reason, $message->data['body']);
            }

            $this->actingAs($confirmed->user)
                ->getJson('/api/v1/events/'.$event->id)
                ->assertOk()->assertJsonPath('data.can_join', false)->assertJsonPath('data.my_participation_status', null);
            $this->postJson(route('auth.events.join', $event), ['status' => 'yes'])->assertForbidden();
        }
    }

    public function test_previous_rsvp_does_not_keep_organization_export_or_discussion_open_after_membership_ends(): void
    {
        [$event, $participant] = $this->paidParticipant();
        $this->actingAs($participant->user);
        $export = route('auth.events.calendar', $event);
        $this->get($export)->assertOk();
        $event->club->users()->updateExistingPivot($participant->user_id, ['membership_status' => 'inactive']);
        $this->get($export)->assertForbidden();
        $this->getJson('/api/v1/events/'.$event->id.'/calendar.ics')->assertForbidden();
        $this->postJson(route('auth.events.join', $event), ['status' => 'late'])->assertForbidden();
        $this->postJson(route('auth.events.comments.store', $event), ['content' => 'Test'])->assertForbidden();
        $this->assertSame('yes', $participant->fresh()->status);
        $this->assertSame(0, $event->comments()->count());
    }

    public function test_roster_and_comment_alerts_do_not_share_private_registration_data(): void
    {
        [$event, $participant] = $this->paidParticipant();
        $participant->forceFill([
            'response_reason' => 'Private response',
            'absence_reason' => 'Private absence',
            'camp_dietary_notes' => 'Private notes',
            'camp_emergency_contact_snapshot' => ['name' => 'Emergency contact'],
        ])->save();
        $member = User::factory()->create();
        $event->club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $this->actingAs($member);
        $this->get(route('auth.events.show', $event))->assertOk()
            ->assertInertia(fn ($page) => $page->where('event.participants.0.pivot', ['status' => 'yes'])
                ->missing('event.participants.0.email')->missing('event.penalty_fees'));
        $this->getJson('/api/v1/events/'.$event->id)
            ->assertOk()->assertJsonPath('data.participants.0.pivot', ['status' => 'yes'])
            ->assertJsonMissingPath('data.participants.0.email');
        $this->actingAs($participant->user)->getJson('/api/v1/events/'.$event->id)
            ->assertOk()->assertJsonPath('data.participants.0.pivot.response_reason', 'Private response');
        $event->club->users()->updateExistingPivot($participant->user_id, ['membership_status' => 'inactive']);
        $this->actingAs(User::findOrFail($event->user_id));
        $this->post(route('auth.events.comments.store', $event), ['content' => 'Not in push payload'])->assertRedirect();
        $this->postJson('/api/v1/events/'.$event->id.'/comments', ['content' => 'From app'])->assertCreated();
        $comments = Notification::where('type', 'event.comment')->get();
        $this->assertCount(2, $comments);
        foreach ($comments as $comment) {
            $this->assertSame($member->id, $comment->user_id);
            $this->assertSame('airmius://events/'.$event->id, $comment->data['deep_link']);
            $this->assertStringNotContainsString('Not in push payload', $comment->data['body']);
        }
    }

    public function test_polls_respect_the_event_boundary_deadline_cancellation_and_one_vote_per_user(): void
    {
        $owner = User::factory()->create();
        $voter = User::factory()->create();
        $outsider = User::factory()->create();
        $event = Event::create([
            'user_id' => $owner->id, 'title' => 'Poll', 'type' => 'training',
            'visibility' => 'private', 'status' => 'scheduled', 'start_time' => now()->addDay(),
        ]);
        $event->participants()->attach($voter, ['status' => 'yes']);
        $path = '/api/v1/events/'.$event->id.'/decisions';
        $input = ['question' => 'Where?', 'options' => ['East', 'West']];
        $this->actingAs($voter)->postJson($path, $input)->assertForbidden();
        $this->actingAs($owner)->postJson($path, $input + ['closes_at' => now()->subMinute()])->assertUnprocessable();
        $this->postJson($path, ['question' => 'A?', 'options' => ['A', 'a']])->assertUnprocessable();
        $poll = $this->postJson($path, $input)->assertCreated()->assertJsonPath('data.status', 'open')->json('data');
        $other = $this->postJson($path, $input + ['closes_at' => now()->addMinutes(15)])->assertCreated()->json('data');
        $vote = $path.'/'.$poll['id'].'/vote';
        $first = ['option_id' => $poll['options'][0]['id']];
        $second = ['option_id' => $poll['options'][1]['id']];
        $this->actingAs($outsider)->postJson($vote, $first)->assertForbidden();
        $this->actingAs($voter)->postJson($vote, ['option_id' => $other['options'][0]['id']])->assertNotFound();
        $this->postJson($vote, $first)->assertOk();
        $this->postJson($vote, $second)->assertOk();
        $this->getJson($path)->assertJsonPath('data.1.votes', 1)
            ->assertJsonPath('data.1.my_option_id', $second['option_id'])
            ->assertJsonPath('data.1.options.0.votes', 0)->assertJsonPath('data.1.options.1.votes', 1);
        $this->postJson($path.'/'.$poll['id'].'/close')->assertForbidden();
        $this->travel(16)->minutes();
        $this->getJson($path)->assertJsonPath('data.0.status', 'closed');
        $this->postJson($path.'/'.$other['id'].'/vote', ['option_id' => $other['options'][0]['id']])->assertUnprocessable();
        $event->update(['status' => 'cancelled']);
        $this->getJson($path)->assertJsonPath('data.1.status', 'closed');
        $this->postJson($vote, $first)->assertUnprocessable();
        $this->actingAs($owner)->postJson($path, $input)->assertUnprocessable();
    }

    public function test_decline_reason_is_required_consistently_without_blocking_a_withdrawal(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $event = Event::create([
            'user_id' => $owner->id, 'title' => 'RSVP', 'type' => 'training',
            'visibility' => 'public', 'status' => 'scheduled', 'start_time' => now()->addDay(),
            'participant_response_required' => true,
        ]);
        $path = route('auth.events.join', $event);
        $api = '/api/v1/events/'.$event->id.'/participation';
        $this->actingAs($member)->post($path, ['status' => 'yes'])->assertSessionHasNoErrors();
        $this->post($path, ['status' => 'no', 'response_reason' => '  '])->assertSessionHasErrors('response_reason');
        $this->postJson($api, ['status' => 'no'])->assertUnprocessable()->assertJsonValidationErrors('response_reason');
        $this->assertSame('yes', $event->participantRecords()->sole()->status);
        $this->postJson($api, ['status' => 'no', 'response_reason' => 'Terminkollision'])->assertOk();
        $this->assertSame('Terminkollision', $event->participantRecords()->sole()->response_reason);
        $this->post($path, ['status' => 'no'])->assertSessionHasNoErrors();
        $this->assertFalse($event->participantRecords()->exists());
        $this->post($path, ['status' => 'no', 'response_reason' => 'Dienstreise'])->assertSessionHasNoErrors();
        $this->assertSame('Dienstreise', $event->participantRecords()->sole()->response_reason);

        $this->deleteJson($api)->assertOk()
            ->assertJsonPath('data.my_participation_status', null)
            ->assertDontSee('Dienstreise');
        $this->assertFalse($event->participantRecords()->exists());
        $withdrawal = Notification::query()
            ->where('user_id', $owner->id)
            ->where('type', 'event.participation_response')
            ->latest('id')->firstOrFail();
        $this->assertSame('withdrawn', $withdrawal->data['participation_action']);
        $this->assertNull($withdrawal->data['response_reason'] ?? null);

        $this->post($path, ['status' => 'yes'])->assertSessionHasNoErrors();
        $this->assertNull($event->participantRecords()->sole()->response_reason);
        $this->actingAs($owner)->getJson('/api/v1/events/'.$event->id)
            ->assertOk()->assertDontSee('Dienstreise')->assertDontSee('Terminkollision');
    }

    public function test_web_and_mobile_share_last_seat_withdrawal_and_waitlist_order(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();
        $event = Event::create([
            'user_id' => $owner->id, 'title' => 'Final seat', 'type' => 'training',
            'visibility' => 'public', 'status' => 'scheduled', 'start_time' => now()->addDay(),
            'max_participants' => 1,
        ]);
        $path = route('auth.events.join', $event);
        $api = '/api/v1/events/'.$event->id.'/participation';
        $this->actingAs($first)->post($path, ['status' => 'yes'])->assertSessionHasNoErrors();
        $this->actingAs($second)->postJson($api, ['status' => 'yes'])->assertOk()
            ->assertJsonPath('data.my_participation_status', 'waitlist');
        $this->actingAs($third)->post($path, ['status' => 'waitlist'])->assertSessionHasNoErrors();
        $this->assertSame(1, $event->participantRecords()->where('status', 'yes')->count());
        $this->actingAs($first)->post($path, ['status' => 'yes'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('event_participants', ['event_id' => $event->id, 'user_id' => $first->id]);
        $this->assertSame([$second->id], $event->participantRecords()->where('status', 'yes')->pluck('user_id')->all());
        $this->actingAs($second)->postJson($api, ['status' => 'no'])->assertOk();
        $this->assertSame([$third->id], $event->participantRecords()->where('status', 'yes')->pluck('user_id')->all());
        $event->forceFill(['participant_response_deadline_at' => now()->subMinute()])->save();
        $this->actingAs($first)->post($path, ['status' => 'yes'])->assertSessionHasErrors('status');
        $this->assertSame(1, $event->participantRecords()->where('status', 'yes')->count());
    }

    private function paidParticipant(array $eventOverrides = []): array
    {
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $club->users()->attach($user->id, ['role' => 'member', 'membership_status' => 'active']);

        $event = Event::query()->create(array_merge([
            'club_id' => $club->id,
            'user_id' => $owner->id,
            'title' => 'Paid Clinic',
            'type' => 'training',
            'visibility' => 'organization',
            'status' => 'scheduled',
            'start_time' => now()->addDay(),
            'member_price_cents' => 1500,
            'min_participants' => null,
        ], $eventOverrides));

        $payment = Payment::query()->create([
            'club_id' => $club->id,
            'user_id' => $user->id,
            'purpose' => 'event_registration',
            'amount' => 15,
            'status' => 'paid',
            'method' => 'bank_transfer',
            'reference' => 'EVT-'.$event->id,
            'paid_at' => now(),
        ]);

        $participant = EventParticipant::query()->create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'payment_id' => $payment->id,
            'status' => 'yes',
            'rsvp_status' => 'yes',
            'lifecycle_status' => 'confirmed',
        ]);
        $participant->setRelation('user', $user);

        return [$event, $participant, $payment];
    }
}
