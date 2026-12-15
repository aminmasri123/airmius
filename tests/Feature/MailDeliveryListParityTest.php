<?php

namespace Tests\Feature;

use App\Models\MailDelivery;
use App\Models\MailSenderAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MailDeliveryListParityTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        Mail::fake();
        Queue::fake();
        $user = User::factory()->create(['language' => 'de']);
        $user->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->actingAs($user);

        return $user;
    }

    private function delivery(string $status, string $key): MailDelivery
    {
        return MailDelivery::create([
            'dedupe_key' => $key, 'mail_type' => 'invoice.created', 'status' => $status,
            'recipient_name' => 'Testkontakt', 'recipient_email' => 'qa@example.test',
            'recipient_id' => auth()->id(), 'primary_category' => 'billing', 'attempts' => 3,
            'error_message' => 'internal-only-diagnostic',
            'context' => [
                'token' => 'internal-only-token', 'recipient_snapshot' => [['name' => 'internal-only-contact']],
                'preview' => ['body' => 'internal-only-preview'], 'invoice_id' => 42,
                'resolved_by' => ['password' => 'internal-only-nested'],
            ],
        ]);
    }

    public function test_both_lists_restrict_diagnostic_context_and_support_late_pages_and_legacy_requests(): void
    {
        $this->manager();
        foreach (range(0, 100) as $index) {
            $delivery = $this->delivery('failed', "failed-$index");
            $oldest ??= $delivery;
        }
        $query = '?type=invoice.created&status=failed&page=6';
        $web = $this->get('/admin/mail-center'.$query)->assertOk();
        $web->assertInertia(fn ($page) => $page->where('deliveries.total', 101)
            ->where('deliveries.data.0.id', $oldest->id)->where('deliveries.data.0.attempts', 3)
            ->where('deliveries.data.0.resendable', true)->where('deliveries.data.0.resolvable', true));
        $this->assertStringNotContainsString('internal-only-', $web->getContent());
        $api = $this->getJson('/api/v1/admin/mail'.$query.'&per_page=20')->assertOk()
            ->assertJsonPath('data.pagination.total', 101)->assertJsonPath('data.deliveries.0.id', $oldest->id)
            ->assertJsonPath('data.deliveries.0.error_message', __('mail_delivery.failed'))
            ->assertJsonPath('data.deliveries.0.context.invoice_id', 42);
        $this->assertStringNotContainsString('internal-only-', $api->getContent());
        $this->getJson('/api/v1/admin/mail')->assertOk()->assertJsonCount(100, 'data.deliveries');
        $this->get('/admin/mail-center?status=sent&page=6')->assertInertia(fn ($page) => $page
            ->where('deliveries.current_page', 1)->where('deliveries.total', 0));
        $this->assertArrayHasKey('recipient_snapshot', $oldest->fresh()->context);
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_job_and_audit_details_do_not_expose_transport_diagnostics(): void
    {
        $manager = $this->manager();
        DB::table('failed_jobs')->insert([
            'uuid' => (string) str()->uuid(), 'connection' => 'database', 'queue' => 'mail',
            'payload' => '{}', 'exception' => "internal-only-transport\ntrace", 'failed_at' => now(),
        ]);
        MailSenderAudit::create([
            'actor_id' => $manager->id, 'category' => 'billing', 'action' => 'sender.test_failed',
            'after' => ['error' => 'internal-only-audit', 'mailer' => 'smtp'],
        ]);
        $web = $this->get('/admin/mail-center')->assertOk();
        $api = $this->getJson('/api/v1/admin/mail')->assertOk()
            ->assertJsonPath('data.queue.recent_failed_jobs.0.queue', 'mail');
        foreach ([$web, $api] as $response) {
            $this->assertStringNotContainsString('internal-only-', $response->getContent());
        }
    }

    public function test_pending_and_finished_states_are_filterable_but_cannot_be_resolved(): void
    {
        $this->manager();
        foreach (['scheduled', 'queued', 'cancelled', 'sent', 'resolved'] as $status) {
            $row = $this->delivery($status, $status);
            $this->get('/admin/mail-center?status='.$status)->assertOk()->assertInertia(fn ($page) => $page
                ->where('deliveries.data.0.id', $row->id)->where('deliveries.data.0.resendable', false)
                ->where('deliveries.data.0.resolvable', false));
            $this->getJson('/api/v1/admin/mail?status='.$status)->assertOk()->assertJsonCount(1, 'data.deliveries')
                ->assertJsonPath('data.deliveries.0.status', $status);
            $this->putJson('/admin/mail-center/'.$row->id.'/resolve')->assertStatus(409);
            $this->putJson('/api/v1/admin/mail/deliveries/'.$row->id.'/resolve')->assertStatus(409);
            $this->assertSame($status, $row->fresh()->status);
        }
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }

    public function test_other_permissions_and_a_revoked_manager_cannot_read_the_log(): void
    {
        $former = $this->manager();
        $delivery = $this->delivery('failed', 'forbidden');
        $this->getJson('/api/v1/admin/mail')->assertOk()->assertJsonCount(1, 'data.deliveries');
        $former->revokePermissionTo('system.manage');
        $other = User::factory()->create();
        $other->givePermissionTo(Permission::findOrCreate('billing.manage', 'web'));
        foreach ([$former->fresh(), $other] as $user) {
            $this->actingAs($user)->get('/admin/mail-center')->assertForbidden()->assertDontSee('qa@example.test');
            $this->getJson('/api/v1/admin/mail')->assertForbidden()->assertJsonMissingPath('data.deliveries');
            $this->putJson('/admin/mail-center/'.$delivery->id.'/resolve')->assertForbidden();
            $this->putJson('/api/v1/admin/mail/deliveries/'.$delivery->id.'/resolve')->assertForbidden();
        }
        $this->assertSame('failed', $delivery->fresh()->status);
    }

    public function test_a_skipped_delivery_can_be_resolved_once_across_clients_without_sending(): void
    {
        $manager = $this->manager();
        $delivery = $this->delivery('skipped', 'throttled');
        $delivery->update([
            'context' => ['invoice_id' => 42, 'throttle_seconds' => 45],
            'error_message' => 'Skipped by throttle.',
        ]);
        $this->getJson('/api/v1/admin/mail?status=skipped')->assertOk()
            ->assertJsonPath('data.deliveries.0.resolvable', true)
            ->assertJsonPath('data.deliveries.0.error_message', 'Versand wegen zu vieler Anfragen übersprungen.')
            ->assertJsonPath('data.deliveries.0.context.throttle_seconds', 45);
        $this->putJson('/api/v1/admin/mail/deliveries/'.$delivery->id.'/resolve')->assertOk()
            ->assertJsonPath('data.status', 'resolved');
        $this->putJson('/admin/mail-center/'.$delivery->id.'/resolve')->assertStatus(409);
        $this->assertSame($manager->id, $delivery->fresh()->context['resolved_by']);
        $this->get('/admin/mail-center?status=resolved')->assertInertia(fn ($page) => $page
            ->where('deliveries.data.0.resolvable', false)->where('deliveries.data.0.resendable', false));
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
    }
}
