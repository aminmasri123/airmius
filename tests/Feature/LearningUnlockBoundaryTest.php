<?php

namespace Tests\Feature;

use App\Models\LearningCertificate;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LearningUnlockBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_unlock_is_inclusive_and_specific_to_the_enrollment_across_web_and_api(): void
    {
        Mail::fake();
        [$coach, $early, $late] = User::factory()->count(3)->create();
        $deadline = now()->startOfSecond();
        $this->travelTo($deadline->copy()->subSecond());
        $course = LearningCourse::create([
            'user_id' => $coach->id, 'title' => 'QA Freigabe', 'category' => 'training', 'level' => 'beginner',
            'status' => 'published', 'is_public' => true, 'is_free' => true, 'published_at' => now()->subDays(2),
        ]);
        $section = $course->sections()->create(['title' => 'Start', 'position' => 1]);
        $lessons = [];
        foreach ([0, 1] as $days) {
            $lessons[] = $section->lessons()->create([
                'learning_course_id' => $course->id, 'title' => 'Tag '.($days + 1), 'position' => $days + 1,
                'unlock_after_days' => $days, 'duration_minutes' => 5, 'content' => 'QA_LESSON_'.$days,
            ]);
        }
        $web = route('guest.learning.courses.show', $course);
        $api = '/api/v1/learning/courses/'.$course->id;
        $next = '/lessons/'.$lessons[1]->id;
        foreach ([$early, $late] as $offset => $learner) {
            $start = $deadline->copy()->subDay()->addHours($offset);
            LearningEnrollment::create([
                'learning_course_id' => $course->id, 'user_id' => $learner->id, 'status' => 'active', 'started_at' => $start,
            ]);
            $this->actingAs($learner)->putJson(route('auth.learning.lessons.complete', [$course, $lessons[0]]))->assertOk();
            $this->get($web)->assertOk()->assertDontSee('QA_LESSON_1');
            $this->getJson($api)->assertOk()->assertJsonPath('data.enrollment.progress_percent', 50)
                ->assertJsonPath('data.sections.0.lessons.1.locked', true)
                ->assertJsonPath('data.sections.0.lessons.1.available_at', $deadline->copy()->addHours($offset)->toIso8601String())
                ->assertJsonPath('data.sections.0.lessons.1.content', null);
            foreach ([$api, '/learning/courses/'.$course->id] as $path) {
                $this->putJson($path.$next.'/complete')->assertForbidden();
                $this->putJson($path.$next.'/progress', ['watch_seconds' => 300])->assertForbidden();
            }
        }

        $this->artisan('airmius:send-learning-drip-notifications')->assertSuccessful();
        $this->assertSame(0, Notification::where('type', 'learning.drip.unlocked')->count());
        $this->travelTo($deadline);
        $this->actingAs($early)->get($web)->assertOk()->assertSee('QA_LESSON_1');
        $this->getJson($api)->assertOk()->assertJsonPath('data.sections.0.lessons.1.locked', false)
            ->assertJsonPath('data.sections.0.lessons.1.content', 'QA_LESSON_1');
        $this->getJson('/api/v1/learning')->assertJsonPath('data.enrollments.0.next_lesson.id', $lessons[1]->id);
        $this->artisan('airmius:send-learning-drip-notifications')->assertSuccessful();
        $this->artisan('airmius:send-learning-drip-notifications')->assertSuccessful();
        $this->assertSame($early->id, Notification::where('type', 'learning.drip.unlocked')->sole()->user_id);
        $this->putJson($api.$next.'/complete')->assertOk();
        $this->putJson(route('auth.learning.lessons.complete', [$course, $lessons[1]]))->assertOk();
        $this->getJson($api)->assertOk()->assertJsonPath('data.enrollment.progress_percent', 100);
        $this->assertSame($early->id, LearningCertificate::sole()->user_id);
        $this->actingAs($late)->get($web)->assertOk()->assertDontSee('QA_LESSON_1');
        $this->putJson($api.$next.'/complete')->assertForbidden();
        $this->getJson($api)->assertOk()->assertJsonPath('data.enrollment.progress_percent', 50)
            ->assertJsonPath('data.sections.0.lessons.1.content', null);
    }
}
