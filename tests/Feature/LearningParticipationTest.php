<?php

namespace Tests\Feature;

use App\Models\CommerceOrder;
use App\Models\LearningCertificate;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\LearningLessonProgress;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LearningParticipationTest extends TestCase
{
    use RefreshDatabase;

    public static function platforms(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('platforms')]
    public function test_hide_leave_and_resume_preserve_progress_and_paid_access(bool $api): void
    {
        [$user,$course,$enrollment,$lesson] = $this->fixture();
        $order = CommerceOrder::create(['user_id' => $user->id, 'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'amount_cents' => 1000, 'currency' => 'EUR', 'status' => 'completed']);
        LearningCertificate::create(['learning_course_id' => $course->id, 'learning_enrollment_id' => $enrollment->id, 'user_id' => $user->id, 'code' => 'KEEP-PARTICIPATION', 'issued_at' => now()]);
        $api ? Sanctum::actingAs($user) : $this->actingAs($user);
        $url = $this->url($api, $enrollment);
        $this->putJson($url, ['action' => 'hide'])->assertSuccessful();
        $this->assertNotNull($enrollment->fresh()->hidden_at);
        $this->assertSame('active', $enrollment->fresh()->status);
        if ($api) {
            $this->getJson('/api/v1/learning/courses/'.$course->id)->assertOk()->assertJsonPath('data.can_use_learning_room', true);
        }
        $this->putJson($url, ['action' => 'show'])->assertSuccessful();
        $this->assertNull($enrollment->fresh()->hidden_at);
        $this->putJson($url, ['action' => 'leave'])->assertSuccessful();
        $this->putJson($url, ['action' => 'leave'])->assertSuccessful();
        $this->assertSame('left', $enrollment->fresh()->status);
        $this->assertNotNull($enrollment->fresh()->left_at);
        if ($api) {
            $this->getJson('/api/v1/learning/courses/'.$course->id)->assertOk()->assertJsonPath('data.can_use_learning_room', false)->assertJsonPath('data.course.can_resume', true)->assertJsonPath('data.course.enrollment_id', $enrollment->id);
            $this->putJson('/api/v1/learning/courses/'.$course->id.'/lessons/'.$lesson->id.'/complete')->assertForbidden();
        }
        $this->putJson($url, ['action' => 'resume'])->assertSuccessful();
        $this->putJson($url, ['action' => 'resume'])->assertSuccessful();
        $this->assertSame('active', $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->left_at);
        $this->assertSame(42, $enrollment->fresh()->progress_percent);
        $this->assertDatabaseHas('learning_lesson_progress', ['learning_enrollment_id' => $enrollment->id, 'watch_seconds' => 123, 'completed' => true]);
        $this->assertDatabaseHas('learning_certificates', ['code' => 'KEEP-PARTICIPATION']);
        $this->assertSame(1, CommerceOrder::where('user_id', $user->id)->count());
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(1, LearningEnrollment::where('user_id', $user->id)->count());
    }

    #[DataProvider('platforms')]
    public function test_only_owner_can_manage_participation_and_revoked_access_cannot_resume(bool $api): void
    {
        [$user,$course,$enrollment] = $this->fixture();
        $stranger = User::factory()->create();
        $api ? Sanctum::actingAs($stranger) : $this->actingAs($stranger);
        foreach (['leave', 'hide', 'show', 'resume'] as $action) {
            $this->putJson($this->url($api, $enrollment), ['action' => $action])->assertForbidden();
        }
        $this->assertSame('active', $enrollment->fresh()->status);
        $this->assertNull($enrollment->fresh()->hidden_at);
        $api ? Sanctum::actingAs($user) : $this->actingAs($user);
        $this->putJson($this->url($api, $enrollment), ['action' => 'invalid'])->assertUnprocessable();
        $course->update(['is_free' => true, 'price_cents' => 0]);
        $enrollUrl = $api ? '/api/v1/learning/courses/'.$course->id.'/enroll' : route('auth.learning.courses.enroll', $course);
        foreach (['cancelled', 'revoked', 'refunded'] as $status) {
            $enrollment->update(['status' => $status]);
            $this->putJson($this->url($api, $enrollment), ['action' => 'resume'])->assertForbidden();
            $this->postJson($enrollUrl)->assertForbidden();
            if ($api) {
                $this->getJson('/api/v1/learning/courses/'.$course->id)->assertOk()
                    ->assertJsonPath('data.course.access_revoked', true)
                    ->assertJsonPath('data.can_use_learning_room', false);
            }
            $this->assertSame($status, $enrollment->fresh()->status);
        }
    }

    #[DataProvider('platforms')]
    public function test_free_reenrollment_waits_for_publication_and_restores_visibility(bool $api): void
    {
        [$user, $course, $enrollment] = $this->fixture();
        $api ? Sanctum::actingAs($user) : $this->actingAs($user);
        $course->update(['is_free' => true, 'price_cents' => 0, 'published_at' => now()->addDay()]);
        $enrollment->update(['status' => 'left', 'left_at' => now(), 'hidden_at' => now()]);
        $url = $api ? '/api/v1/learning/courses/'.$course->id.'/enroll' : route('auth.learning.courses.enroll', $course);
        $this->postJson($url)->assertNotFound();
        $this->assertSame('left', $enrollment->fresh()->status);

        $course->update(['published_at' => now()->subMinute()]);
        $response = $this->postJson($url);
        $api ? $response->assertSuccessful() : $response->assertRedirect();
        $enrollment->refresh();
        $this->assertSame('active', $enrollment->status);
        $this->assertNull($enrollment->left_at);
        $this->assertNull($enrollment->hidden_at);
        $this->assertSame(42, $enrollment->progress_percent);
    }

    public function test_resume_checks_capacity_and_course_visibility(): void
    {
        [$user,$course,$enrollment] = $this->fixture();
        Sanctum::actingAs($user);
        $enrollment->update(['status' => 'left']);
        $course->update(['capacity' => 1]);
        LearningEnrollment::create(['learning_course_id' => $course->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
        $this->putJson($this->url(true, $enrollment), ['action' => 'resume'])->assertUnprocessable();
        $this->assertSame('left', $enrollment->fresh()->status);
        $course->update(['capacity' => null, 'status' => 'archived']);
        $this->putJson($this->url(true, $enrollment), ['action' => 'resume'])->assertForbidden();
    }

    #[DataProvider('platforms')]
    public function test_private_lesson_notes_are_visible_only_to_their_author_in_an_accessible_room(bool $api): void
    {
        [$user, $course, $enrollment, $lesson] = $this->fixture();
        $second = User::factory()->create();
        LearningEnrollment::create(['learning_course_id' => $course->id, 'user_id' => $second->id, 'status' => 'active']);
        $lesson->notes()->create(['user_id' => $second->id, 'body' => 'Other personal note']);
        $lesson->notes()->create(['user_id' => $user->id, 'body' => 'First personal note']);
        $lesson->comments()->create(['user_id' => $second->id, 'body' => 'Question for everyone', 'visibility' => 'course']);
        $detail = '/api/v1/learning/courses/'.$course->id;
        $room = route('guest.learning.courses.show', $course);
        $open = function (User $reader) use ($api, $detail, $room) {
            if ($api) {
                Sanctum::actingAs($reader);

                return $this->getJson($detail)->assertOk()->json('data.sections.0.lessons.0');
            }

            return $this->actingAs($reader)->get($room)->assertOk()->inertiaProps('course.sections.0.lessons.0');
        };
        $api ? Sanctum::actingAs($user) : $this->actingAs($user);
        $path = $api ? $detail.'/lessons/'.$lesson->id.'/notes' : route('auth.learning.lessons.notes.store', [$course, $lesson]);
        $result = $this->postJson($path, ['body' => 'Second personal note']);
        $api ? $result->assertCreated() : $result->assertRedirect();
        $noteNotification = Notification::query()
            ->where('user_id', $course->user_id)
            ->where('type', 'learning.note.created')
            ->latest('id')
            ->first();
        $this->assertNotNull($noteNotification);
        $this->assertStringNotContainsString('Second personal note', json_encode($noteNotification->data) ?: '');
        foreach ([[$user, ['Second personal note', 'First personal note']], [$second, ['Other personal note']], [$course->tutor, []]] as [$reader, $expected]) {
            $view = $open($reader);
            $this->assertSame($expected, array_column($view['notes'], 'body'));
            $this->assertSame(['Question for everyone'], array_column($view['comments'], 'body'));
        }

        $lesson->update(['unlock_after_days' => 10]);
        $locked = $open($user);
        $this->assertTrue($locked['locked']);
        $this->assertEmpty($locked['notes'] ?? []);
        $this->assertEmpty($locked['comments'] ?? []);
        $this->postJson($path, ['body' => 'Not open'])->assertForbidden();

        $lesson->update(['is_preview' => true, 'unlock_after_days' => 0]);
        $enrollment->update(['status' => 'revoked']);
        $preview = $open($user);
        $this->assertSame('Retained content', $preview['content']);
        $this->assertEmpty($preview['notes'] ?? []);
        $this->assertEmpty($preview['comments'] ?? []);
        $this->postJson($path, ['body' => 'Not enrolled'])->assertForbidden();
        $this->assertSame(3, $lesson->notes()->count());
    }

    private function url(bool $api, LearningEnrollment $e): string
    {
        return $api ? '/api/v1/learning/enrollments/'.$e->id.'/participation' : route('auth.learning.enrollments.participation', $e);
    }

    private function fixture(): array
    {
        $user = User::factory()->create();
        $course = LearningCourse::create(['user_id' => User::factory()->create()->id, 'title' => 'Paid retained course', 'category' => 'training', 'level' => 'beginner', 'status' => 'published', 'is_public' => true, 'is_free' => false, 'price_cents' => 1000]);
        $section = $course->sections()->create(['title' => 'Start']);
        $lesson = $section->lessons()->create(['learning_course_id' => $course->id, 'title' => 'Lesson', 'content' => 'Retained content']);
        $enrollment = LearningEnrollment::create(['user_id' => $user->id, 'learning_course_id' => $course->id, 'status' => 'active', 'progress_percent' => 42, 'started_at' => now()->subDays(4)]);
        LearningLessonProgress::create(['user_id' => $user->id, 'learning_enrollment_id' => $enrollment->id, 'learning_lesson_id' => $lesson->id, 'watch_seconds' => 123, 'completed' => true]);

        return [$user, $course, $enrollment, $lesson];
    }
}
