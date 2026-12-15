<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\File;
use App\Models\FileShare;
use App\Models\User;
use App\Support\ClubPermissions;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicFileShareAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $member;
    private Club $club;
    private File $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(UploadStorage::privateDisk());
        $this->owner = User::factory()->create();
        $this->member = User::factory()->create();
        $this->club = Club::factory()->create(['owner_id' => $this->owner->id]);
        $this->club->users()->attach($this->member->id, [
            'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
        ]);
        $path = UploadStorage::privatePath('tests/share-personal.txt');
        Storage::disk(UploadStorage::privateDisk())->put($path, 'synthetic file data');
        $this->file = File::create([
            'user_id' => $this->owner->id, 'club_id' => $this->club->id, 'audience' => 'club_members',
            'display_name' => 'Vereinsprotokoll.txt', 'path' => $path, 'type' => 'text/plain', 'size' => 19,
        ]);
    }

    private function path(): string
    {
        return "/api/v1/uploads/{$this->file->id}/public-share";
    }

    private function issue(User $user): string
    {
        return $this->actingAs($user)->postJson($this->path(), ['expires_in_days' => 7])
            ->assertCreated()->assertJsonPath('data.file_id', $this->file->id)->json('data.url');
    }

    private function workspace(User $user, bool $canRevoke): void
    {
        $scope = "?scope=club&club_id={$this->club->id}";
        $this->actingAs($user)->getJson('/api/v1/files'.$scope)->assertOk()
            ->assertJsonPath('data.files.0.id', $this->file->id)
            ->assertJsonPath('data.files.0.has_public_shares', $canRevoke);
        $this->get(route('auth.files.index').$scope)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('files.data.0.id', $this->file->id)
                ->where('files.data.0.has_public_shares', $canRevoke));
    }

    private function inaccessible(string $link, int $status = 404): void
    {
        foreach (['', '/content', '/download'] as $suffix) {
            $result = $this->get($link.$suffix)->assertStatus($status)
                ->assertDontSee($this->file->display_name)->assertDontSee('synthetic file data');
            $this->assertTrue($result->headers->hasCacheControlDirective('no-store'));
            $result->assertHeader('Referrer-Policy', 'no-referrer');
        }
    }

    public function test_both_workspaces_show_only_own_revocable_links(): void
    {
        $ownerLink = $this->issue($this->owner);
        $this->workspace($this->owner, true);
        $this->workspace($this->member, false);
        $this->deleteJson($this->path())->assertOk()->assertJsonPath('data.count', 0);
        $memberLink = $this->issue($this->member);
        $this->workspace($this->member, true);
        $this->deleteJson($this->path())->assertOk()->assertJsonPath('data.count', 1);
        $this->workspace($this->member, false);
        $this->workspace($this->owner, true);
        $this->get($ownerLink)->assertOk();
        $this->inaccessible($memberLink);
    }

    public function test_mobile_download_requires_export_permission_and_the_correct_account(): void
    {
        $url = "/api/v1/files/{$this->file->id}/download";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $response = $this->actingAs($this->member)->getJson($url)
            ->assertOk()->assertDownload($this->file->display_name);
        $this->assertSame('synthetic file data', $response->streamedContent());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->club->users()->updateExistingPivot($this->member->id, [
            'permission_overrides' => [ClubPermissions::FILES_EXPORT => false],
        ]);
        $this->getJson("/api/v1/files/{$this->file->id}/preview")->assertOk();
        $this->getJson($url)->assertForbidden();
    }

    public function test_a_stale_web_tab_cannot_issue_or_revoke_for_a_different_club_member(): void
    {
        $headers = ['X-Airmius-File-Actor' => (string) $this->member->id];
        $link = $this->actingAs($this->member)->postJson($this->path(), [], $headers)
            ->assertCreated()->json('data.url');
        $this->actingAs($this->owner)->postJson($this->path(), [], $headers)->assertForbidden();
        $ownerLink = $this->issue($this->owner);
        $this->deleteJson($this->path(), [], $headers)->assertForbidden();
        $this->assertDatabaseCount('file_shares', 2);
        $this->get($link)->assertOk();
        $this->get($ownerLink)->assertOk();
    }

    public function test_revoked_permission_blocks_even_an_existing_link_for_an_authorized_visitor(): void
    {
        $url = $this->issue($this->member);
        $this->get($url)->assertOk();
        $this->club->users()->updateExistingPivot($this->member->id, [
            'permission_overrides' => [ClubPermissions::FILES_SHARE => false],
        ]);
        $this->postJson($this->path())->assertForbidden();
        $this->actingAs($this->owner);
        $this->inaccessible($url);
        $this->assertNull(FileShare::sole()->downloaded_at);
    }

    public function test_club_departure_blocks_the_issuers_link_without_blocking_a_second_issuer(): void
    {
        $ownerLink = $this->issue($this->owner);
        $url = $this->issue($this->member);
        $this->club->users()->updateExistingPivot($this->member->id, ['membership_status' => 'non_member']);
        $this->actingAs(User::factory()->create())->postJson($this->path())->assertForbidden();
        $this->deleteJson($this->path())->assertForbidden();
        $this->get($ownerLink.'/content')->assertOk();
        $this->inaccessible($url);
    }

    public function test_invalid_and_expired_links_have_private_error_responses_at_exact_expiry(): void
    {
        $this->freezeSecond();
        $url = $this->issue($this->owner);
        $this->travel(7)->days();
        $this->inaccessible($url, 410);
        $this->get($url)->assertSee(__('file_manager.link_expired'));
        $this->inaccessible($url.'invalid');
        $this->get($url.'invalid')->assertSee(__('file_manager.link_unavailable'));
        $this->getJson($url)->assertGone()->assertExactJson(['message' => __('file_manager.link_expired')]);
        $this->assertNull(FileShare::sole()->downloaded_at);
    }

    public function test_a_suspended_or_anonymized_issuer_no_longer_publishes_files(): void
    {
        $url = $this->issue($this->member);
        $this->actingAs($this->owner);
        $this->member->forceFill(['account_status' => 'suspended'])->save();
        $this->inaccessible($url);
        $this->member->forceFill(['account_status' => 'active', 'privacy_status' => 'anonymized'])->save();
        $this->inaccessible($url);
    }
}
