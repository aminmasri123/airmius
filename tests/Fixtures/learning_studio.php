<?php

use App\Models\LearningCourse;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated learning studio database is required.');
}

$studio = DB::transaction(function (): array {
    Setting::query()->firstOrCreate(['key' => 'billing_iban'], ['value' => 'DE00000000000000000000']);
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['tutor' => 'coach', 'participant' => 'player', 'reviewer' => 'super_admin'] as $label => $role) {
        $factory = $label === 'tutor' ? User::factory()->courseCreator() : User::factory();
        $accounts[$label] = $factory->create([
            'name' => 'QA '.$label, 'email' => 'qa-'.$label.'-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01', 'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$label]->assignRole($role);
    }
    $reviewer = $accounts['reviewer'];
    app(EnableTwoFactorAuthentication::class)($reviewer);
    $reviewer->forceFill(['two_factor_confirmed_at' => now()])->save();
    $tutor = $accounts['tutor'];
    $course = LearningCourse::create([
        'user_id' => $tutor->id, 'title' => 'QA Studio '.$suffix, 'category' => 'training',
        'level' => 'beginner', 'language' => 'de', 'status' => 'published', 'is_public' => true,
        'is_free' => false, 'price_cents' => 4900, 'currency' => 'EUR', 'published_at' => now(),
    ]);
    $section = $course->sections()->create(['title' => 'Aufwärmen', 'position' => 1]);
    $section->lessons()->create([
        'learning_course_id' => $course->id, 'title' => 'Warm-up', 'position' => 1, 'content' => 'Grundlagen der Bewegung',
    ]);
    $product = MarketplaceProduct::create([
        'user_id' => $tutor->id, 'learning_course_id' => $course->id, 'title' => $course->title,
        'category' => 'course', 'offer_type' => 'online_course', 'product_type' => 'digital',
        'is_shippable' => false, 'manages_stock' => false, 'price_cents' => 4900, 'currency' => 'EUR',
        'status' => 'published', 'moderation_status' => 'approved',
    ]);

    return [
        'tutor' => $tutor->email, 'participant' => $accounts['participant']->email,
        'reviewer' => $reviewer->email, 'recovery_code' => $reviewer->recoveryCodes()[0],
        'id' => $course->id, 'title' => $course->title, 'product' => $product->id,
    ];
});
echo 'BROWSER_QA_LEARNING_STUDIO='.json_encode($studio, JSON_THROW_ON_ERROR)."\n";
