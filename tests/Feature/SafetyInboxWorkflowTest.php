<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\SupportTicket;
use App\Models\SupportTicketConfidentialAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\SafetyInboxUsers;
use Tests\TestCase;

final class SafetyInboxWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/support/tickets';
    private const INBOX = '/api/v1/admin/support/tickets';

    private function report(array $users): int
    {
        Sanctum::actingAs($users['member']);
        $payload = [
            'recipient' => 'club', 'club_id' => $users['club']->id,
            'subject' => 'Nur für die Fallbearbeitung', 'message' => 'Vertraulicher Inhalt des synthetischen Testfalls',
            'category' => 'safety', 'priority' => 'urgent', 'submission_id' => bin2hex(random_bytes(16)),
        ];
        $this->postJson(self::API, ['club_id' => $users['foreign']->id] + $payload)->assertForbidden();
        $id = $this->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.is_confidential', true)->assertJsonMissingPath('data.admin_note')->json('data.id');
        $this->postJson(self::API, $payload)->assertCreated()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('support_tickets', 1);
        $this->assertDatabaseCount('support_ticket_confidential_audits', 1);

        return $id;
    }

    public function test_private_assignment_conversation_and_status_are_scoped_to_the_correct_inbox(): void
    {
        $users = SafetyInboxUsers::make();
        $id = $this->report($users);
        $detail = self::API.'/'.$id;
        $edit = self::INBOX.'/'.$id;
        $messages = $detail.'/messages';
        $inbox = self::INBOX.'?inbox=safety&query=%23'.$id;
        $alerts = Notification::where('type', 'support.inbox.new')->get();
        $this->assertEqualsCanonicalizing([$users['lead']->id, $users['staff']->id, $users['reader']->id], $alerts->pluck('user_id')->all());
        foreach ($alerts as $alert) {
            $this->assertSame('/support?tab=operations&inbox=safety&ticket='.$id, $alert->data['url']);
        }
        foreach (['normal', 'other'] as $name) {
            Sanctum::actingAs($users[$name]);
            $this->getJson(self::INBOX)->assertOk()->assertJsonCount(0, 'data.tickets');
            if ($name === 'normal') {
                $this->getJson($inbox)->assertForbidden();
            } else {
                $this->getJson($inbox)->assertOk()->assertJsonPath('data.pagination.total', 0);
            }
            $this->getJson($detail)->assertForbidden();
            $this->postJson($messages, ['body' => 'Unzulässig'])->assertForbidden();
            $this->patchJson($edit, ['status' => 'closed'])->assertForbidden();
        }
        Sanctum::actingAs($users['reader']);
        $this->getJson($inbox)->assertOk()->assertJsonPath('data.tickets.0.can_edit', false);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.can_reply', false)->assertJsonCount(0, 'data.assignees');
        $this->postJson($messages, ['body' => 'Leserecht'])->assertForbidden();
        $this->patchJson($edit, ['admin_note' => 'Nur lesend'])->assertForbidden();
        Sanctum::actingAs($users['lead']);
        $this->getJson(self::INBOX)->assertOk()->assertJsonCount(0, 'data.tickets');
        $this->getJson($inbox)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $assignees = $this->getJson($detail)->assertOk()->json('data.assignees');
        $this->assertEqualsCanonicalizing([$users['lead']->id, $users['staff']->id], array_column($assignees, 'id'));
        foreach (['normal', 'other', 'reader'] as $name) {
            $this->patchJson($edit, ['assigned_to' => $users[$name]->id])->assertForbidden();
        }
        $this->patchJson($edit, [
            'assigned_to' => $users['staff']->id, 'responsible_user_id' => $users['lead']->id,
            'admin_note' => 'Interne Notiz', 'protective_action_summary' => 'Interne Maßnahme',
        ])->assertOk()->assertJsonPath('data.assignee.id', $users['staff']->id);
        Sanctum::actingAs($users['staff']);
        $this->patchJson($edit, ['status' => 'closed'])->assertForbidden();
        $reply = ['body' => 'Vertrauliche Antwort', 'submission_id' => bin2hex(random_bytes(16))];
        $messageId = $this->postJson($messages, $reply)->assertCreated()->assertJsonPath('data.status', 'waiting_user')->json('data.message.id');
        $this->postJson($messages, $reply)->assertCreated()->assertJsonPath('data.message.id', $messageId);
        Sanctum::actingAs($users['member']);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.messages.0.body', $reply['body'])
            ->assertJsonCount(1, 'data.messages')->assertJsonMissingPath('data.admin_note')
            ->assertJsonMissingPath('data.assignee.email')->assertJsonMissingPath('data.protective_action_summary')
            ->assertJsonMissingPath('data.responsible')->assertJsonMissingPath('data.conflict_user_ids');
        $this->postJson($messages, ['body' => 'Rückmeldung zum Testfall'])->assertCreated()->assertJsonPath('data.status', 'in_progress');
        $this->assertEqualsCanonicalizing([$users['staff']->id, $users['lead']->id],
            Notification::where('type', 'support.requester_reply')->pluck('user_id')->all());
        Sanctum::actingAs($users['lead']);
        $this->patchJson($edit, ['status' => 'closed'])->assertOk();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.can_reply', false);
        $this->postJson($messages, ['body' => 'Zu spät'])->assertUnprocessable();
        Sanctum::actingAs($users['member']);
        $this->postJson($messages, ['body' => 'Zu spät'])->assertUnprocessable();
        $this->assertSame(2, SupportTicket::findOrFail($id)->messages()->count());
        $alerts = Notification::all()->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['Nur für die Fallbearbeitung', 'Vertraulicher Inhalt', 'Interne Notiz', 'Interne Maßnahme', $reply['body'], 'Rückmeldung zum Testfall', $users['member']->email] as $private) {
            $this->assertStringNotContainsString($private, $alerts);
        }
    }

    public function test_excluding_an_assigned_operator_requires_clearing_or_changing_the_assignment_together(): void
    {
        $users = SafetyInboxUsers::make();
        $id = $this->report($users);
        $staff = $users['staff'];
        $edit = self::INBOX.'/'.$id;
        Sanctum::actingAs($users['lead']);
        $this->patchJson($edit, ['assigned_to' => $staff->id])->assertOk();
        $exclude = ['conflict_user_ids' => [$staff->id]];
        $this->patchJson($edit, $exclude)->assertUnprocessable();
        $this->assertDatabaseCount('support_ticket_confidential_audits', 2);
        $this->patchJson($edit, ['assigned_to' => null] + $exclude)->assertOk()->assertJsonPath('data.assignee', null);
        $this->assertSame(3, SupportTicketConfidentialAudit::where('support_ticket_id', $id)->count());
        Sanctum::actingAs($staff);
        $this->getJson(self::INBOX.'?inbox=safety')->assertOk()->assertJsonCount(0, 'data.tickets');
        $this->getJson(self::API.'/'.$id)->assertForbidden();
        $this->patchJson($edit, ['priority' => 'normal'])->assertForbidden();
        $this->postJson(self::API.'/'.$id.'/messages', ['body' => 'Ausgeschlossen'])->assertForbidden();
    }

    public function test_support_lengths_count_unicode_characters_after_trimming(): void
    {
        $users = SafetyInboxUsers::make();
        Sanctum::actingAs($users['member']);
        $subject = str_repeat('Ü', 159).'🙂';
        $message = str_repeat('ö', 9999).'🙂';
        $payload = [
            'recipient' => 'club', 'club_id' => $users['club']->id,
            'category' => 'safety', 'priority' => 'normal',
        ];
        foreach ([['   ', ' '.str_repeat('a', 8).'🙂 '], [$subject.'a', $message.'a']] as [$title, $body]) {
            $this->postJson(self::API, ['subject' => $title, 'message' => $body] + $payload)
                ->assertUnprocessable()->assertJsonValidationErrors(['subject', 'message']);
        }
        $this->assertDatabaseCount('support_tickets', 0);
        $id = $this->postJson(self::API, ['subject' => " $subject ", 'message' => " $message "] + $payload)
            ->assertCreated()->json('data.id');
        $ticket = SupportTicket::findOrFail($id);
        $this->assertSame($subject, $ticket->subject);
        $this->assertSame($message, $ticket->message);
        $this->postJson(self::API, ['subject' => '🙂', 'message' => str_repeat('ü', 9).'🙂'] + $payload)->assertCreated();
        $path = self::API.'/'.$id.'/messages';
        foreach (['  ', ' 🙂 ', $message.'a'] as $body) {
            $this->postJson($path, ['body' => $body])->assertUnprocessable()->assertJsonValidationErrors(['body']);
        }
        $this->postJson($path, ['body' => ' 🙂ü '])->assertCreated()->assertJsonPath('data.message.body', '🙂ü');
        $this->postJson($path, ['body' => $message])->assertCreated()->assertJsonPath('data.message.body', $message);
        $this->assertSame(2, $ticket->messages()->count());
    }

    public function test_an_anonymous_case_cannot_receive_an_in_app_message_or_enter_waiting_for_user_by_reply(): void
    {
        $users = SafetyInboxUsers::make();
        $id = $this->postJson('/api/v1/safety/reports', [
            'subject' => 'Anonyme Testmeldung', 'message' => 'Dieses Beispiel ist vollständig synthetisch.',
            'anonymous' => true, 'club_id' => $users['club']->id, 'report_type' => 'safeguarding',
        ])->assertCreated()->json('data.id');
        Sanctum::actingAs($users['lead']);
        $detail = self::API.'/'.$id;
        $record = $this->getJson($detail)->assertOk()->assertJsonPath('data.requester', null)
            ->assertJsonPath('data.allow_follow_up', false);
        $reply = $this->postJson($detail.'/messages', ['body' => 'Ohne Empfänger']);
        $reply->assertUnprocessable();
        $record->assertJsonPath('data.can_reply', false);
        $this->assertDatabaseHas('support_tickets', ['id' => $id, 'status' => 'open']);
        $this->assertSame(0, SupportTicket::findOrFail($id)->messages()->count());
        $this->patchJson(self::INBOX.'/'.$id, ['admin_note' => 'Interne Bearbeitung'])->assertOk();
    }

    public function test_a_public_contact_address_does_not_create_an_in_app_recipient(): void
    {
        $users = SafetyInboxUsers::make();
        $id = $this->postJson('/api/v1/safety/reports', [
            'subject' => 'Öffentliches Formular', 'message' => 'Dieser Test hat keinen In-App-Empfänger.',
            'club_id' => $users['club']->id, 'report_type' => 'safeguarding',
            'anonymous' => false, 'allow_follow_up' => true,
            'contact_name' => 'Testkontakt', 'contact_email' => $users['member']->email,
        ])->assertCreated()->assertJsonMissingPath('data.requester')->json('data.id');
        Sanctum::actingAs($users['member']);
        $this->getJson(self::API.'/'.$id)->assertForbidden();
        Sanctum::actingAs($users['lead']);
        $this->getJson(self::API.'/'.$id)->assertOk()->assertJsonPath('data.allow_follow_up', true)
            ->assertJsonPath('data.can_reply', false)->assertJsonPath('data.requester.email', $users['member']->email);
        $this->postJson(self::API.'/'.$id.'/messages', ['body' => 'Kein Kontobezug'])
            ->assertUnprocessable()->assertJsonPath('message', __('support.responses.safety_no_reply'));
        $this->assertSame(0, SupportTicket::findOrFail($id)->messages()->count());
    }
}
