<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\LearningCourse;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MediaVisibilityAuditTest extends TestCase
{
    use RefreshDatabase;

    private const AUDIT = 'airmius:audit-media-visibility';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config([
            'app.url' => 'https://audit.test',
            'filesystems.uploads_disk' => 'public',
            'filesystems.private_uploads_disk' => 'local',
        ]);
        foreach (['local', 'public'] as $name) {
            $fake = Storage::fake('audit_'.$name);
            Storage::set($name, $fake);
            config(["filesystems.disks.$name.root" => $fake->path('')]);
        }
    }

    public function test_audit_counts_references_without_disclosing_or_modifying_records_or_media(): void
    {
        $author = User::factory()->create();
        $posts = [];
        foreach (['private', 'friends', 'team', 'organization', 'public'] as $visibility) {
            $posts[$visibility] = Post::factory()->create([
                'user_id' => $author->id, 'content' => 'Private material', 'visibility' => $visibility, 'image' => null,
            ]);
        }
        $private = $posts['private'];
        $team = $posts['team'];
        $private->update(['image' => 'posts/old-photo.jpg']);
        $team->update(['image' => "private-post-media/$team->id/team.jpg"]);
        $posts['friends']->update(['image' => 'https://outside.test/storage/posts/old-photo.jpg']);
        $posts['organization']->update(['image' => 'posts/missing.jpg']);
        $posts['public']->update(['image' => 'posts/old-photo.jpg']);
        $original = File::create([
            'user_id' => $author->id, 'display_name' => 'Private attachment', 'type' => 'video/mp4',
            'path' => 'teams/5/posts/clip.mp4', 'thumbnail_path' => 'teams/5/posts/thumbnails/clip.jpg', 'size' => 60,
        ]);
        $private->attachments()->create(['file_id' => $original->id]);
        $posts['public']->attachments()->create(['file_id' => $original->id]);
        $protected = File::create([
            'user_id' => $author->id, 'display_name' => 'Another file', 'type' => 'video/mp4', 'size' => 80,
            'path' => "private-post-media/$team->id/clip.mp4", 'thumbnail_path' => "private-post-media/$team->id/clip.jpg",
        ]);
        $team->attachments()->create(['file_id' => $protected->id]);
        foreach (['posts/old-photo.jpg', $original->path, $original->thumbnail_path] as $path) {
            Storage::disk('public')->put($path, 'Original bytes');
        }
        foreach ([$team->image, $protected->path, $protected->thumbnail_path] as $path) {
            Storage::disk('local')->put($path, 'Protected bytes');
        }

        foreach ([true, false] as $public) {
            $course = LearningCourse::create([
                'user_id' => $author->id, 'title' => 'Confidential '.($public ? 'A' : 'B'), 'category' => 'training',
                'status' => $public ? 'published' : 'draft', 'is_public' => $public, 'level' => 'beginner',
            ]);
            $section = $course->sections()->create(['title' => 'Section', 'position' => 1]);
            $folder = "learning/courses/$course->id/lesson_video/";
            Storage::disk('public')->put($folder.'legacy.mp4', 'Legacy bytes');
            Storage::disk('local')->put($folder.'current.webm', 'Private video');
            foreach ([
                'https://audit.test/storage/'.$folder.'legacy.mp4',
                "https://audit.test/api/v1/learning/courses/$course->id/videos/current.webm",
                'https://outside.test/storage/'.$folder.'legacy.mp4',
                "https://audit.test/api/v1/learning/courses/$course->id/videos/missing.mp4",
                '/storage/'.$folder.'legacy.mp4',
            ] as $i => $url) {
                $section->lessons()->create([
                    'learning_course_id' => $course->id, 'title' => 'Private lesson', 'video_url' => $url,
                    'is_preview' => $i === 4, 'position' => $i + 1,
                ]);
            }
        }

        $before = $this->snapshot();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertSame(0, Artisan::call(self::AUDIT, ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(3, $queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select .* limit 100/i', $query['query']);
        }
        $counts = static fn ($public, $protected, $unknown, $missing) => [
            'public_local' => $public, 'protected_local' => $protected,
            'external_or_unknown' => $unknown, 'missing_local' => $missing,
        ];
        $this->assertSame([
            'feed_images' => $counts(1, 1, 1, 1),
            'feed_attachments' => $counts(1, 1, 0, 0),
            'feed_thumbnails' => $counts(1, 1, 0, 0),
            'lesson_videos' => $counts(2, 2, 2, 2),
            'lesson_previews' => $counts(2, 0, 0, 0),
        ], $report);
        $this->assertSame(0, Artisan::call(self::AUDIT));
        $this->assertDoesNotMatchRegularExpression('~https?|[/\\\\]|\\.jpg|\\.mp4|\\.webm|Confidential|Private|bytes~i', Artisan::output());
        $this->assertSame($before, $this->snapshot());
        Http::assertNothingSent();
    }

    public function test_remote_disks_ambiguous_references_and_absent_roots_are_never_opened_or_created(): void
    {
        $root = Storage::disk('local')->path('not-created');
        config([
            'filesystems.uploads_disk' => 'remote',
            'filesystems.disks.remote' => ['driver' => 's3', 'endpoint' => 'https://outside.test'],
            'filesystems.disks.local.root' => $root,
        ]);
        $author = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'private', 'image' => null]);
        $post->update(['image' => "private-post-media/$post->id/private.jpg"]);
        $external = ['user_id' => $author->id, 'visibility' => 'team', 'content' => 'Sensitive', 'image' => 'posts/old.mp4'];
        DB::table('posts')->insert(array_fill(0, 101, $external));
        foreach (['/storage/../x.jpg', '//outside.test/f.mp4', 'private-post-media/999/clip.jpg', 'https://audit.test.invalid/f.jpg'] as $image) {
            Post::factory()->create([...$external, 'image' => $image]);
        }
        $this->assertSame(0, Artisan::call(self::AUDIT, ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(106, $report['feed_images']['external_or_unknown']);
        $this->assertSame(106, array_sum($report['feed_images']));
        $this->assertDirectoryDoesNotExist($root);
        Http::assertNothingSent();
    }

    public function test_private_disks_inside_the_public_directory_are_not_reported_as_protected(): void
    {
        $public = Storage::disk('public');
        $post = Post::factory()->create([
            'user_id' => User::factory()->create()->id, 'visibility' => 'private', 'image' => null,
        ]);
        $path = "private-post-media/$post->id/clip.jpg";
        $post->update(['image' => $path]);
        $public->put('overlap/'.$path, 'Synthetic content');
        config(['filesystems.disks.local.root' => $public->path('overlap')]);

        $this->assertSame(0, Artisan::call(self::AUDIT, ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $report['feed_images']['public_local']);
        $this->assertSame(0, $report['feed_images']['protected_local']);
        $this->assertSame('Synthetic content', $public->get('overlap/'.$path));
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['posts', 'files', 'post_attachments', 'learning_courses', 'learning_lessons'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        foreach (['local', 'public'] as $name) {
            $disk = Storage::disk($name);
            foreach ($disk->allFiles() as $path) {
                $snapshot[$name][$path] = $disk->get($path);
            }
        }

        return $snapshot;
    }
}
