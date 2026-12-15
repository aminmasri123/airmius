<?php

use App\Models\Challenge;
use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD') || ($argv[1] ?? null) !== 'seed-usability') {
    throw new RuntimeException('An isolated usability test database is required.');
}

$usability = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $result = ['suffix' => $suffix];
    foreach (['de' => 0, 'en' => 1, 'fr' => 49, 'ar' => 1] as $language => $count) {
        $account = User::factory()->create([
            'email' => "usability-$language-$suffix@airmius.test", 'name' => "QA $language $suffix",
            'first_name' => 'QA', 'last_name' => $language, 'country' => 'DE', 'birth_date' => '1990-01-01',
            'language' => $language, 'theme' => in_array($language, ['ar', 'en'], true) ? 'dark' : 'air',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $account->assignRole($language === 'de' ? 'club_admin' : 'player');
        $result[$language] = $account->email;
        if ($language === 'de') {
            $result['club'] = Club::factory()->create([
                'owner_id' => $account->id, 'country' => 'DE', 'name' => 'Leichtathletikgemeinschaft '.$suffix,
            ])->name;
        }

        for ($i = 1; $i <= $count; $i++) {
            Challenge::create([
                'creator_id' => $account->id, 'visibility' => 'invite_only', 'status' => 'draft',
                'title' => "QA $suffix #$i", 'metric' => 'distance_meters', 'target_value' => 1250,
                'unit' => 'm', 'frequency' => 'once', 'verification' => 'manual',
                'starts_on' => today(), 'ends_on' => today()->addWeek(),
            ]);
        }
    }

    return $result;
});

echo 'BROWSER_QA_USABILITY='.json_encode($usability, JSON_THROW_ON_ERROR)."\n";
