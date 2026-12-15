<?php

namespace Tests\Feature;

use App\Models\LearningCourse;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LearningLessonUploadTest extends TestCase
{
    use RefreshDatabase;

    public static function platforms(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('platforms')]
    public function test_creator_can_upload_files_and_save_them_in_new_and_existing_lessons(bool $api): void
    {
        Storage::fake(UploadStorage::disk());
        Storage::fake('local');
        [$course, $section] = $this->course();
        $api ? Sanctum::actingAs($course->tutor) : $this->actingAs($course->tutor);
        $url = $api ? '/api/v1/learning-studio/courses/'.$course->id : route('auth.learning.studio.courses.update', $course);
        $files = [];
        foreach ([UploadedFile::fake()->image('image.png'), UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('clip.mp4', 10, 'video/mp4')] as $file) {
            $response = $this->postJson($url.'/uploads', ['purpose' => 'lesson_attachment', 'file' => $file])->assertOk();
            Storage::disk(UploadStorage::disk())->assertExists($response->json('path'));
            $files[] = $response->json('url');
        }
        $video = $this->postJson($url.'/uploads', ['purpose' => 'lesson_video', 'file' => UploadedFile::fake()->create('main.mp4', 10, 'video/mp4')])->assertOk()->json('url');
        $data = ['title' => 'Files lesson', 'type' => 'video', 'learning_course_section_id' => $section->id, 'video_url' => $video, 'attachments_text' => implode("\n", $files)];
        $lesson = $this->postJson($url.'/lessons', $data)->assertCreated()->assertJsonPath('data.video_url', $video)->assertJsonCount(3, 'data.attachments')->json('data.id');
        $this->putJson($url.'/lessons/'.$lesson, [...$data, 'title' => 'Updated files lesson', 'attachments_text' => implode("\n", [...$files, 'https://example.test/existing.pdf'])])->assertOk()->assertJsonCount(4, 'data.attachments')->assertJsonPath('data.attachments.0.url', $files[0]);
    }

    public function test_saved_video_url_rechecks_course_membership_after_access_is_revoked(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        config(['filesystems.uploads_disk' => 'public']);
        [$course, $section] = $this->course();
        $course->update(['status' => 'published', 'is_public' => true, 'published_at' => now()]);
        $student = User::factory()->create();
        $enrollment = $course->enrollments()->create([
            'user_id' => $student->id, 'status' => 'active', 'started_at' => now(),
        ]);
        Sanctum::actingAs($course->tutor);
        $base = '/api/v1/learning-studio/courses/'.$course->id;
        $upload = $this->postJson($base.'/uploads', [
            'purpose' => 'lesson_video', 'file' => UploadedFile::fake()->create('course.mp4', 10, 'video/mp4'),
        ])->assertOk()->json();
        $url = $upload['url'];
        Storage::disk('local')->assertExists($upload['path']);
        Storage::disk('public')->assertMissing($upload['path']);
        $this->get($url)->assertOk();
        Sanctum::actingAs($student);
        $this->getJson($url)->assertForbidden();
        $lesson = $section->lessons()->create([
            'learning_course_id' => $course->id, 'title' => 'Video', 'video_url' => $url,
            'type' => 'video', 'unlock_after_days' => 1,
        ]);
        $this->getJson($url)->assertForbidden();
        $lesson->update(['unlock_after_days' => 0]);
        $headers = $this->get($url)->assertOk()->headers;
        $this->assertStringContainsString('no-store', $headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $headers->get('Cache-Control'));
        Sanctum::actingAs(User::factory()->create());
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($course->tutor);
        $this->putJson($base.'/enrollments/'.$enrollment->id.'/revoke')->assertOk();
        Sanctum::actingAs($student);
        $this->getJson($url)->assertForbidden();
        $this->getJson('/api/v1/learning/courses/'.$course->id)->assertOk()
            ->assertJsonPath('data.sections.0.lessons.0.video_url', null);
        $lesson->update(['is_preview' => true]);
        $this->get($url)->assertOk();
        $course->update(['published_at' => now()->addDay()]);
        $this->getJson($url)->assertNotFound();
    }

    public function test_video_access_distinguishes_public_preview_from_pending_guardian_consent(): void
    {
        Storage::fake('local');
        [$course, $section] = $this->course();
        $course->update(['status' => 'published', 'is_public' => true]);
        $url = route('api.v1.learning.courses.video', [$course, 'preview.mp4']);
        Storage::disk('local')->put('learning/courses/'.$course->id.'/lesson_video/preview.mp4', 'test');
        $lesson = $section->lessons()->create([
            'learning_course_id' => $course->id, 'title' => 'Video', 'video_url' => $url, 'type' => 'video',
        ]);
        $this->getJson($url)->assertForbidden();
        $lesson->update(['is_preview' => true]);
        $this->get($url)->assertOk();
        $lesson->update(['is_preview' => false]);
        $minor = User::factory()->create(['birth_date' => now()->subYears(14), 'guardian_consent_at' => null]);
        $course->enrollments()->create(['user_id' => $minor->id, 'status' => 'active', 'started_at' => now()]);
        Sanctum::actingAs($minor);
        $this->getJson($url)->assertForbidden();
        $minor->forceFill(['guardian_consent_at' => now()])->save();
        $this->get($url)->assertOk();
        $minor->forceFill(['guardian_consent_revoked_at' => now()])->save();
        $this->getJson($url)->assertForbidden();
    }

    public function test_upload_requires_course_ownership_and_supported_types(): void
    {
        Storage::fake(UploadStorage::disk());
        [$course] = $this->course();
        $url = '/api/v1/learning-studio/courses/'.$course->id.'/uploads';
        $this->postJson($url)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson($url, ['purpose' => 'lesson_attachment', 'file' => UploadedFile::fake()->image('image.png')])->assertForbidden();
        Sanctum::actingAs($course->tutor);
        $this->postJson($url, ['purpose' => 'lesson_video', 'file' => UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson($url, ['purpose' => 'lesson_attachment', 'file' => UploadedFile::fake()->create('run.php', 10, 'application/x-httpd-php')])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson($url, ['purpose' => 'lesson_attachment', 'file' => UploadedFile::fake()->create('huge.pdf', 512001, 'application/pdf')])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    #[DataProvider('platforms')]
    public function test_assessment_images_require_ownership_and_image_content(bool $api): void
    {
        Storage::fake(UploadStorage::disk());
        [$course] = $this->course();
        $url = $api ? '/api/v1/learning-studio/courses/'.$course->id.'/uploads' : route('auth.learning.studio.uploads.store', $course);
        $api ? Sanctum::actingAs(User::factory()->create()) : $this->actingAs(User::factory()->create());
        $this->postJson($url, ['purpose' => 'assessment_image', 'file' => UploadedFile::fake()->image('q.png')])->assertForbidden();
        $api ? Sanctum::actingAs($course->tutor) : $this->actingAs($course->tutor);
        $response = $this->postJson($url, ['purpose' => 'assessment_image', 'file' => UploadedFile::fake()->image('q.png')])->assertOk();
        Storage::disk(UploadStorage::disk())->assertExists($response->json('path'));
        $this->postJson($url, ['purpose' => 'assessment_image', 'file' => UploadedFile::fake()->create('q.pdf', 10, 'application/pdf')])->assertUnprocessable();
    }

    private function course(): array
    {
        $course = LearningCourse::create(['user_id' => User::factory()->create()->id, 'title' => 'File course', 'category' => 'training', 'level' => 'beginner']);

        return [$course, $course->sections()->create(['title' => 'Start', 'position' => 1])];
    }
}
