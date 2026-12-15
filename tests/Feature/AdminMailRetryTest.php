<?php

namespace Tests\Feature;

use App\Http\Controllers\MailCenterController;
use App\Models\Club;
use App\Models\Invoice;
use App\Models\MailDelivery;
use App\Models\MailSenderSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminMailRetryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        Http::preventStrayRequests();
        config(['mail.default' => 'array', 'mail.mailers.array.transport' => 'array']);
        $this->owner = User::factory()->create(['email' => 'owner@airmius.test']);
        $this->manager = User::factory()->create(['email' => 'operator@airmius.test']);
        $this->manager->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->actingAs($this->manager);
    }

    private function admin(): void
    {
        $this->manager->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->manager->forceFill(['two_factor_secret' => 'test-only', 'two_factor_confirmed_at' => now()])->save();
        Sanctum::actingAs($this->manager, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
    }

    private function delivery(string $status = 'failed', ?int $invoice = null): MailDelivery
    {
        return MailDelivery::create([
            'dedupe_key' => fake()->uuid(), 'status' => $status,
            'recipient_id' => $this->owner->id, 'recipient_email' => $this->owner->email,
            'mail_type' => $invoice ? 'invoice.created' : 'inactive_account.first',
            'primary_category' => 'system', 'context' => ['invoice_id' => $invoice, 'private' => 'do-not-copy'],
        ]);
    }

    private function api(MailDelivery $delivery): string
    {
        return "/api/v1/admin/mail/deliveries/{$delivery->id}/resend";
    }

    private function web(MailDelivery $delivery): string
    {
        return "/admin/mail-center/{$delivery->id}/resend";
    }

    private function sent(): int
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    }

    public function test_ineligible_states_and_changed_or_missing_addresses_cannot_trigger_a_retry(): void
    {
        foreach (['sent', 'resolved', 'cancelled', 'queued', 'processing', 'scheduled'] as $state) {
            $delivery = $this->delivery($state);
            $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable()
                ->assertJsonValidationErrors('resend')->assertJsonMissingPath('data.processed');
            $this->assertSame($state, $delivery->refresh()->status);
        }
        $delivery = $this->delivery();
        $this->owner->update(['email' => 'new@airmius.test']);
        $this->post($this->web($delivery), ['category' => 'system'])->assertSessionHasErrors('resend');
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable();
        $delivery->update(['recipient_id' => null]);
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($this->api($delivery), ['category' => 'system'])->assertForbidden();
        $this->assertSame(0, $this->sent());
    }

    public function test_owner_check_uses_the_current_invoice_and_never_redirects_it_to_another_user(): void
    {
        $invoice = Invoice::create([
            'club_id' => Club::factory()->create()->id, 'user_id' => $this->owner->id,
            'number' => 'QA-INV-01', 'title' => 'Jahresbeitrag', 'amount' => '36.00',
            'status' => 'open', 'issued_at' => '2026-10-09', 'due_date' => '2026-10-31',
        ]);
        $delivery = $this->delivery('skipped', $invoice->id);
        $invoice->update(['user_id' => $this->manager->id]);
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable();
        $this->assertSame(0, $this->sent());
        $invoice->update(['user_id' => $this->owner->id]);
        $this->post($this->web($delivery), ['category' => 'system'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, $this->sent());
        $this->assertSame('resolved', $delivery->refresh()->status);
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable();
        $this->assertSame(1, $this->sent());
    }

    public function test_transport_failure_has_no_diagnostic_or_false_success_and_only_one_retryable_record(): void
    {
        $delivery = $this->delivery();
        $reject = true;
        Event::listen(MessageSending::class, function () use (&$reject, $delivery) {
            if ($reject) {
                throw new \RuntimeException('private-smtp-diagnostic');
            }
            $this->assertSame('processing', $delivery->fresh()->status);
            try {
                app(MailCenterController::class)->retryDelivery(
                    Request::create('/', 'POST', ['category' => 'system']),
                    $delivery
                );
                $this->fail('A second retry was accepted while sending.');
            } catch (ValidationException $validation) {
                $this->assertArrayHasKey('resend', $validation->errors());
            }
        });
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertUnprocessable()
            ->assertJsonMissingPath('data.processed')->assertDontSee('private-smtp-diagnostic');
        $this->assertSame('failed', $delivery->refresh()->status);
        $this->assertStringNotContainsString('private-smtp-diagnostic', $delivery->error_message);
        $this->assertDatabaseCount('mail_deliveries', 1);
        $this->assertSame(0, $this->sent());
        $reject = false;
        $this->postJson($this->api($delivery), ['category' => 'system'])->assertOk()->assertJsonPath('data.processed', true);
        $this->assertSame('resolved', $delivery->refresh()->status);
        $this->assertSame(1, $this->sent());
        $receipt = MailDelivery::where('status', 'sent')->sole();
        $this->assertSame($delivery->id, $receipt->context['resent_from_delivery_id']);
        $this->assertArrayNotHasKey('private', $receipt->context);
        $this->post($this->web($delivery), ['category' => 'system'])->assertSessionHasErrors('resend');
        $this->assertSame(1, $this->sent());
    }

    public function test_test_sender_requires_super_admin_and_a_positive_transport_result(): void
    {
        $url = '/api/v1/admin/mail/senders/system/test';
        $this->postJson($url)->assertForbidden();
        $this->admin();
        $this->postJson($url)->assertOk()->assertJsonPath('data.processed', true);
        $this->assertSame(1, $this->sent());
        Event::listen(MessageSending::class, fn () => false);
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('sender_test')->assertJsonMissingPath('data.processed');
        $this->assertDatabaseHas('mail_sender_audits', ['action' => 'sender.test_failed']);
        $this->postJson($this->api($this->delivery()), ['category' => 'system'])->assertUnprocessable();
        $this->assertSame(1, $this->sent());
    }

    public function test_empty_and_omitted_optional_smtp_values_do_not_remove_the_password(): void
    {
        $this->admin();
        $url = '/api/v1/admin/mail/senders/system';
        $value = ' leading and trailing spaces ';
        $base = ['from_address' => 'system@airmius.test', 'active' => true];
        $this->putJson($url, $base + ['new_password' => $value])->assertOk()->assertDontSee(trim($value));
        $this->putJson($url, $base + ['host' => '', 'port' => '', 'scheme' => '', 'username' => '', 'new_password' => ''])
            ->assertOk()->assertDontSee(trim($value));
        $setting = MailSenderSetting::where('category', 'system')->sole();
        $this->assertSame($value, $setting->password);
        $this->assertNotSame($value, $setting->getRawOriginal('password'));
        $this->assertSame('system@airmius.test', $setting->username);
    }
}
