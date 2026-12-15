<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\SupportTicket;
use App\Models\SupportTicketConfidentialAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SupportTicketLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(User $owner, array $extra = []): SupportTicket
    {
        return SupportTicket::create(array_replace([
            'user_id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email,
            'subject' => 'Lifecycle test', 'message' => 'Private lifecycle test message',
            'category' => 'technical', 'priority' => 'normal', 'status' => 'open',
        ], $extra));
    }

    private function operator(): User
    {
        Permission::findOrCreate('support.tickets', 'web');
        $operator = User::factory()->create();
        $operator->givePermissionTo('support.tickets');

        return $operator;
    }

    public function test_admin_notification_can_open_an_older_ticket_but_keeps_scope_and_inbox_filters(): void
    {
        $requester = User::factory()->create();
        $old = $this->ticket($requester, ['subject' => 'An older case']);
        $safety = $this->ticket($requester, ['category' => 'safety', 'is_confidential' => true]);
        for ($i = 0; $i < 100; $i++) {
            $newest = $this->ticket($requester);
        }

        Sanctum::actingAs($this->operator());
        $path = '/api/v1/admin/support/tickets';
        $this->getJson($path)->assertOk()->assertJsonCount(100, 'data.tickets')
            ->assertJsonPath('data.tickets.0.id', $newest->id);
        $this->getJson($path.'?focus_ticket_id='.$old->id)->assertOk()->assertJsonCount(100, 'data.tickets')
            ->assertJsonPath('data.tickets.0.id', $old->id)->assertJsonPath('data.tickets.1.id', $newest->id);
        $this->getJson($path.'?focus_ticket_id='.$safety->id)->assertOk()
            ->assertJsonPath('data.tickets.0.id', $newest->id)
            ->assertJsonMissing(['id' => $safety->id, 'category' => 'safety']);
        $this->getJson($path.'?status=closed&focus_ticket_id='.$old->id)
            ->assertOk()->assertJsonCount(0, 'data.tickets');
    }

    public function test_lost_confirmation_only_creates_one_ticket_even_after_a_priority_change(): void
    {
        $requester = User::factory()->create();
        $path = '/api/v1/support/tickets';
        $data = [
            'submission_id' => str_repeat('a', 32), 'recipient' => 'airmius',
            'subject' => 'Form', 'message' => 'My original question',
            'category' => 'technical', 'priority' => 'normal',
        ];
        Sanctum::actingAs($requester);
        $id = $this->postJson($path, $data)->assertCreated()->assertJsonMissingPath('data.submission_id')->json('data.id');
        SupportTicket::findOrFail($id)->update(['priority' => 'high']);
        $this->postJson($path, $data)->assertCreated()->assertJsonPath('data.id', $id)->assertJsonPath('data.priority', 'high');
        $this->postJson($path, ['message' => 'New text without a new key'] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors('submission_id');
        $this->assertSame(1, SupportTicket::where('user_id', $requester->id)->count());
        $this->postJson($path, ['submission_id' => str_repeat('b', 32)] + $data)->assertCreated();
        $this->assertSame(2, SupportTicket::where('user_id', $requester->id)->count());
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($path, $data)->assertCreated()->assertJsonMissing(['id' => $id]);
    }

    public function test_reply_retry_checks_current_permission_and_does_not_notify_or_reopen_twice(): void
    {
        $owner = User::factory()->create();
        $operator = $this->operator();
        $ticket = $this->ticket($owner);
        $path = '/api/v1/support/tickets/'.$ticket->id.'/messages';
        $data = ['submission_id' => str_repeat('c', 32), 'body' => 'Staff response'];
        Sanctum::actingAs($operator);
        $id = $this->postJson($path, $data)->assertCreated()->json('data.message.id');
        $ticket->update(['status' => 'closed']);
        $this->postJson($path, $data)->assertCreated()->assertJsonPath('data.message.id', $id)
            ->assertJsonPath('data.status', 'closed')->assertJsonPath('data.can_reply', false);
        $this->postJson($path, ['body' => 'New reply'] + $data)->assertUnprocessable()->assertJsonValidationErrors('submission_id');
        $this->assertSame(1, $ticket->messages()->count());
        $this->assertSame(1, Notification::where('type', 'support.ticket_reply')->where('user_id', $owner->id)->count());
        $operator->revokePermissionTo('support.tickets');
        Sanctum::actingAs($operator->fresh());
        $this->postJson($path, $data)->assertForbidden();
    }

    public function test_assignee_email_is_only_visible_to_operators(): void
    {
        $owner = User::factory()->create();
        $operator = $this->operator();
        $ticket = $this->ticket($owner, ['assigned_to' => $operator->id]);
        $url = "/api/v1/support/tickets/{$ticket->id}";

        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.assignee.name', $operator->name)
            ->assertJsonMissingPath('data.assignee.email')->assertDontSee($operator->email);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($operator);
        $this->getJson($url)->assertOk()->assertJsonPath('data.assignee.email', $operator->email);
    }

    public function test_withdrawal_keeps_history_blocks_replies_and_reopening_and_notifies_assignee_once(): void
    {
        $owner = User::factory()->create();
        $operator = $this->operator();
        $ticket = $this->ticket($owner, ['assigned_to' => $operator->id, 'response_due_at' => now()->subDay(), 'due_at' => now()->subHour()]);
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/messages", ['body' => 'Existing message'])->assertCreated();
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.can_withdraw', false);
        $timestamp = $ticket->fresh()->withdrawn_at->toJSON();
        $this->travel(5)->minutes();
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertOk()->assertJsonPath('data.withdrawn_at', $timestamp);
        $this->getJson("/api/v1/support/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.can_reply', false)->assertJsonCount(1, 'data.messages')->assertJsonPath('data.sla.is_overdue', false);
        $this->getJson('/api/v1/support/tickets')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/messages", ['body' => 'Blocked reply'])->assertUnprocessable();
        Sanctum::actingAs($operator);
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/messages", ['body' => 'Blocked staff reply'])->assertUnprocessable();
        $this->patchJson("/api/v1/admin/support/tickets/{$ticket->id}", ['status' => 'open'])->assertUnprocessable();
        $this->getJson('/api/v1/admin/support/tickets?overdue=1')->assertOk()->assertJsonCount(0, 'data.tickets');
        $this->assertSame(1, Notification::where('type', 'support.inbox.withdrawn')->where('user_id', $operator->id)->count());
        $this->assertDatabaseHas('support_tickets', ['id' => $ticket->id, 'message' => 'Private lifecycle test message']);
    }

    public function test_hiding_is_private_reversible_and_does_not_stop_processing(): void
    {
        $owner = User::factory()->create();
        $operator = $this->operator();
        $ticket = $this->ticket($owner);
        $other = $this->ticket(User::factory()->create(), ['requester_hidden_at' => now()]);
        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/support/tickets/{$ticket->id}/visibility", ['hidden' => true])->assertOk()->assertJsonPath('data.status', 'open');
        $this->getJson('/api/v1/support/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/support/tickets?hidden=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ticket->id);
        $this->getJson("/api/v1/support/tickets/{$ticket->id}")->assertOk()->assertJsonPath('data.can_reply', true);
        Sanctum::actingAs($operator);
        $this->getJson('/api/v1/admin/support/tickets')->assertOk()->assertJsonCount(2, 'data.tickets');
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/messages", ['body' => 'Still processing'])->assertCreated();
        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/support/tickets/{$ticket->id}/visibility", ['hidden' => false])->assertOk()->assertJsonPath('data.requester_hidden_at', null);
        $this->getJson('/api/v1/support/tickets')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/support/tickets?hidden=1')->assertJsonCount(0, 'data');
        $this->assertNotNull($other->fresh()->requester_hidden_at);
    }

    public function test_other_users_and_support_cannot_change_requester_lifecycle(): void
    {
        $ticket = $this->ticket(User::factory()->create());
        foreach ([User::factory()->create(), $this->operator()] as $other) {
            Sanctum::actingAs($other);
            $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertForbidden();
            $this->patchJson("/api/v1/support/tickets/{$ticket->id}/visibility", ['hidden' => true])->assertForbidden();
        }
        $this->assertNull($ticket->fresh()->withdrawn_at);
        $this->assertNull($ticket->fresh()->requester_hidden_at);
    }

    public function test_closed_tickets_can_be_hidden_but_cannot_be_withdrawn_and_input_is_validated(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        foreach (['resolved', 'closed'] as $status) {
            $ticket = $this->ticket($owner, ['status' => $status]);
            $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertUnprocessable();
            $this->patchJson("/api/v1/support/tickets/{$ticket->id}/visibility", ['hidden' => true])->assertOk();
            $this->patchJson("/api/v1/support/tickets/{$ticket->id}/visibility", ['hidden' => 'invalid'])->assertUnprocessable();
        }
        $this->getJson('/api/v1/support/tickets?hidden=invalid')->assertUnprocessable();
    }

    public function test_confidential_withdrawal_has_an_audit_and_no_alert_to_unauthorized_assignee(): void
    {
        $owner = User::factory()->create();
        $operator = $this->operator();
        $ticket = $this->ticket($owner, ['is_confidential' => true, 'category' => 'safety', 'assigned_to' => $operator->id]);
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertOk();
        $this->postJson("/api/v1/support/tickets/{$ticket->id}/withdraw")->assertOk();
        $this->assertSame(1, SupportTicketConfidentialAudit::where('support_ticket_id', $ticket->id)->where('event', 'withdrawn')->count());
        $this->assertSame(0, Notification::where('type', 'support.inbox.withdrawn')->count());
    }
}
