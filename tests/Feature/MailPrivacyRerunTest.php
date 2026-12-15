<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedMailDelivery;
use App\Models\Club;
use App\Models\Invoice;
use App\Models\MailDelivery;
use App\Models\User;
use App\Support\TransactionalMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class MailPrivacyRerunTest extends TestCase
{
    use RefreshDatabase;

    public function test_sender_errors_and_recipient_details_do_not_enter_diagnostic_logs(): void
    {
        $user = User::factory()->create(['email' => 'private-target@example.test']);
        $lines = [];
        Event::listen(MessageLogged::class, function ($event) use (&$lines) {
            if (str_starts_with($event->message, 'Transactional mail')) {
                $lines[] = [$event->message, $event->context];
            }
        });
        $sent = app(TransactionalMail::class)->notifyWithFallback(
            $user, static fn () => throw new \RuntimeException('private-provider-note'),
            'system', 'billing', 'private-dedupe-key', 24,
            ['mail_type' => 'invoice.created', 'recipient_email' => $user->email],
        );
        $this->assertFalse($sent);
        $this->assertCount(2, $lines);
        $logs = json_encode($lines, JSON_THROW_ON_ERROR);
        foreach (['private-provider-note', 'private-dedupe-key', $user->email] as $private) {
            $this->assertStringNotContainsString($private, $logs);
        }
        $this->assertSame('Mail delivery failed.', MailDelivery::sole()->error_message);
    }

    public function test_delayed_invoice_rechecks_ownership_even_when_the_original_address_still_matches(): void
    {
        Notification::fake();
        Queue::fake();
        $user = User::factory()->create();
        $invoice = Invoice::create([
            'club_id' => Club::factory()->create()->id, 'user_id' => $user->id,
            'number' => 'QA-INV-D1', 'title' => 'Beitrag', 'amount' => '34.00',
            'status' => 'open', 'issued_at' => '2026-10-10', 'due_date' => '2026-10-31',
        ]);
        $delivery = MailDelivery::create([
            'dedupe_key' => 'delay-test', 'status' => 'queued',
            'recipient_id' => $user->id, 'recipient_email' => $user->email,
            'mail_type' => 'invoice.created', 'primary_category' => 'system',
            'context' => ['invoice_id' => $invoice->id],
        ]);
        $invoice->update(['user_id' => User::factory()->create()->id]);
        (new SendQueuedMailDelivery($delivery->id))->handle(app(TransactionalMail::class));
        Notification::assertNothingSent();
        $this->assertSame('Queued mail invoice is missing.', $delivery->refresh()->error_message);
        $this->assertSame('skipped', $delivery->status);
        Queue::assertNothingPushed();
    }
}
