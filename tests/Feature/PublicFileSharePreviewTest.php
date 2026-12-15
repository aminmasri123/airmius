<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\FileShare;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicFileSharePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_link_opens_preview_before_an_explicit_download(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $token = 'public-preview-token';
        $path = UploadStorage::privatePath('tests/share.pdf');
        Storage::disk(UploadStorage::privateDisk())->put($path, '%PDF-1.4 preview');

        $owner = User::factory()->create(['name' => 'Private QA Owner', 'email' => 'private-owner@example.test']);
        $file = File::create([
            'user_id' => $owner->id,
            'display_name' => 'Vereinsinfo.pdf',
            'path' => $path,
            'type' => 'application/pdf',
            'size' => 16,
        ]);
        $share = FileShare::create([
            'file_id' => $file->id,
            'shared_by_user_id' => $file->user_id,
            'email' => 'public-link',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $preview = $this->get(route('files.shared-preview', $token))
            ->assertOk()
            ->assertViewIs('files.shared-preview')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Vereinsinfo.pdf')
            ->assertSee('verfügbar bis')
            ->assertDontSee($owner->email)
            ->assertDontSee($owner->name)
            ->assertDontSee($owner->getRawOriginal('password'), false)
            ->assertDontSee($path, false)
            ->assertDontSee($share->token_hash)
            ->assertDontSee('@if')
            ->assertDontSee('@endif')
            ->assertSee('Datei herunterladen');
        $this->assertNull($preview->headers->get('Content-Disposition'));
        $this->assertNull($share->fresh()->downloaded_at);

        $content = $this->get(route('files.shared-content', $token))->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox; frame-ancestors 'self'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $content->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4 preview', $content->streamedContent());
        $this->assertNull($share->fresh()->downloaded_at);

        $download = $this->get(route('files.shared-download', $token))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertDownload('Vereinsinfo.pdf');
        $this->assertSame('%PDF-1.4 preview', $download->streamedContent());
        $this->assertNotNull($share->fresh()->downloaded_at);
        foreach ([$preview, $content, $download] as $response) {
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }

        $routes = ['files.shared-preview', 'files.shared-content', 'files.shared-download'];
        $share->update(['expires_at' => now()->subMinute()]);
        foreach ($routes as $name) {
            $this->get(route($name, $token))->assertGone()->assertDontSee('Vereinsinfo.pdf');
        }

        $share->delete();
        foreach ($routes as $name) {
            $this->get(route($name, $token))->assertNotFound()->assertDontSee('Vereinsinfo.pdf');
        }
    }

    public function test_only_public_document_content_allows_same_origin_framing(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $path = UploadStorage::privatePath('tests/report.txt');
        Storage::disk(UploadStorage::privateDisk())->put($path, 'Synthetic report');
        $owner = User::factory()->create();
        $file = File::create([
            'user_id' => $owner->id, 'display_name' => 'Report.txt', 'path' => $path,
            'type' => 'text/plain', 'size' => 16,
        ]);
        $token = bin2hex(random_bytes(32));
        FileShare::create([
            'file_id' => $file->id, 'shared_by_user_id' => $owner->id, 'email' => 'public-link',
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);

        $this->get(route('files.shared-content', $token))->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox; frame-ancestors 'self'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($owner);
        foreach (['auth.files.index' => [], 'auth.files.preview' => [$file], 'auth.files.download' => [$file]] as $route => $args) {
            $this->get(route($route, $args))->assertOk()->assertHeader('X-Frame-Options', 'DENY');
        }
        $file->update(['type' => 'image/png']);
        $this->get(route('files.shared-content', $token))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function test_unsupported_files_show_a_safe_download_choice_instead_of_starting_it(): void
    {
        Storage::fake(UploadStorage::privateDisk());
        $token = 'unsupported-preview-token';
        $path = UploadStorage::privatePath('tests/archive.zip');
        Storage::disk(UploadStorage::privateDisk())->put($path, 'archive');
        $user = User::factory()->create();
        $file = File::create([
            'user_id' => $user->id,
            'display_name' => 'Unterlagen.zip',
            'path' => $path,
            'type' => 'application/zip',
            'size' => 7,
        ]);
        FileShare::create([
            'file_id' => $file->id,
            'shared_by_user_id' => $user->id,
            'email' => 'public-link',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $response = $this->get(route('files.shared-preview', $token))
            ->assertOk()
            ->assertSee('keine Browser-Vorschau verfügbar')
            ->assertSee('Datei herunterladen');
        $this->assertNull($response->headers->get('Content-Disposition'));
        $this->get(route('files.shared-content', $token))->assertStatus(415);
    }
}
