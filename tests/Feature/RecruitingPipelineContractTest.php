<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\OrganizationJob;
use App\Models\OrganizationJobInterest;
use App\Models\User;
use App\Services\OrganizationJobInterestService;
use App\Services\RecruitingPipelineService;
use App\Services\UserDataErasureService;
use App\Services\UserPrivacyExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class RecruitingPipelineContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_application_chat_rejection_and_erasure_are_reflected_in_the_api(): void
    {
        $owner = $this->manager();
        $candidate = User::factory()->create();
        $job = $this->job(Club::factory()->create(['owner_id' => $owner->id]), 'QA Job');
        $this->actingAs($candidate)->post(route('guest.jobs.interest', $job), [
            'name' => 'QA Applicant',
            'email' => 'qa@example.test',
            'accepted_privacy' => true,
            'allow_in_app_contact' => true,
        ])->assertRedirect();
        $interest = $job->interests()->sole();
        $path = '/recruiting-pipeline/applications/'.$interest->id;
        $pipeline = $this->actingAs($owner)->get('/recruiting-pipeline?job_id='.$job->id)
            ->assertOk()->assertInertia(fn ($page) => $page
                ->where('applications.data.0.id', $interest->id)
                ->where('applications.data.0.can_open_chat', true));
        $this->assertStringContainsString('no-store', $pipeline->headers->get('Cache-Control'));
        $this->put($path, ['status' => 'contacted', 'internal_note' => 'QA Private'])->assertRedirect();
        $chat = $this->post($path.'/chat');
        $conversation = $interest->fresh()->conversation_id;
        $this->assertNotNull($conversation);
        $chat->assertRedirect(route('auth.conversations.index', ['conversation' => $conversation]));
        $this->postJson('/api/v1'.$path.'/chat')->assertOk()->assertJsonPath('data.conversation_id', $conversation);
        $this->assertDatabaseCount('conversations', 1);
        $this->put($path, ['status' => 'rejected'])->assertRedirect();
        $this->postJson('/api/v1'.$path.'/chat')->assertUnprocessable()->assertJsonValidationErrors('conversation');
        $api = $this->getJson('/api/v1/recruiting-pipeline')->assertOk()
            ->assertJsonPath('data.applications.data.0.can_open_chat', false)
            ->assertJsonPath('data.applications.data.0.status', 'rejected');
        $this->assertStringContainsString('no-store', $api->headers->get('Cache-Control'));
        $this->actingAs($candidate)->getJson('/api/v1/public/recruiting/jobs')
            ->assertOk()->assertJsonPath('data.0.application_status', 'rejected')
            ->assertDontSee('QA Private');
        $this->deleteJson('/api/v1/public/recruiting/jobs/applications/'.$interest->id)->assertStatus(409);
        $this->actingAs($owner)->delete($path)->assertRedirect();
        $this->getJson('/api/v1/recruiting-pipeline')->assertOk()->assertJsonCount(0, 'data.applications.data');
        $this->actingAs($candidate)->getJson('/api/v1/public/recruiting/jobs')
            ->assertOk()->assertJsonPath('data.0.application_id', null);
    }

    public function test_interest_rechecks_the_current_audience_after_route_binding(): void
    {
        $job = $this->job(Club::factory()->create(), 'QA');
        $job->fresh()->update(['audience' => 'members']);
        foreach ([null, User::factory()->create()] as $user) {
            try {
                app(OrganizationJobInterestService::class)->submit($job, [
                    'name' => 'QA', 'email' => 'qa@example.test', 'accepted_privacy' => true,
                ], $user, null, null, null);
                $this->fail('The stale public job must not accept an application.');
            } catch (NotFoundHttpException) {
                $this->assertDatabaseCount('organization_job_interests', 0);
                $this->assertDatabaseMissing('notifications', ['type' => 'recruiting.application_received']);
            }
        }
    }

    public function test_filtered_pages_recover_after_a_status_change_or_deletion(): void
    {
        $owner = $this->manager();
        $job = $this->job(Club::factory()->create(['owner_id' => $owner->id]), 'QA');
        $older = $job->interests()->create([
            'name' => 'QA One', 'email' => 'one@example.test', 'status' => 'new',
            'internal_note' => 'QA note', 'consent_at' => now(),
        ]);
        $newer = $job->interests()->create([
            'name' => 'QA Two', 'email' => 'two@example.test', 'status' => 'new', 'consent_at' => now(),
        ]);
        Sanctum::actingAs($owner);
        $list = '/api/v1/recruiting-pipeline?status=new&per_page=1&page=2';
        $this->getJson($list)->assertOk()
            ->assertJsonPath('data.applications.current_page', 2)
            ->assertJsonPath('data.applications.data.0.id', $older->id);
        $this->putJson("/api/v1/recruiting-pipeline/applications/{$older->id}", ['status' => 'rejected'])->assertOk();
        $this->assertSame('QA note', $older->fresh()->internal_note);
        $this->getJson($list)->assertOk()
            ->assertJsonPath('data.applications.current_page', 1)
            ->assertJsonPath('data.applications.total', 1)
            ->assertJsonPath('data.applications.data.0.id', $newer->id)
            ->assertJsonPath('data.stats.total', 2);
        $this->deleteJson("/api/v1/recruiting-pipeline/applications/{$newer->id}")->assertOk();
        $this->getJson($list)->assertOk()
            ->assertJsonPath('data.applications.current_page', 1)
            ->assertJsonCount(0, 'data.applications.data');
        $this->putJson("/api/v1/recruiting-pipeline/applications/{$older->id}", [
            'status' => 'rejected', 'internal_note' => null,
        ])->assertOk();
        $this->assertNull($older->fresh()->internal_note);
        $this->actingAs($owner)->get('/recruiting-pipeline?status=rejected&page=2')
            ->assertOk()->assertInertia(fn ($page) => $page
                ->where('applications.current_page', 1)
                ->where('applications.data.0.id', $older->id));
    }

    public function test_repeated_offer_from_a_stale_model_sends_only_one_notification(): void
    {
        $owner = $this->manager();
        $candidate = User::factory()->create();
        $job = $this->job(Club::factory()->create(['owner_id' => $owner->id]), 'QA');
        $interest = $job->interests()->create([
            'user_id' => $candidate->id, 'name' => $candidate->name, 'email' => $candidate->email,
            'status' => 'interview', 'consent_at' => now(),
        ]);
        $pipeline = app(RecruitingPipelineService::class);
        $pipeline->update($owner, $interest, ['status' => 'offered']);
        $pipeline->update($owner, $interest, ['status' => 'offered']);
        $this->assertSame(1, $this->app['db']->table('notifications')
            ->where('user_id', $candidate->id)->where('type', 'recruiting.offered')->count());
    }

    public function test_editing_a_note_does_not_restart_the_retention_period_after_closure(): void
    {
        $owner = $this->manager();
        $job = $this->job(Club::factory()->create(['owner_id' => $owner->id]), 'QA Job');
        Sanctum::actingAs($owner);
        foreach (['rejected', 'hired'] as $status) {
            $deadline = now()->addDay()->startOfSecond();
            $interest = $job->interests()->create([
                'name' => 'QA', 'email' => 'qa@example.test', 'status' => $status,
                'consent_at' => now()->subMonths(6), 'retention_expires_at' => $deadline,
            ]);
            $this->putJson("/api/v1/recruiting-pipeline/applications/{$interest->id}", [
                'status' => $status, 'internal_note' => 'QA note',
            ])->assertOk();
            $this->assertTrue($interest->fresh()->retention_expires_at->equalTo($deadline));
        }
    }

    public function test_foreign_club_manager_cannot_mutate_erase_or_contact_an_application(): void
    {
        $owner = $this->manager();
        $foreign = $this->manager();
        Club::factory()->create(['owner_id' => $foreign->id]);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $job = $this->job($club, 'QA Trainer');
        $candidate = User::factory()->create();
        $interest = OrganizationJobInterest::query()->create([
            'organization_job_id' => $job->id,
            'user_id' => $candidate->id,
            'name' => 'QA Candidate',
            'email' => 'candidate@example.test',
            'status' => 'new',
            'internal_note' => 'QA confidential note',
            'allow_in_app_contact' => true,
            'consent_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);
        $original = $interest->fresh()->getAttributes();
        $base = '/api/v1/recruiting-pipeline/applications/'.$interest->id;

        Sanctum::actingAs($foreign);
        $this->getJson('/api/v1/recruiting-pipeline?job_id='.$job->id)->assertOk()
            ->assertJsonCount(0, 'data.applications.data')
            ->assertJsonPath('data.stats.total', 0)
            ->assertJsonMissing(['internal_note' => 'QA confidential note']);
        $this->putJson($base, ['status' => 'interview', 'internal_note' => 'Forbidden edit'])->assertForbidden();
        $this->deleteJson($base)->assertForbidden();
        $this->postJson($base.'/chat')->assertForbidden();
        $this->assertSame($original, $interest->fresh()->getAttributes());
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseMissing('notifications', ['user_id' => $candidate->id]);

        Sanctum::actingAs($owner);
        $this->putJson($base, ['status' => 'interview', 'internal_note' => 'QA authorized edit'])->assertOk();
        $this->assertSame('QA authorized edit', $interest->fresh()->internal_note);
    }

    public function test_public_interest_is_minimized_retained_and_visible_only_to_the_managing_club(): void
    {
        $owner = $this->manager();
        $otherManager = $this->manager();
        $club = Club::factory()->create(['owner_id' => $owner->id, 'name' => 'Nord Club']);
        $otherClub = Club::factory()->create(['owner_id' => $otherManager->id]);
        $job = $this->job($club, 'Athletiktrainer');
        $otherJob = $this->job($otherClub, 'Fremde Stelle');
        OrganizationJobInterest::query()->create([
            'organization_job_id' => $otherJob->id,
            'name' => 'Foreign Applicant',
            'email' => 'foreign@example.test',
            'status' => 'new',
            'consent_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);

        $this->postJson("/api/v1/public/recruiting/jobs/{$job->id}/interest", [
            'name' => 'Amina Beispiel',
            'email' => 'amina@example.test',
        ], ['Idempotency-Key' => 'recruiting-pipeline-privacy-rejected'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accepted_privacy');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->postJson("/api/v1/public/recruiting/jobs/{$job->id}/interest", [
                'name' => 'Amina Beispiel',
                'email' => 'amina@example.test',
                'phone' => '+49 123 456',
                'message' => 'Ich habe Interesse.',
                'accepted_privacy' => true,
            ], ['Idempotency-Key' => 'recruiting-pipeline-contract-0001'])
            ->assertCreated();

        $interest = OrganizationJobInterest::query()->where('organization_job_id', $job->id)->firstOrFail();
        $this->assertSame('new', $interest->status);
        $this->assertNotNull($interest->consent_at);
        $this->assertNotNull($interest->retention_expires_at);
        $this->assertNotSame('203.0.113.42', $interest->ip_address);
        $this->assertLessThanOrEqual(45, strlen((string) $interest->ip_address));
        $this->assertNull($interest->user_agent);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/recruiting-pipeline')
            ->assertOk()
            ->assertJsonPath('data.stats.total', 1)
            ->assertJsonPath('data.applications.data.0.id', $interest->id)
            ->assertJsonPath('data.applications.data.0.email', 'amina@example.test')
            ->assertJsonMissing(['email' => 'foreign@example.test']);

        Sanctum::actingAs($otherManager);
        $this->getJson('/api/v1/recruiting-pipeline')
            ->assertOk()
            ->assertJsonPath('data.stats.total', 1)
            ->assertJsonMissing(['email' => 'amina@example.test']);
    }

    public function test_manager_can_progress_and_erase_an_application_with_minimized_audit(): void
    {
        $owner = $this->manager();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $job = $this->job($club, 'Teamleitung');
        $interest = OrganizationJobInterest::query()->create([
            'organization_job_id' => $job->id,
            'name' => 'Applicant Secret',
            'email' => 'secret@example.test',
            'status' => 'new',
            'consent_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);

        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/recruiting-pipeline/applications/{$interest->id}", [
            'status' => 'interview',
            'internal_note' => 'Gespräch am Dienstag.',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'interview');

        $this->assertDatabaseHas('organization_job_interests', [
            'id' => $interest->id,
            'status' => 'interview',
            'status_changed_by' => $owner->id,
        ]);
        $activity = $this->app['db']->table('activities')
            ->where('type', 'club.recruiting.application_updated')
            ->latest('id')
            ->first();
        $this->assertNotNull($activity);
        $this->assertStringNotContainsString('secret@example.test', (string) $activity->data);
        $this->assertStringNotContainsString('Applicant Secret', (string) $activity->data);

        $this->deleteJson("/api/v1/recruiting-pipeline/applications/{$interest->id}")
            ->assertOk();
        $this->assertDatabaseMissing('organization_job_interests', ['id' => $interest->id]);
    }

    public function test_pipeline_rejects_non_managers_and_prunes_expired_data(): void
    {
        $owner = $this->manager();
        $outsider = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $job = $this->job($club, 'Scout');
        $expired = OrganizationJobInterest::query()->create([
            'organization_job_id' => $job->id,
            'name' => 'Expired Person',
            'email' => 'expired@example.test',
            'status' => 'rejected',
            'consent_at' => now()->subYear(),
            'retention_expires_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($outsider);
        $this->getJson('/api/v1/recruiting-pipeline')->assertForbidden();
        $this->putJson("/api/v1/recruiting-pipeline/applications/{$expired->id}", [
            'status' => 'hired',
        ])->assertForbidden();

        $this->artisan('airmius:prune-recruiting-interests', ['--dry-run' => true])
            ->expectsOutput('Would prune 1 expired recruiting interests.')
            ->assertSuccessful();
        $this->assertDatabaseHas('organization_job_interests', ['id' => $expired->id]);

        $this->artisan('airmius:prune-recruiting-interests')
            ->expectsOutput('Pruned 1 expired recruiting interests.')
            ->assertSuccessful();
        $this->assertDatabaseMissing('organization_job_interests', ['id' => $expired->id]);
    }

    public function test_web_pipeline_uses_server_filters_and_the_localized_inertia_page(): void
    {
        $owner = $this->manager(['language' => 'fr']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $job = $this->job($club, 'Coach');
        OrganizationJobInterest::query()->create([
            'organization_job_id' => $job->id,
            'name' => 'Claire Martin',
            'email' => 'claire@example.test',
            'status' => 'contacted',
            'consent_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);

        $this->actingAs($owner)
            ->get('/recruiting-pipeline?status=contacted&q=Claire')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Dashboard/Recruiting/Index')
                ->where('filters.status', 'contacted')
                ->where('filters.q', 'Claire')
                ->where('stats.total', 1)
                ->has('applications.data', 1));
    }

    public function test_recruiting_data_is_included_in_export_and_self_service_erasure(): void
    {
        $owner = $this->manager();
        $applicant = User::factory()->create(['email' => 'applicant@example.test']);
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $job = $this->job($club, 'Physiotherapie');
        $interest = OrganizationJobInterest::query()->create([
            'organization_job_id' => $job->id,
            'user_id' => $applicant->id,
            'name' => $applicant->name,
            'email' => $applicant->email,
            'status' => 'reviewing',
            'internal_note' => 'Unterlagen werden geprüft.',
            'consent_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);

        $export = app(UserPrivacyExportService::class)->export($applicant);
        $this->assertSame($interest->id, data_get($export, 'recruiting.applications.0.id'));
        $this->assertSame('Unterlagen werden geprüft.', data_get($export, 'recruiting.applications.0.internal_note'));

        app(UserDataErasureService::class)->erase($applicant, ['social_and_integrations']);
        $this->assertDatabaseMissing('organization_job_interests', ['id' => $interest->id]);
    }

    private function manager(array $attributes = []): User
    {
        $permission = Permission::query()->firstOrCreate([
            'name' => 'club.jobs.manage',
            'guard_name' => 'web',
        ]);
        $user = User::factory()->create($attributes);
        $user->givePermissionTo($permission);

        return $user;
    }

    public function test_account_application_is_unique_private_and_withdrawable(): void
    {
        $owner = User::factory()->create();
        $candidate = User::factory()->create();
        $job = $this->job(Club::factory()->create(['owner_id' => $owner->id]), 'QA');
        $url = '/api/v1/public/recruiting/jobs';
        $body = ['name' => 'QA', 'email' => 'qa@example.test', 'accepted_privacy' => true];
        Sanctum::actingAs($candidate);
        $this->postJson("$url/$job->id/interest", $body, ['Idempotency-Key' => 'qa-first-application'])->assertCreated();
        $this->postJson("$url/$job->id/interest", $body, ['Idempotency-Key' => 'qa-next-application'])
            ->assertJsonValidationErrors('application');
        $interest = $job->interests()->sole();
        $this->getJson($url)->assertJsonPath('data.0.application_status', 'new')
            ->assertJsonPath('data.0.application_id', $interest->id);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertJsonPath('data.0.application_id', null);
        $this->deleteJson("$url/applications/$interest->id")->assertNotFound();
        Sanctum::actingAs($candidate);
        $interest->update(['status' => 'hired']);
        $this->deleteJson("$url/applications/$interest->id")->assertStatus(409);
        $interest->update(['status' => 'reviewing']);
        $this->deleteJson("$url/applications/$interest->id")->assertOk();
        $this->assertDatabaseMissing('organization_job_interests', ['id' => $interest->id]);
    }

    private function job(Club $club, string $title): OrganizationJob
    {
        return OrganizationJob::query()->create([
            'club_id' => $club->id,
            'created_by' => $club->owner_id,
            'title' => $title,
            'type' => 'professional',
            'description' => 'Eine klar beschriebene Stelle.',
            'is_published' => true,
            'published_at' => now(),
        ]);
    }
}
