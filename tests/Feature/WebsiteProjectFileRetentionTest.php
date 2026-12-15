<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteRequest;
use App\Services\UserDataErasureService;
use App\Services\UserPrivacyExportService;
use App\Services\WebsiteRequestService;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteProjectFileRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Exercise real commit/rollback callbacks in the isolated test database.
        // A surrounding RefreshDatabase transaction would defer all deletions.
        config([
            'database.default' => 'website_project_retention',
            'database.connections.website_project_retention' => [
                ...config('database.connections.sqlite'), 'database' => ':memory:',
            ],
        ]);
        $this->artisan('migrate:fresh', ['--database' => 'website_project_retention'])->assertSuccessful();
    }

    private function attach(WebsiteRequest $project, User $author, string $name): string
    {
        $path = UploadStorage::privatePath('website-projects/'.$project->id.'/'.$name);
        Storage::disk(UploadStorage::privateDisk())->put($path, 'private plan');
        $project->messages()->create(['user_id' => $author->id, 'body' => 'Plan', 'kind' => 'comment'])
            ->attachments()->create(['name' => $name, 'path' => $path, 'disk' => UploadStorage::privateDisk(),
                'mime_type' => 'application/pdf', 'size' => 12, 'sha256' => hash('sha256', 'private plan')]);

        return $path;
    }

    public function test_private_draft_removal_is_scoped_transactional_and_cannot_be_replayed(): void
    {
        $disk = Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $service = app(WebsiteRequestService::class);
        $draft = $service->createForUser($owner, ['status' => 'draft']);
        $other = $service->createForUser($owner, ['status' => 'draft']);
        $base = '/commerce/website-requests/'.$draft->id;
        $first = UploadedFile::fake()->image('first.png')->get();
        $second = UploadedFile::fake()->image('second.png', 8, 8)->get();
        $upload = fn () => $this->post($base.'/messages', [
            'draft_files' => '1', 'request_key' => 'private-files',
            'files' => [UploadedFile::fake()->createWithContent('first.png', $first),
                UploadedFile::fake()->createWithContent('second.png', $second)],
        ], ['Accept' => 'application/json']);

        $this->actingAs($owner);
        $upload()->assertOk();
        [$a, $b] = $draft->messages()->sole()->attachments()->orderBy('id')->get()->all();
        $delete = $base.'/draft-attachments/'.$a->id;
        $url = $this->getJson($base.'/project')->assertOk()->json('messages.data.0.attachments.0.download_url');
        $this->deleteJson('/commerce/website-requests/'.$other->id.'/draft-attachments/'.$a->id)->assertNotFound();
        DB::beginTransaction();
        try {
            $this->deleteJson($delete)->assertOk();
            $disk->assertExists($a->path);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('website_request_attachments', 2);
        $disk->assertExists($a->path);
        $this->deleteJson($delete)->assertOk();
        $disk->assertMissing($a->path);
        $disk->assertExists($b->path);
        $this->get($url)->assertNotFound();
        $upload()->assertConflict();
        $this->getJson($base.'/project')->assertJsonCount(1, 'messages.data.0.attachments')
            ->assertJsonPath('messages.data.0.attachments.0.name', 'second.png');
        $this->deleteJson('/api/v1'.$base.'/draft-attachments/'.$b->id)->assertOk();
        $disk->assertMissing($b->path);
        $this->getJson($base.'/project')->assertJsonCount(0, 'messages.data');
        $upload()->assertConflict();
        $this->assertDatabaseCount('website_request_attachments', 0);
        $this->assertCount(0, $disk->allFiles());
        $export = app(UserPrivacyExportService::class)->export($owner);
        $this->assertCount(0, $export['agency']['messages']);
    }

    public function test_retention_and_privacy_deletion_remove_files_only_after_commit(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $owner = User::factory()->create();
        $service = app(WebsiteRequestService::class);
        $project = $service->createForUser($owner, []);
        $path = $this->attach($project, $owner, 'plan.pdf');
        try {
            DB::transaction(function () use ($project) {
                $project->delete();
                throw new \RuntimeException('Rollback');
            });
        } catch (\RuntimeException) {
            // Failed transactions must retain their files and conversation.
        }
        Storage::disk(UploadStorage::privateDisk())->assertExists($path);
        $this->assertDatabaseCount('website_request_attachments', 1);
        WebsiteRequest::findOrFail($project->id)->update(['retention_expires_at' => now()->subDay()]);
        $this->artisan('airmius:prune-website-requests')->assertSuccessful();
        Storage::disk(UploadStorage::privateDisk())->assertMissing($path);
        $this->assertDatabaseCount('website_request_attachments', 0);

        $other = User::factory()->create();
        $shared = $service->createForUser($other, []);
        $sharedPath = $this->attach($shared, $owner, 'design.pdf');
        $own = $service->createForUser($owner, []);
        $ownPath = $this->attach($own, $owner, 'own.pdf');
        $export = app(UserPrivacyExportService::class)->export($owner);
        $this->assertSame('design.pdf', data_get($export, 'agency.messages.0.attachments.0.name'));
        $this->assertStringNotContainsString('private-files', json_encode($export['agency']));
        app(UserDataErasureService::class)->erase($owner, ['commerce']);
        Storage::disk(UploadStorage::privateDisk())->assertMissing($sharedPath);
        Storage::disk(UploadStorage::privateDisk())->assertMissing($ownPath);
        $this->assertDatabaseHas('website_requests', ['id' => $shared->id]);
        $this->assertDatabaseMissing('website_requests', ['id' => $own->id]);
        $lastPath = $this->attach($shared, $owner, 'last.pdf');
        $owner->delete();
        Storage::disk(UploadStorage::privateDisk())->assertMissing($lastPath);
        $this->assertDatabaseCount('website_request_attachments', 0);
    }
}
