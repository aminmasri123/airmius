<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Models\WebsiteRequestAttachment;
use App\Services\WebsiteProjectAccess;
use App\Services\WebsiteRequestService;
use App\Support\AdminTwoFactor;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebsiteProjectCollaborationTest extends TestCase
{
    use RefreshDatabase;

    public function test_detailed_agency_brief_is_stored_and_only_visible_to_its_owner(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, [
            'request_type' => 'campaign',
            'project_title' => 'Saisonkampagne',
            'goals' => 'Neue Mitglieder gewinnen',
            'target_audience' => 'Jugendliche und Eltern',
            'deliverables' => ['strategy', 'banner', 'social_post'],
            'channels' => ['instagram', 'website'],
            'budget_range' => '500–1.000 EUR',
            'desired_deadline' => now()->addMonth()->toDateString(),
            'brand_guidelines' => 'Blau, sachlich und barrierearm',
            'contact_preference' => 'app',
            'quote_details' => ['product' => 'Flyer', 'quantity' => '500'],
        ]);

        $this->assertSame('agency_brief', $project->package);
        $this->assertSame(['strategy', 'banner', 'social_post'], $project->deliverables);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/commerce/website-requests/'.$project->id)
            ->assertOk()
            ->assertJsonPath('data.request_type', 'campaign')
            ->assertJsonPath('data.budget_range', '500–1.000 EUR')
            ->assertJsonPath('data.contact_preference', 'app');
        $this->getJson('/api/v1/commerce/website-requests/'.$project->id)
            ->assertJsonPath('data.quote_details.quantity', '500');
        Sanctum::actingAs($stranger);
        $this->getJson('/api/v1/commerce/website-requests/'.$project->id)->assertForbidden();
    }

    public function test_private_files_follow_the_club_draft_through_submission_and_reply(): void
    {
        $disk = Storage::fake(UploadStorage::privateDisk());
        $admin = $this->admin();
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['club_id' => $club->id, 'status' => 'draft']);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        $first = UploadedFile::fake()->image('first.png')->get();
        $second = UploadedFile::fake()->image('second.png', 8, 8)->get();
        $upload = fn () => $this->post($url.'/messages', [
            'draft_files' => '1', 'request_key' => 'two-files',
            'files' => [UploadedFile::fake()->createWithContent('first.png', $first),
                UploadedFile::fake()->createWithContent('second.png', $second)],
        ], ['Accept' => 'application/json']);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_manage_draft_files', true);
        $upload()->assertOk();
        $upload()->assertOk();
        $this->postJson($url.'/messages', [
            'draft_files' => 1, 'request_key' => 'no-chat', 'body' => 'Nicht senden',
        ])->assertUnprocessable();
        $this->post($url.'/messages', [
            'draft_files' => '1', 'request_key' => 'no-mixed', 'body' => 'Nicht senden',
            'files' => [UploadedFile::fake()->image('mixed.png')],
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post($url.'/messages', [
            'draft_files' => 1, 'request_key' => 'two-files', 'files' => [UploadedFile::fake()->image('changed.png')],
        ], ['Accept' => 'application/json'])->assertConflict();
        $this->assertCount(2, $disk->allFiles());
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('website_request_messages', 1);
        $files = $this->getJson($url)->assertOk()->assertJsonPath('messages.data.0.kind', 'draft_files')
            ->assertJsonCount(2, 'messages.data.0.attachments')->json('messages.data.0.attachments');
        $this->assertSame($first, $this->get($files[0]['download_url'])->assertOk()->streamedContent());
        $remove = $url.'/draft-attachments/'.$files[0]['id'];
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($url)->assertForbidden();
        $this->get($files[0]['download_url'])->assertForbidden();
        $this->deleteJson($remove)->assertForbidden();
        $upload()->assertForbidden();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();
        $upload()->assertForbidden();
        $this->deleteJson($remove)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->patchJson($url, ['status' => 'new'])->assertConflict()->assertJsonPath('code', 'draft_files_changed');
        $this->assertSame('draft', $project->refresh()->status);
        $this->assertDatabaseCount('notifications', 0);
        $revision = $this->getJson($url)->assertOk()->json('data.draft_files_revision');
        $this->patchJson($url, ['status' => 'new', 'draft_files_revision' => $revision])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_manage_draft_files', false);
        $this->deleteJson($remove)->assertConflict();
        $this->post($url.'/messages', [
            'draft_files' => 1, 'request_key' => 'late', 'files' => [UploadedFile::fake()->image('late.png')],
        ], ['Accept' => 'application/json'])->assertConflict();
        $this->assertSame(1, Notification::where('user_id', $admin->id)->count());
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $adminFiles = $this->getJson($url)->assertOk()->assertJsonPath('messages.data.1.kind', 'draft_files')
            ->assertJsonMissingPath('messages.data.1.request_key')
            ->assertJsonCount(2, 'messages.data.1.attachments')->json('messages.data.1.attachments');
        foreach ([$first, $second] as $index => $content) {
            $this->assertSame($content, $this->get($adminFiles[$index]['download_url'])->assertOk()->streamedContent());
        }
        $this->postJson($url.'/messages', ['body' => 'Dateien erhalten', 'request_key' => 'reply'])->assertOk();
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertJsonPath('messages.data.0.body', 'Dateien erhalten');
        $this->assertCount(2, $disk->allFiles());
    }

    public function test_two_open_draft_views_must_recheck_files_even_if_the_count_did_not_change(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['club_id' => $club->id, 'status' => 'draft']);
        $base = '/commerce/website-requests/'.$project->id;
        $this->actingAs($owner);
        $upload = fn (string $key) => $this->post($base.'/messages', [
            'draft_files' => '1', 'request_key' => $key, 'files' => [UploadedFile::fake()->image('logo.png')],
        ], ['Accept' => 'application/json'])->assertOk();
        $upload('old');
        $old = $this->getJson($base.'/project')->assertOk()->assertJsonPath('messages.data.0.request_key', 'old');
        $oldId = $old->json('messages.data.0.attachments.0.id');
        $revision = $old->json('data.draft_files_revision');
        $this->assertSame(64, strlen($revision));
        $this->deleteJson($base.'/draft-attachments/'.$oldId)->assertOk();
        $upload('new');
        $this->patchJson($base, ['status' => 'new', 'draft_files_revision' => $revision])
            ->assertConflict()->assertJsonPath('code', 'draft_files_changed');
        $this->assertSame('draft', $project->refresh()->status);
        $this->assertDatabaseCount('notifications', 0);
        $current = $this->getJson('/api/v1'.$base)->assertOk()->assertJsonPath('messages.data.0.request_key', 'new')
            ->assertJsonCount(1, 'messages.data')->json('data.draft_files_revision');
        $this->assertNotSame($current, $revision);
        $this->patchJson('/api/v1'.$base, ['status' => 'new', 'draft_files_revision' => $current])->assertOk();
        $this->getJson($base.'/project')->assertOk()->assertJsonPath('data.draft_files_revision', null)
            ->assertJsonMissingPath('messages.data.1.request_key');
    }

    public function test_sponsor_workspace_cannot_list_or_count_another_clubs_private_project(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $manager->assignRole(Role::findOrCreate('sponsor_manager', 'web'));
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $other = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, [
            'club_id' => $club->id, 'status' => 'draft', 'project_title' => 'Private Probe',
        ]);
        $workspace = app(\App\Services\SponsorWorkspaceService::class);
        $this->assertSame($project->id, $workspace->payload($owner)['agency_briefs']->first()['id']);
        foreach ([$admin, $manager, $other] as $actor) {
            $payload = $workspace->payload($actor);
            $this->assertCount(0, $payload['agency_briefs']);
            $this->assertSame(0, $payload['growth']['stages'][0]['count']);
        }
        $club->update(['owner_id' => $other->id]);
        $club->users()->detach($owner->id);
        $this->assertCount(0, $workspace->payload($owner)['agency_briefs']);
        $this->assertCount(1, $workspace->payload($other)['agency_briefs']);
        $project->update(['status' => 'new']);
        $this->assertCount(1, $workspace->payload($admin)['agency_briefs']);
        $this->assertCount(0, $workspace->payload($manager)['agency_briefs']);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['two_factor_secret' => 'test', 'two_factor_confirmed_at' => now()]);
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));

        return $user;
    }

    public function test_owner_edits_before_processing_but_cannot_unlock_a_started_project(): void
    {
        $owner = User::factory()->create();
        $service = app(WebsiteRequestService::class);
        $project = $service->createForUser($owner, ['goals' => 'Alt']);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        Sanctum::actingAs($owner);
        foreach (['new', 'contacted', 'quoted'] as $status) {
            $service->updateWorkflow($project, $this->admin(), ['status' => $status]);
            $this->patchJson($url, ['goals' => 'Neu '.$status, 'club_id' => null, 'user_id' => 999])->assertOk();
            $this->assertSame($owner->id, $project->fresh()->user_id);
        }
        $service->updateWorkflow($project, $this->admin(), ['status' => 'in_progress']);
        $this->getJson($url)->assertJsonPath('data.can_edit', false)->assertJsonPath('data.can_comment', true);
        $this->patchJson($url, ['goals' => 'Zu spät'])->assertConflict();
        $service->updateWorkflow($project, $this->admin(), ['status' => 'contacted']);
        $this->patchJson($url, ['goals' => 'Noch zu spät'])->assertConflict();
        Sanctum::actingAs(User::factory()->create());
        $this->patchJson($url, ['goals' => 'Fremd'])->assertForbidden();
        $this->postJson($url.'/withdraw')->assertForbidden();
    }

    public function test_withdrawal_keeps_history_is_idempotent_and_cannot_be_reopened(): void
    {
        $owner = User::factory()->create();
        $admin = $this->admin();
        $service = app(WebsiteRequestService::class);
        $project = $service->createForUser($owner, []);
        $service->updateWorkflow($project, $admin, ['status' => 'in_progress']);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        Sanctum::actingAs($owner);
        $this->postJson($url.'/messages', ['body' => 'Bestehender Verlauf', 'request_key' => 'first'])->assertOk();
        $this->postJson($url.'/withdraw')->assertOk();
        $count = $project->messages()->count();
        $this->postJson($url.'/withdraw')->assertOk();
        $this->assertSame($count, $project->messages()->count());
        $this->getJson($url)->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.can_comment', false);
        $this->postJson($url.'/messages', ['body' => 'Nach Abschluss', 'request_key' => 'second'])->assertConflict();
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->patchJson('/api/v1/admin/commerce/website-requests/'.$project->id, ['status' => 'in_progress'])->assertConflict();
        $this->assertDatabaseHas('website_request_messages', ['body' => 'Bestehender Verlauf']);
    }

    public function test_draft_is_private_until_submitted_and_cannot_be_restored_after_submission(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['status' => 'draft']);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        $this->assertDatabaseCount('notifications', 0);
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->patchJson($url, ['project_title' => 'Entwurf'])->assertOk();
        $this->postJson($url.'/messages', ['body' => 'Noch privat', 'request_key' => 'draft'])->assertConflict();
        $this->patchJson($url, ['status' => 'new'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'club.website_project.updated']);
        $this->patchJson($url, ['status' => 'draft'])->assertConflict();
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($url)->assertOk();
    }

    public function test_withdrawn_draft_is_never_exposed_to_administration(): void
    {
        $owner = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['status' => 'draft']);
        Sanctum::actingAs($owner);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        Storage::fake(UploadStorage::privateDisk());
        $stage = fn (string $key) => $this->post($url.'/messages', [
            'draft_files' => 1, 'request_key' => $key, 'files' => [UploadedFile::fake()->image('test.png')],
        ], ['Accept' => 'application/json']);
        $stage('before')->assertOk();
        $attachment = $this->getJson($url)->json('messages.data.0.attachments.0.id');
        $this->postJson($url.'/withdraw')->assertOk();
        $this->getJson($url)->assertJsonPath('data.can_manage_draft_files', false);
        $stage('after')->assertConflict();
        $this->deleteJson($url.'/draft-attachments/'.$attachment)->assertConflict();
        $this->assertDatabaseCount('notifications', 0);
        $this->patchJson($url, ['status' => 'new'])->assertConflict();
        Sanctum::actingAs($this->admin(), ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($url)->assertForbidden();
    }

    public function test_creation_endpoint_saves_a_club_draft_without_notifying_admins(): void
    {
        $this->admin();
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/commerce/seller/website-requests', [
            'club_id' => $club->id, 'status' => 'draft', 'goals' => 'Website planen', 'accepted_privacy' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_club_draft_rejects_files_without_consuming_the_retry_key_before_submission(): void
    {
        $disk = Storage::fake(UploadStorage::privateDisk());
        $admin = $this->admin();
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['club_id' => $club->id, 'status' => 'draft']);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        $images = [
            'team.png' => UploadedFile::fake()->image('team.png', 80, 40)->get(),
            'page.png' => UploadedFile::fake()->image('page.png', 120, 60)->get(),
        ];
        $upload = fn () => $this->post($url.'/messages', [
            'request_key' => 'club-files',
            'files' => [
                UploadedFile::fake()->createWithContent('team.png', $images['team.png']),
                UploadedFile::fake()->createWithContent('page.png', $images['page.png']),
            ],
        ], ['Accept' => 'application/json', 'Idempotency-Key' => 'club-files']);

        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_comment', false);
        $upload()->assertConflict();
        $this->assertDatabaseCount('website_request_messages', 0);
        $this->assertDatabaseCount('website_request_attachments', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], $disk->allFiles());
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $this->getJson($url)->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson($url, ['status' => 'new'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_comment', true);
        $upload()->assertOk();
        $upload()->assertOk();
        $this->assertSame(1, $project->messages()->where('kind', 'comment')->count());
        $this->assertDatabaseCount('website_request_attachments', 2);
        $this->assertCount(2, $disk->allFiles());
        $this->assertSame(1, Notification::where('user_id', $admin->id)->where('type', 'club.website_project.comment')->count());

        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $files = $this->getJson($url)->assertOk()->assertJsonCount(2, 'messages.data.0.attachments')
            ->json('messages.data.0.attachments');
        $this->assertEqualsCanonicalizing(array_keys($images), array_column($files, 'name'));
        foreach ($files as $file) {
            $this->assertSame($images[$file['name']], $this->get($file['download_url'])->assertOk()->streamedContent());
        }
    }

    public function test_both_sides_receive_private_notifications_linked_to_the_project(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $member = User::factory()->create();
        $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['club_id' => $club->id]);
        Notification::query()->delete();
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        Sanctum::actingAs($admin, ['*', AdminTwoFactor::STEP_UP_TOKEN_ABILITY]);
        $payload = ['body' => 'Vertraulicher Projekttext', 'request_key' => 'admin-comment'];
        $this->postJson($url.'/messages', $payload)->assertOk();
        $this->postJson($url.'/messages', $payload)->assertOk();
        $notice = Notification::sole();
        $this->assertSame($owner->id, $notice->user_id);
        $this->assertSame('airmius://website-projects/'.$project->id, $notice->data['mobile_url']);
        $this->assertSame('/commerce/website-projects/'.$project->id, $notice->data['url']);
        $this->assertStringNotContainsString('Vertraulicher', json_encode($notice->data));
        Sanctum::actingAs($member);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson($url.'/messages', ['body' => 'Antwort', 'request_key' => 'reply'])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id, 'type' => 'club.website_project.comment']);
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_multiple_private_attachments_survive_reload_and_retries_check_file_bytes(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, []);
        Sanctum::actingAs($owner);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        $pdf = fn ($text) => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\n".$text);
        $payload = fn () => ['body' => '', 'request_key' => 'upload', 'files' => [$pdf('Plan'), UploadedFile::fake()->image('design.png')]];
        $this->post($url.'/messages', $payload(), ['Accept' => 'application/json', 'Idempotency-Key' => 'multipart'])->assertOk();
        $this->post($url.'/messages', $payload(), ['Accept' => 'application/json', 'Idempotency-Key' => 'multipart'])->assertOk();
        $this->assertDatabaseCount('website_request_attachments', 2);
        $changed = $payload();
        $changed['files'][0] = $pdf('Changed');
        $this->post($url.'/messages', $changed, ['Accept' => 'application/json', 'Idempotency-Key' => 'multipart'])->assertConflict();
        $response = $this->getJson($url)->assertJsonCount(2, 'messages.data.0.attachments');
        $link = $response->json('messages.data.0.attachments.0.download_url');
        $this->assertStringNotContainsString('private-files', $response->getContent());
        $this->get($link)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $file = WebsiteRequestAttachment::first();
        Storage::disk($file->disk)->assertExists($file->path);
        $this->get($link.'&actor=999')->assertForbidden();
        $this->travel(6)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_project_file_link_requires_the_signed_in_recipient_even_while_valid(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, []);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        $this->actingAs($owner, 'web')->post($url.'/messages', [
            'request_key' => 'file', 'files' => [UploadedFile::fake()->image('asset.png')],
        ], ['Accept' => 'application/json'])->assertOk();
        $link = $this->getJson($url)->assertOk()->json('messages.data.0.attachments.0.download_url');
        $this->get($link)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get($link)->assertForbidden();
        $this->actingAs(User::factory()->create(), 'web')->get($link)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($owner->createToken('test')->plainTextToken)->get($link)->assertOk();
    }

    public function test_upload_validation_and_download_authorization_are_enforced(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $project = app(WebsiteRequestService::class)->createForUser($owner, ['club_id' => $club->id]);
        Sanctum::actingAs($owner);
        $url = '/api/v1/commerce/website-requests/'.$project->id;
        foreach ([
            [UploadedFile::fake()->createWithContent('evil.php', '<?php echo 1;')],
            array_fill(0, 6, UploadedFile::fake()->image('test.png')),
            [UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')],
        ] as $files) {
            $this->post($url.'/messages', ['request_key' => 'invalid', 'files' => $files], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('website_request_messages', 0);
        $this->post($url.'/messages', ['request_key' => 'valid', 'files' => [UploadedFile::fake()->image('test.png')]], ['Accept' => 'application/json'])->assertOk();
        $link = $this->getJson($url)->json('messages.data.0.attachments.0.download_url');
        $club->update(['owner_id' => User::factory()->create()->id]);
        $club->users()->detach($owner->id);
        $this->get($link)->assertForbidden();
        $this->assertFalse(app(WebsiteProjectAccess::class)->requesterProjects($owner)->whereKey($project->id)->exists());
        $this->assertTrue(app(WebsiteProjectAccess::class)->requesterProjects($club->owner)->whereKey($project->id)->exists());
    }

    public function test_web_edit_withdraw_and_notification_destination_use_the_same_access_rules(): void
    {
        $owner = User::factory()->create();
        $project = app(WebsiteRequestService::class)->createForUser($owner, []);
        $this->actingAs($owner)->get('/commerce/website-projects/'.$project->id)->assertOk();
        $this->patchJson(route('auth.commerce.website-project.update', $project), ['goals' => 'Web-Update'])->assertOk();
        $this->postJson(route('auth.commerce.website-project.withdraw', $project))->assertOk();
        $this->patchJson(route('auth.commerce.website-project.update', $project), ['goals' => 'Gesperrt'])->assertConflict();
    }
}
