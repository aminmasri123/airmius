<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Story;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoryMediaAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.uploads_disk' => 'public', 'filesystems.private_uploads_disk' => 'local']);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_mobile_bearer_can_read_the_story_without_a_browser_session(): void
    {
        $author = User::factory()->create();
        $story = Story::create([
            'user_id' => $author->id, 'visibility' => 'public',
            'media_type' => 'image/png', 'media_path' => UploadStorage::privatePath('stories/photo.png'),
            'moderation_status' => 'approved', 'expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($story->media_path, 'photo');
        $token = User::factory()->create()->createToken('test phone')->plainTextToken;
        $this->withToken($token)->getJson($story->media_url.'?view=1')
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertStreamedContent('photo');
    }

    public function test_private_media_and_thumbnail_require_live_membership_and_expire_before_cleanup(): void
    {
        [$owner, $member, $other] = User::factory()->count(3)->create()->all();
        $club = Club::factory()->create(['owner_id' => $owner->id, 'is_listed' => true]);
        $club->users()->attach($member->id, ['membership_status' => 'active', 'role' => 'member']);
        $story = Story::create([
            'user_id' => $owner->id, 'club_id' => $club->id, 'visibility' => 'organization',
            'media_type' => 'video/mp4', 'media_path' => UploadStorage::privatePath('stories/clip.mp4'),
            'media_thumbnail_path' => UploadStorage::privatePath('stories/preview.png'),
            'moderation_status' => 'approved', 'expires_at' => now()->addHour(),
        ]);
        $disk = Storage::disk('local');
        $disk->put($story->media_path, 'clip');
        $disk->put($story->media_thumbnail_path, 'preview');
        $urls = [$story->media_url, $story->media_thumbnail_url];
        $this->getJson($urls[0])->assertUnauthorized();
        foreach ($urls as $url) {
            $this->actingAs($other)->getJson($url)->assertForbidden();
        }
        $this->actingAs($member)->get($urls[0])->assertOk()->assertStreamedContent('clip');
        $this->get($urls[1])->assertOk()->assertStreamedContent('preview');
        $this->getJson('/api/v1/stories')->assertJsonCount(1, 'data');
        $club->users()->updateExistingPivot($member->id, ['membership_status' => 'removal_pending']);
        foreach ($urls as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->getJson('/api/v1/stories')->assertJsonCount(0, 'data');
        $this->get('/feed')->assertInertia(fn ($page) => $page->has('stories', 0));
        $this->actingAs($owner)->postJson("/api/v1/stories/{$story->id}/viewed")->assertOk();
        $this->assertSame(0, $story->views()->count());
        $this->travelTo($story->expires_at);
        foreach ($urls as $url) {
            $this->getJson($url)->assertNotFound();
        }
        $this->postJson("/api/v1/stories/{$story->id}/viewed")->assertForbidden();
        $disk->assertExists([$story->media_path, $story->media_thumbnail_path]);
        $this->travel(1)->second();
        $this->artisan('airmius:prune-expired-stories')->assertSuccessful();
        $disk->assertMissing([$story->media_path, $story->media_thumbnail_path]);
    }

    public function test_web_story_upload_is_private_and_hidden_media_is_not_served(): void
    {
        [$owner, $other] = User::factory()->count(2)->create()->all();
        $this->actingAs($owner)->post('/stories', [
            'visibility' => 'public', 'caption' => 'Spieltag',
            'media' => UploadedFile::fake()->image('training.png', 32, 32),
        ])->assertRedirect();
        $story = Story::sole();
        $url = $story->media_url;
        $this->assertTrue(UploadStorage::isPrivate($story->media_path));
        Storage::disk('local')->assertExists($story->media_path);
        Storage::disk('public')->assertMissing($story->media_path);
        $this->actingAs($other)->get($url)->assertOk();
        $story->update(['moderation_status' => 'reported']);
        $this->getJson($url)->assertForbidden();
        $story->update(['moderation_status' => 'removed']);
        $this->actingAs($owner)->getJson($url)->assertNotFound();
        $this->delete('/stories/'.$story->id)->assertRedirect();
        Storage::disk('local')->assertMissing($story->media_path);
    }

    public function test_old_media_is_read_via_policy_and_removed_from_its_original_disk(): void
    {
        $owner = User::factory()->create();
        $story = Story::create([
            'user_id' => $owner->id, 'visibility' => 'public',
            'media_type' => 'image/jpeg', 'media_path' => 'stories/old.jpg',
            'moderation_status' => 'approved', 'expires_at' => now()->addHour(),
        ]);
        Storage::disk('public')->put($story->media_path, 'old');
        $this->assertSame(route('api.v1.stories.media', $story), $story->media_url);
        $this->actingAs($owner)->get($story->media_url)->assertOk()->assertStreamedContent('old');
        $this->deleteJson('/api/v1/stories/'.$story->id)->assertNoContent();
        Storage::disk('public')->assertMissing($story->media_path);
    }
}
