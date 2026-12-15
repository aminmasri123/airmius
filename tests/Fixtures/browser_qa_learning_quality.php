<?php

use App\Models\LearningCourse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-learning-quality' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated learning quality database is required.');
}

$fixture = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['tutor' => 'coach', 'participant' => 'player', 'reviewer' => 'super_admin'] as $label => $role) {
        $factory = $label === 'tutor' ? User::factory()->courseCreator() : User::factory();
        $accounts[$label] = $factory->create([
            'name' => 'QA '.$label, 'email' => 'qa-quality-'.$label.'-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01', 'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$label]->assignRole($role);
    }
    $reviewer = $accounts['reviewer'];
    app(EnableTwoFactorAuthentication::class)($reviewer);
    $reviewer->forceFill(['two_factor_confirmed_at' => now()])->save();
    $course = LearningCourse::create([
        'user_id' => $accounts['tutor']->id, 'title' => 'QA Lernen '.$suffix, 'category' => 'training',
        'description' => 'Schrittweise zum ersten Trainingsplan.',
        'level' => 'beginner', 'language' => 'de', 'status' => 'draft', 'is_public' => false,
        'is_free' => true, 'price_cents' => 0, 'currency' => 'EUR',
    ]);
    $section = $course->sections()->create(['title' => 'Mein Trainingsplan', 'position' => 1]);
    foreach (['Grundlagen', 'Aufbau'] as $position => $title) {
        $section->lessons()->create([
            'learning_course_id' => $course->id, 'title' => 'QA '.$title, 'position' => $position + 1,
            'content' => 'Inhalt '.$title.' '.$suffix, 'duration_minutes' => 10, 'unlock_after_days' => $position,
        ]);
    }

    return [
        'tutor' => $accounts['tutor']->email, 'participant' => $accounts['participant']->email,
        'reviewer' => $reviewer->email, 'recovery_code' => $reviewer->recoveryCodes()[0],
        'app_code' => $reviewer->recoveryCodes()[1], 'id' => $course->id, 'title' => $course->title,
        'suffix' => $suffix,
    ];
});
echo 'BROWSER_QA_LEARNING_QUALITY='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
