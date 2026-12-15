<?php

namespace Tests\Feature;

use App\Models\MailDelivery;
use App\Models\MailSenderAudit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminMailHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
        $this->manager = User::factory()->create(['language' => 'de']);
        $this->manager->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->actingAs($this->manager);
    }

    private function admin(): void
    {
        $this->manager->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->manager->forceFill(['two_factor_secret' => 'test-only', 'two_factor_confirmed_at' => now()])->save();
        Sanctum::actingAs($this->manager, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
    }

    public function test_mail_history_can_page_independently_and_is_limited_to_authorized_readers(): void
    {
        $time = now();
        foreach (range(1, 42) as $i) {
            $audit = MailSenderAudit::create([
                'category' => $i === 42 ? 'system' : 'billing', 'actor_id' => $this->manager->id,
                'action' => 'sender.updated', 'before' => ['username' => 'internal-only-before'],
                'after' => ['password_changed' => true, 'from_address' => "sender-$i@example.test",
                    'error' => 'internal-only-smtp', 'password' => 'internal-only-secret'],
                'ip_address' => '192.0.2.3', 'user_agent' => 'internal-only-agent',
            ]);
            $audit->forceFill(['created_at' => $time])->save();
            $first ??= $audit;
        }
        $query = '?audit_page=9&audit_category=billing';
        $this->get('/admin/mail-center'.$query)->assertInertia(fn ($p) => $p
            ->where('audits', [])->where('audit_pagination', null)->where('canManageSecrets', false));
        $this->getJson('/api/v1/admin/mail'.$query)->assertOk()
            ->assertJsonCount(0, 'data.audits')->assertJsonMissingPath('data.audits.0.actor_id');
        $this->admin();
        $web = $this->get('/admin/mail-center'.$query)->assertOk()->assertInertia(fn ($p) => $p
            ->where('audit_pagination.current_page', 3)->where('audit_pagination.total', 41)
            ->where('audits.0.id', $first->id)->where('audits.0.after.password_changed', true));
        $api = $this->getJson('/api/v1/admin/mail'.$query)->assertOk()
            ->assertJsonPath('data.audit_pagination.current_page', 3)->assertJsonCount(1, 'data.audits')
            ->assertJsonPath('data.audits.0.id', $first->id)
            ->assertJsonPath('data.audits.0.after.from_address', 'sender-1@example.test')
            ->assertJsonPath('data.audits.0.actor_id', $this->manager->id);
        foreach ([$web, $api] as $response) {
            $this->assertStringNotContainsString('internal-only-', $response->getContent());
        }
        $this->putJson('/api/v1/admin/mail/senders/system', [
            'from_address' => 'replacement@example.test', 'active' => true,
        ])->assertOk();
        $this->getJson('/api/v1/admin/mail?audit_category=system')->assertOk()
            ->assertJsonPath('data.audits.0.after.from_address', 'replacement@example.test');
        $this->manager->removeRole('super_admin');
        $this->getJson('/api/v1/admin/mail')->assertOk()->assertJsonCount(0, 'data.audits');
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_queue_groups_jobs_and_failures_paginate_with_literal_filter_but_without_payloads(): void
    {
        $now = now();
        foreach (range(1, 52) as $i) {
            $queue = $i === 52 ? 'qaXmail' : 'qa_mail';
            $id = DB::table('jobs')->insertGetId([
                'queue' => $queue, 'attempts' => 2, 'created_at' => $now->timestamp,
                'available_at' => $now->timestamp, 'payload' => $i === 2 ? 'invalid' : json_encode([
                    'displayName' => 'App\\Jobs\\Job'.sprintf('%03d', $i), 'data' => 'internal-only-payload',
                ]),
            ]);
            $failure = DB::table('failed_jobs')->insertGetId([
                'uuid' => (string) str()->uuid(), 'connection' => 'database', 'queue' => $queue,
                'failed_at' => $now, 'exception' => 'internal-only-exception', 'payload' => 'internal-only-failed-job',
            ]);
            $first ??= $id;
            $failed ??= $failure;
        }
        $query = '?queue_name=qa_mail&groups_page=2&jobs_page=9&failures_page=11';
        $web = $this->get('/admin/mail-center'.$query)->assertOk()->assertInertia(fn ($p) => $p
            ->where('queue.groups_pagination.total', 51)->where('queue.groups_pagination.current_page', 2)
            ->where('queue.jobs_pagination.current_page', 3)->where('queue.recent_jobs.0.id', $first)
            ->where('queue.recent_failed_jobs.0.id', $failed)->where('queue.failures_pagination.current_page', 11));
        $api = $this->getJson('/api/v1/admin/mail'.$query)->assertOk()
            ->assertJsonPath('data.queue.pending_jobs', 51)->assertJsonPath('data.queue.failed_jobs', 51)
            ->assertJsonPath('data.queue.recent_jobs.0.type', 'Job001')
            ->assertJsonPath('data.queue.recent_failed_jobs.0.id', $failed)
            ->assertJsonPath('data.queue.groups_pagination.current_page', 2)
            ->assertJsonCount(1, 'data.queue.job_types');
        foreach ([$web, $api] as $response) {
            $this->assertStringNotContainsString('internal-only-', $response->getContent());
        }
        $this->getJson('/api/v1/admin/mail?queue_name=absent&jobs_page=2')->assertOk()
            ->assertJsonPath('data.queue.jobs_pagination.current_page', 1)->assertJsonCount(0, 'data.queue.recent_jobs');
        $this->getJson('/api/v1/admin/mail?jobs_page=0&queue_name='.str_repeat('x', 121))
            ->assertUnprocessable()->assertJsonValidationErrors(['jobs_page', 'queue_name']);
        $this->assertDatabaseCount('jobs', 52);
        $this->assertDatabaseCount('failed_jobs', 52);
        Mail::assertNothingSent();
    }

    public function test_resolution_of_last_matching_row_returns_to_current_last_page(): void
    {
        foreach (range(1, 21) as $i) {
            $row = MailDelivery::create([
                'dedupe_key' => "qa-$i", 'mail_type' => 'qa.delivery', 'status' => 'failed',
                'primary_category' => 'system', 'recipient_email' => "target-$i@example.test",
            ]);
            $first ??= $row;
        }
        $query = '?status=failed&type=qa.delivery&page=2';
        $this->get('/admin/mail-center'.$query)->assertInertia(fn ($p) => $p->where('deliveries.data.0.id', $first->id));
        $this->putJson("/api/v1/admin/mail/deliveries/$first->id/resolve")->assertOk();
        $this->getJson('/api/v1/admin/mail'.$query.'&per_page=20')->assertOk()
            ->assertJsonPath('data.pagination.current_page', 1)->assertJsonPath('data.pagination.total', 20);
        $this->get('/admin/mail-center'.$query)->assertInertia(fn ($p) => $p->where('deliveries.current_page', 1));
        $this->assertSame('resolved', $first->refresh()->status);
        $this->assertSame('failed', $row->refresh()->status);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }
}
