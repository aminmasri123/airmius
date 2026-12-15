<?php

use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-learning-unlock' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated learning unlock database is required.');
}

$fixture = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['early', 'late'] as $label) {
        $accounts[$label] = User::factory()->create([
            'name' => 'QA '.$label, 'email' => 'qa-unlock-'.$label.'-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01', 'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$label]->assignRole('player');
    }
    $tutor = User::factory()->courseCreator()->create(['email' => 'qa-unlock-coach-'.$suffix.'@airmius.test']);
    $course = LearningCourse::create([
        'user_id' => $tutor->id, 'title' => 'QA Freigabe '.$suffix, 'category' => 'training',
        'description' => 'Schrittweise zum ersten Trainingsplan.',
        'level' => 'beginner', 'language' => 'de', 'status' => 'published', 'is_public' => true,
        'quality_status' => 'approved', 'published_at' => now()->subDays(2),
        'is_free' => true, 'price_cents' => 0, 'currency' => 'EUR',
    ]);
    $section = $course->sections()->create(['title' => 'Mein Trainingsplan', 'position' => 1]);
    foreach (['Grundlagen', 'Aufbau'] as $position => $title) {
        $section->lessons()->create([
            'learning_course_id' => $course->id, 'title' => 'QA '.$title, 'position' => $position + 1,
            'content' => 'Inhalt '.$title.' '.$suffix, 'duration_minutes' => 10, 'unlock_after_days' => $position,
        ]);
    }

    // Real time advances across the first deadline. Only the fixture enrollment dates differ.
    $start = now()->startOfSecond();
    foreach ($accounts as $label => $account) {
        LearningEnrollment::create([
            'learning_course_id' => $course->id, 'user_id' => $account->id, 'status' => 'active',
            'started_at' => $label === 'early' ? $start->copy()->subDay()->addSeconds(75) : $start,
        ]);
    }

    return [
        'id' => $course->id, 'title' => $course->title, 'suffix' => $suffix,
        'early' => $accounts['early']->email, 'late' => $accounts['late']->email,
        'available' => $start->copy()->addSeconds(75)->toIso8601String(),
    ];
});
echo 'BROWSER_QA_LEARNING_UNLOCK='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
