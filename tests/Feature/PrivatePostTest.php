<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Club;
use App\Models\File;
use App\Models\Post;
use App\Models\Team;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrivatePostTest extends TestCase
{
    use RefreshDatabase;

    public static function imageReplacementRoutes(): array
    {
        return [
            'web upload' => ['web'],
            'app upload' => ['api'],
            'app draft' => ['draft'],
        ];
    }

    #[DataProvider('imageReplacementRoutes')]
    public function test_image_replacement_keeps_the_old_public_file_until_the_new_image_is_saved(string $route): void
    {
        $public = Storage::fake('public');
        Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        $author = User::factory()->create();
        $original = 'posts/original.png';
        $post = Post::factory()->create([
            'user_id' => $author->id, 'visibility' => 'public', 'image' => $original, 'content' => 'Original',
        ]);
        $public->put($original, 'original');
        $endpoint = '/api/v1/posts/'.$post->id;
        $body = ['content' => 'Updated', 'visibility' => 'public', 'post_type' => 'normal', 'content_origin' => 'self'];
        if ($route === 'web') {
            $this->actingAs($author);
        } else {
            Sanctum::actingAs($author);
        }
        $draft = null;
        if ($route === 'draft') {
            $this->putJson($endpoint, $body + ['image' => 'post-image-drafts/'.$author->id.'/missing.png'])
                ->assertUnprocessable()->assertJsonValidationErrors(['image']);
            $public->assertExists($original);
            $draft = $this->post('/api/v1/post-images', ['image' => UploadedFile::fake()->image('photo.png')], [
                'Accept' => 'application/json',
            ])->assertCreated()->json('data.path');
        }
        $replace = fn (string $visibility) => $this->post(
            $route === 'web' ? route('auth.posts.update', $post) : $endpoint,
            ['_method' => 'PUT', 'image' => $draft ?? UploadedFile::fake()->image('photo.png'), 'visibility' => $visibility] + $body,
            ['Accept' => 'application/json'],
        );

        // Simulate a storage failure after the upload and request validation succeeded.
        $unwritable = \Mockery::mock($public)->makePartial();
        $unwritable->shouldReceive('put')->once()->andReturn(false);
        Storage::set('public', $unwritable);
        try {
            $replace('public')->assertServerError();
        } finally {
            Storage::set('public', $public);
        }
        $this->assertSame('original', $public->get($original));
        $this->assertSame($original, $post->refresh()->image);
        $this->assertSame('Original', $post->content);
        if ($draft) {
            Storage::disk('local')->assertExists($draft);
        }
        $response = $replace('private');
        if ($route === 'web') {
            $response->assertRedirect();
        } else {
            $response->assertOk();
        }
        $public->assertMissing($original);
        $this->assertSame('private', $post->refresh()->visibility);
        $this->assertStringStartsWith('private-post-media/'.$post->id.'/', $post->image);
        Storage::disk('local')->assertExists($post->image);
        if ($draft) {
            Storage::disk('local')->assertMissing($draft);
        }
    }

    public function test_failed_revision_rolls_back_the_new_public_image_and_keeps_the_draft_for_retry(): void
    {
        $public = Storage::fake('public');
        $local = Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        $author = User::factory()->create();
        $post = Post::factory()->create([
            'user_id' => $author->id, 'visibility' => 'public', 'image' => 'posts/original.png',
        ]);
        $public->put($post->image, 'original');
        Sanctum::actingAs($author);
        $draft = $this->post('/api/v1/post-images', ['image' => UploadedFile::fake()->image('photo.png')], [
            'Accept' => 'application/json',
        ])->assertCreated()->json('data.path');
        Activity::creating(static function (Activity $activity) {
            if ($activity->type === 'post.updated') {
                throw \Illuminate\Validation\ValidationException::withMessages(['revision' => 'Unable to save revision.']);
            }
        });
        $this->putJson('/api/v1/posts/'.$post->id, [
            'image' => $draft, 'visibility' => 'public', 'post_type' => 'normal', 'content_origin' => 'self',
        ])->assertUnprocessable()->assertJsonValidationErrors(['revision']);
        $this->assertSame([$post->image], $public->allFiles());
        $this->assertSame($post->image, $post->fresh()->image);
        $local->assertExists($draft);
    }

    public function test_app_pre_upload_is_private_until_the_uploader_publishes_to_the_chosen_audience(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        [$author, $other] = User::factory()->count(2)->create();
        foreach (['private', 'public'] as $audience) {
            Sanctum::actingAs($author);
            $path = $this->post('/api/v1/post-images', ['image' => UploadedFile::fake()->image('photo.png')], [
                'Accept' => 'application/json',
            ])->assertCreated()->assertJsonPath('data.url', null)->json('data.path');
            Storage::disk('local')->assertExists($path);
            $this->assertEmpty(Storage::disk('public')->allFiles());
            $payload = ['visibility' => $audience, 'post_type' => 'normal', 'content_origin' => 'self', 'image' => $path];
            Sanctum::actingAs($other);
            $this->postJson('/api/v1/feed', $payload)->assertUnprocessable()->assertJsonValidationErrors(['image']);
            Storage::disk('local')->assertExists($path);
            Sanctum::actingAs($author);
            $response = $this->postJson('/api/v1/feed', $payload)->assertCreated();
            $post = Post::findOrFail($response->json('data.id'));
            Storage::disk('local')->assertMissing($path);
            $this->postJson('/api/v1/feed', $payload)->assertUnprocessable()->assertJsonValidationErrors(['image']);
            $this->get($response->json('data.image_url'))->assertOk();
            Sanctum::actingAs($other);
            if ($audience === 'private') {
                Storage::disk('local')->assertExists($post->image);
                $this->assertEmpty(Storage::disk('public')->allFiles());
                $this->getJson($response->json('data.image_url'))->assertForbidden();
            } else {
                Storage::disk('public')->assertExists($post->image);
                $this->get($response->json('data.image_url'))->assertOk();
            }
        }
    }

    public function test_existing_image_attachment_and_thumbnail_follow_club_team_and_private_visibility(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        [$author, $player, $member, $other] = User::factory()->count(4)->create();
        $club = Club::factory()->create(['owner_id' => $author->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach([$player->id, $member->id], ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($player->id, ['role' => 'Player']);
        $post = Post::factory()->create([
            'user_id' => $author->id, 'visibility' => 'public', 'moderation_status' => 'approved', 'image' => 'posts/team.png',
        ]);
        $file = File::create([
            'user_id' => $author->id, 'path' => 'posts/photo.jpg', 'thumbnail_path' => 'posts/thumb.jpg',
            'display_name' => 'photo.jpg', 'type' => 'image/jpeg', 'size' => 4,
        ]);
        $post->attachments()->create(['file_id' => $file->id]);
        $original = [$post->image, $file->path, $file->thumbnail_path];
        foreach ($original as $path) {
            Storage::disk('public')->put($path, 'test');
        }
        $body = ['content' => 'Teamtraining', 'post_type' => 'normal', 'content_origin' => 'self'];
        $endpoint = '/api/v1/posts/'.$post->id;
        Sanctum::actingAs($author);
        $this->putJson($endpoint, $body + ['visibility' => 'organization', 'club_id' => $club->id])->assertOk();
        Storage::disk('public')->assertMissing($original);
        $file->refresh();
        $paths = [$post->fresh()->image, $file->path, $file->thumbnail_path];
        Storage::disk('local')->assertExists($paths);
        $urls = array_map(fn ($path) => UploadStorage::url($path), $paths);
        $urls[] = $endpoint.'/image';
        foreach ($urls as $url) {
            Sanctum::actingAs($member);
            $this->get($url)->assertOk();
            Sanctum::actingAs($other);
            $this->getJson($url)->assertForbidden();
        }
        Sanctum::actingAs($author);
        $this->putJson($endpoint, $body + ['visibility' => 'team', 'team_id' => $team->id])->assertOk();
        $this->assertSame($team->id, $file->fresh()->team_id);
        foreach ($urls as $url) {
            Sanctum::actingAs($player);
            $this->get($url)->assertOk();
            Sanctum::actingAs($member);
            $this->getJson($url)->assertForbidden();
        }
        $this->getJson('/api/v1/files/'.$file->id.'/preview')->assertForbidden();
        Sanctum::actingAs($author);
        $this->putJson($endpoint, $body + ['visibility' => 'private'])->assertOk();
        foreach ($urls as $url) {
            Sanctum::actingAs($author);
            $this->get($url)->assertOk();
            Sanctum::actingAs($player);
            $this->getJson($url)->assertForbidden();
        }
        $this->getJson('/api/v1/files/'.$file->id.'/preview')->assertForbidden();
    }

    public function test_new_team_uploads_require_membership_for_both_app_and_web_media_urls(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        [$author, $player, $other] = User::factory()->count(3)->create();
        $club = Club::factory()->create(['owner_id' => $author->id]);
        $team = Team::factory()->create(['club_id' => $club->id]);
        $club->users()->attach($player->id, ['role' => 'member', 'membership_status' => 'active']);
        $team->users()->attach($player->id, ['role' => 'Player']);
        Sanctum::actingAs($author);
        $payload = ['visibility' => 'team', 'team_id' => $team->id, 'content' => 'Training', 'post_type' => 'normal', 'content_origin' => 'self'];
        $id = $this->post('/api/v1/feed', $payload + [
            'image' => UploadedFile::fake()->image('photo.png'),
            'attachments' => [UploadedFile::fake()->createWithContent('info.txt', 'Training')],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $post = Post::findOrFail($id);
        $this->assertEmpty(Storage::disk('public')->allFiles());
        foreach ([$post->image, $post->files()->sole()->path] as $path) {
            $url = UploadStorage::url($path);
            Sanctum::actingAs($player);
            $cache = $this->get($url)->assertOk()->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cache);
            $this->assertStringContainsString('private', $cache);
            Sanctum::actingAs($other);
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_private_posts_can_be_created_and_updated_without_retaining_club_scope(): void
    {
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        Sanctum::actingAs($owner);
        $payload = ['visibility' => 'private', 'content' => 'Private note', 'post_type' => 'normal', 'content_origin' => 'self', 'club_id' => $club->id];
        $id = $this->postJson('/api/v1/feed', $payload)->assertCreated()
            ->assertJsonPath('data.visibility', 'private')->assertJsonPath('data.club_id', null)->json('data.id');
        $this->putJson('/api/v1/posts/'.$id, [...$payload, 'content' => 'Updated private note'])
            ->assertOk()->assertJsonPath('data.content', 'Updated private note');

        $this->actingAs($owner)->post(route('auth.posts.store'), $payload)->assertRedirect();
        $post = Post::latest('id')->first();
        $this->assertSame('private', $post->visibility);
        $this->assertNull($post->club_id);
        $this->post(route('auth.posts.update', $post), [...$payload, '_method' => 'PUT'])->assertRedirect();

        $this->putJson('/api/v1/posts/'.$id, [...$payload, 'visibility' => 'public'])->assertOk();
        $this->putJson('/api/v1/posts/'.$id, $payload)->assertOk();
        $this->assertSame('private', Post::findOrFail($id)->visibility);
    }

    public function test_private_post_is_visible_only_to_its_author(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $owner->id, 'visibility' => 'private', 'content' => 'Hidden private note', 'moderation_status' => 'approved']);
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/posts/'.$post->id)->assertOk();
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/posts/'.$post->id)->assertForbidden();
        $this->getJson('/api/v1/posts/'.$post->id.'/comments')->assertForbidden();
        $this->getJson('/api/v1/feed')->assertOk()->assertDontSee('Hidden private note');
        $this->actingAs($other)->get(route('auth.feed.index'))->assertOk()->assertDontSee('Hidden private note');
        \Spatie\Permission\Models\Role::findOrCreate('super_admin', 'web');
        $other->assignRole('super_admin');
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($other)->allows('view', $post));
    }

    public function test_existing_media_is_protected_when_post_becomes_private(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        $owner = User::factory()->create();
        $club = Club::factory()->create(['owner_id' => $owner->id]);
        $post = Post::factory()->create(['user_id' => $owner->id, 'visibility' => 'public', 'image' => 'posts/photo.png']);
        $file = \App\Models\File::create([
            'user_id' => $owner->id, 'club_id' => $club->id, 'path' => 'posts/note.txt',
            'display_name' => 'note.txt', 'type' => 'text/plain', 'size' => 4,
        ]);
        $post->attachments()->create(['file_id' => $file->id]);
        \Illuminate\Support\Facades\Storage::disk('public')->put('posts/photo.png', 'photo');
        \Illuminate\Support\Facades\Storage::disk('public')->put('posts/note.txt', 'note');
        Sanctum::actingAs($owner);
        $this->putJson('/api/v1/posts/'.$post->id, [
            'content' => 'My private media', 'visibility' => 'private', 'post_type' => 'normal', 'content_origin' => 'self',
        ])->assertOk();
        $post->refresh();
        $file->refresh();
        $this->assertNull($file->club_id);
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('posts/photo.png');
        \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('posts/note.txt');
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($post->image);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($file->path);
        $url = \App\Support\UploadStorage::url($file->path);
        $this->get($url)->assertOk();
        $this->getJson('/api/v1/posts/'.$post->id.'/image')->assertOk();
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->getJson($url)->assertForbidden();
        $this->getJson('/api/v1/files/'.$file->id.'/preview')->assertForbidden();
        $this->getJson('/api/v1/posts/'.$post->id.'/image')->assertForbidden();
    }
}
