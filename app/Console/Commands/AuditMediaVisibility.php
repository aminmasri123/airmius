<?php

namespace App\Console\Commands;

use App\Support\UploadStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AuditMediaVisibility extends Command
{
    protected $signature = 'airmius:audit-media-visibility {--json : Print aggregate reference counts as JSON}';

    protected $description = 'Count restricted feed media and lesson video references using local metadata only';

    private const COUNTS = [
        'public_local' => 0,
        'protected_local' => 0,
        'external_or_unknown' => 0,
        'missing_local' => 0,
    ];

    public function handle(): int
    {
        $counts = array_fill_keys([
            'feed_images', 'feed_attachments', 'feed_thumbnails', 'lesson_videos', 'lesson_previews',
        ], self::COUNTS);

        try {
            DB::table('posts')->select('id', 'image')
                ->where('visibility', '!=', 'public')->whereNotNull('image')->where('image', '!=', '')
                ->chunkById(100, function ($posts) use (&$counts) {
                    foreach ($posts as $post) {
                        $counts['feed_images'][$this->feed($post->id, $post->image)]++;
                    }
                });

            // Chunk the references themselves, including posts with many attachments.
            DB::table('post_attachments as a')
                ->join('posts as p', 'p.id', '=', 'a.post_id')
                ->join('files as f', 'f.id', '=', 'a.file_id')
                ->where('p.visibility', '!=', 'public')
                ->select('a.id', 'a.post_id', 'f.path', 'f.thumbnail_path')
                ->chunkById(100, function ($files) use (&$counts) {
                    foreach ($files as $file) {
                        $counts['feed_attachments'][$this->feed($file->post_id, $file->path)]++;
                        if (filled($file->thumbnail_path)) {
                            $counts['feed_thumbnails'][$this->feed($file->post_id, $file->thumbnail_path)]++;
                        }
                    }
                }, 'a.id', 'id');

            DB::table('learning_lessons')->select('id', 'learning_course_id', 'is_preview', 'video_url')
                ->whereNotNull('video_url')->where('video_url', '!=', '')
                ->chunkById(100, function ($lessons) use (&$counts) {
                    foreach ($lessons as $lesson) {
                        $area = $lesson->is_preview ? 'lesson_previews' : 'lesson_videos';
                        $counts[$area][$this->video($lesson->learning_course_id, $lesson->video_url)]++;
                    }
                });
        } catch (Throwable) {
            // A database or filesystem exception can contain paths and connection details.
            $this->error('Media inventory incomplete.');

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
        } else {
            $rows = [];
            foreach ($counts as $area => $values) {
                $rows[] = [$area, ...array_values($values)];
            }
            $this->table(['area', ...array_keys(self::COUNTS)], $rows);
        }

        return self::SUCCESS;
    }

    private function feed(int $postId, ?string $value): string
    {
        $path = $this->relativePath($value ?? '');
        if (str_starts_with($path, 'storage/')) {
            return $this->inspect('public', substr($path, 8));
        }
        if (str_starts_with($path, 'private-post-media/') && ! str_starts_with($path, "private-post-media/$postId/")) {
            return 'external_or_unknown';
        }

        return $this->inspect(UploadStorage::disk($path), $path);
    }

    private function video(int $courseId, string $value): string
    {
        $path = $this->relativePath($value);
        $directory = "learning/courses/$courseId/lesson_video/";
        if (preg_match("~^api/v1/learning/courses/$courseId/videos/([A-Za-z0-9-]+[.][A-Za-z0-9]+)$~D", $path, $match)) {
            return $this->inspect('local', $directory.$match[1]);
        }
        $stored = str_starts_with($path, 'storage/');
        $file = $stored ? substr($path, 8) : $path;
        if (! str_starts_with($file, $directory) && ! str_starts_with($file, 'learning/videos/')) {
            return 'external_or_unknown';
        }

        return $this->inspect($stored ? 'public' : UploadStorage::disk(), $file);
    }

    private function relativePath(string $value): string
    {
        $base = rtrim((string) config('app.url'), '/');
        if ($base !== '' && str_starts_with($value, $base.'/')) {
            $value = substr($value, strlen($base));
        }
        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            $value = substr($value, 1);
        }

        return $value;
    }

    private function inspect(string $disk, string $path): string
    {
        // Creating a Laravel disk adapter can create its root directory. Use metadata only.
        $config = config("filesystems.disks.$disk");
        $root = str_replace('\\', '/', $config['root'] ?? '');
        if (($config['driver'] ?? null) !== 'local' || ! preg_match('~^(?:[A-Za-z]:)?/(?!/)~', $root)
            || ! preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_./ -]*$~D', $path)
            || ! is_dir($root) || ! is_readable($root)) {
            return 'external_or_unknown';
        }
        $file = rtrim($root, '/');
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment !== trim($segment, '. ')) {
                return 'external_or_unknown';
            }
            $file .= '/'.$segment;
            if (is_link($file)) {
                return 'external_or_unknown';
            }
        }
        if (! is_file($file)) {
            return 'missing_local';
        }
        $public = config('filesystems.disks.public');
        $publicRoot = rtrim(str_replace('\\', '/', $public['root'] ?? ''), '/');
        if (DIRECTORY_SEPARATOR === '\\') {
            $publicRoot = strtolower($publicRoot);
            $file = strtolower($file);
        }
        $insidePublicRoot = ($public['driver'] ?? null) === 'local'
            && $publicRoot !== '' && str_starts_with($file, $publicRoot.'/');
        if ($disk === 'public' || ($config['visibility'] ?? null) === 'public' || $insidePublicRoot) {
            return 'public_local';
        }

        return $disk === 'local' ? 'protected_local' : 'external_or_unknown';
    }
}
