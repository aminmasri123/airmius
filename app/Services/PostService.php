<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\File;
use App\Models\Post;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Support\UploadStorage;
use Illuminate\Support\Facades\Storage;

class PostService
{
    public function __construct(
        private MediaOptimizer $mediaOptimizer,
        private DomainEventPublisher $domainEvents,
    ) {}

    public function create($user, $data)
    {
        return DB::transaction(function () use ($user, $data) {
            // Serialize publications across app/web requests for the same account.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $this->assertCanPublish($user);
            DB::table('post_publications')->where('user_id', $user->id)
                ->where('published_at', '<=', now()->subHours(24))->delete();
            DB::table('post_publications')->insert([
                'user_id' => $user->id,
                'published_at' => now(),
            ]);
            $post = Post::create([
                'user_id' => $user->id,
                'club_id' => $data['club_id'] ?? null,
                'team_id' => $data['team_id'] ?? null,
                'sport_id' => $data['sport_id'] ?? null,
                'post_type' => $data['post_type'] ?? 'normal',
                'content_origin' => $data['content_origin'] ?? 'self',
                'visibility' => $data['visibility'] ?? 'organization',
                'content' => $data['content'],
                'image' => $data['image'] ?? null,
            ]);

            $post->sportSkills()->sync($data['sport_skill_ids'] ?? []);

            $this->attachFiles($post, $user, $data['attachments'] ?? []);
            $this->recordActivity($post, 'post.created', $user);
            $this->domainEvents->record(
                'community.post.created.v1',
                $post,
                payload: [
                    'visibility' => $post->visibility,
                    'post_type' => $post->post_type,
                    'sport_id' => $post->sport_id,
                    'attachment_count' => count($data['attachments'] ?? []),
                ],
                audience: array_filter([
                    'users' => [$user->id],
                    'teams' => $post->team_id ? [$post->team_id] : null,
                    'clubs' => $post->club_id ? [$post->club_id] : null,
                ]),
            );

            return $post;
        });
    }

    public function assertCanPublish($user): void
    {
        $publications = DB::table('post_publications')->where('user_id', $user->id)
            ->where('published_at', '>', now()->subHours(24))
            ->orderBy('published_at')->pluck('published_at');

        if ($publications->count() >= 5) {
            $availableAt = \Illuminate\Support\Carbon::parse($publications[$publications->count() - 5])->addHours(24);
            $minutes = max(1, (int) ceil(now()->diffInSeconds($availableAt) / 60));
            throw \Illuminate\Validation\ValidationException::withMessages([
                'content' => "Du kannst maximal 5 Beiträge innerhalb von 24 Stunden veröffentlichen. Bitte versuche es in {$minutes} Minuten erneut. Dein Entwurf bleibt erhalten.",
            ]);
        }
    }

    public function attachFiles(Post $post, $user, array $attachments): void
    {
        if (in_array($post->visibility, ['private', 'friends'], true)) {
            $post->files()->update(['club_id' => null, 'team_id' => null]);
        }
        collect($attachments)
            ->filter(fn ($attachment) => $attachment instanceof UploadedFile)
            ->each(function (UploadedFile $attachment) use ($post, $user) {
                $file = File::create([
                    'club_id' => $post->club_id,
                    'team_id' => $post->team_id,
                    'user_id' => $user->id,
                    'display_name' => $this->displayNameForUpload($attachment),
                    ...$this->mediaOptimizer->store($attachment, $this->directoryFor($post, $user->id)),
                ]);

                $post->attachments()->create([
                    'file_id' => $file->id,
                ]);
            });

        if (in_array($post->visibility, ['private', 'friends'], true)) {
            if ($post->image) {
                $post->update(['image' => $this->protectMedia($post, $post->image)]);
            }
            foreach ($post->files()->get() as $file) {
                $file->update([
                    'path' => $this->protectMedia($post, $file->path),
                    'thumbnail_path' => $file->thumbnail_path ? $this->protectMedia($post, $file->thumbnail_path) : null,
                ]);
            }
        }
    }

    private function protectMedia(Post $post, string $path): string
    {
        if (str_starts_with($path, 'private-post-media/')) {
            return $path;
        }
        $source = Storage::disk(UploadStorage::disk());
        $destination = 'private-post-media/'.$post->id.'/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
        $stream = $source->readStream($path);
        if (! is_resource($stream)) {
            throw new \RuntimeException('Unable to read post media for private storage.');
        }
        try {
            if (! Storage::disk('local')->put($destination, $stream)) {
                throw new \RuntimeException('Unable to protect post media.');
            }
        } finally {
            fclose($stream);
        }
        if (! $source->delete($path)) {
            throw new \RuntimeException('Unable to remove public post media.');
        }
        return $destination;
    }

    public function recordActivity(Post $post, string $type, $user, array $data = []): void
    {
        Activity::create([
            'user_id' => $user->id,
            'club_id' => $post->club_id,
            'team_id' => $post->team_id,
            'type' => $type,
            'subject_type' => Post::class,
            'subject_id' => $post->id,
            'data' => array_merge([
                'visibility' => $post->visibility,
            ], $data),
        ]);
    }

    public function revisionSnapshot(Post $post): array
    {
        $post->loadMissing('attachments:id,post_id,file_id');

        return [
            'content' => $post->content,
            'image' => $post->image,
            'visibility' => $post->visibility,
            'post_type' => $post->post_type,
            'content_origin' => $post->content_origin,
            'club_id' => $post->club_id,
            'team_id' => $post->team_id,
            'sport_id' => $post->sport_id,
            'sport_skill_ids' => $post->sportSkills()->orderBy('sport_skills.id')->pluck('sport_skills.id')->all(),
            'attachment_file_ids' => $post->attachments->pluck('file_id')->sort()->values()->all(),
        ];
    }

    public function recordRevision(Post $post, $user, array $before, array $engagementAtEdit): void
    {
        $post->unsetRelation('attachments');
        $after = $this->revisionSnapshot($post->fresh());
        $changedFields = collect(array_keys($before))
            ->filter(fn (string $field) => json_encode($before[$field]) !== json_encode($after[$field]))
            ->values()
            ->all();

        $this->recordActivity($post, 'post.updated', $user, [
            'changed_fields' => $changedFields,
            'before' => $before,
            'after' => $after,
            'engagement_at_edit' => $engagementAtEdit,
        ]);
    }

    private function directoryFor(Post $post, int $userId): string
    {
        if ($post->team_id) {
            return 'teams/'.$post->team_id.'/posts';
        }

        if ($post->club_id) {
            return 'clubs/'.$post->club_id.'/posts';
        }

        return 'users/'.$userId.'/posts';
    }

    private function displayNameForUpload(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $name));

        return Str::limit($name !== '' ? $name : 'Datei', 180, '');
    }
}
