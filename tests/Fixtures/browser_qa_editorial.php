<?php

use App\Models\GamificationRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$state = getenv('AIRMIUS_BROWSER_QA_DIR');
if (! app()->environment('browser-qa') || DB::connection()->getDriverName() !== 'sqlite'
    || ! $state || ! is_file($state.'/airmius.sqlite')
    || realpath(DB::connection()->getDatabaseName()) !== realpath($state.'/airmius.sqlite')
    || ! Mail::getFacadeRoot() instanceof MailFake) {
    throw new RuntimeException('An isolated editorial database and simulated mail are required.');
}

if (PHP_SAPI === 'cli-server') {
    // Serve only the image paths the local editor generates. No public symlink is needed.
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (($_SERVER['HTTP_X_AIRMIUS_QA_EDITORIAL'] ?? '') === 'local' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        && is_string($path) && preg_match('~^/storage/((?:blog/(?:content|covers)|(?:marketplace|login)/visuals)/[a-zA-Z0-9-]{32,64}\.(?:png|webp|jpe?g))$~D', $path, $match)) {
        $base = realpath($state.'/storage/app/public');
        $file = $base ? realpath($base.'/'.$match[1]) : false;
        if ($file && str_starts_with($file, $base.DIRECTORY_SEPARATOR) && is_file($file)
            && in_array($mime = mime_content_type($file), ['image/png', 'image/jpeg', 'image/webp'], true)) {
            header('Content-Type: '.$mime);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            readfile($file);
            exit;
        }
    }

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-editorial') {
    throw new RuntimeException('Expected the editorial seed command.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(5));
    $accounts = [];
    $codes = [];
    foreach (['publisher' => 'super_admin', 'editor' => 'redaktor', 'player' => 'player'] as $label => $role) {
        $user = User::factory()->create([
            'first_name' => 'Alex', 'last_name' => $label.' '.$id, 'name' => 'Alex '.$label.' '.$id,
            'email' => 'qa-editorial-'.$label.'-'.$id.'@airmius.test',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            'birth_date' => '1990-05-04', 'language' => 'de',
            'account_status' => 'active', 'profile_visibility' => 'private',
        ]);
        $user->assignRole($role);
        if ($label === 'publisher') {
            app(EnableTwoFactorAuthentication::class)($user);
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            $codes[$label] = $user->recoveryCodes();
        }
        $accounts[$label] = $user->id;
    }
    $rule = GamificationRule::create([
        'key' => 'qa_editorial_'.$id, 'actor_type' => 'sportler', 'category' => 'QA Redaktion',
        'label' => 'Testregel '.$id, 'xp_amount' => 3, 'daily_limit' => 2, 'trust_delta' => 1,
        'is_penalty' => false, 'is_active' => true,
    ])->id;

    return compact('id', 'accounts', 'codes', 'rule');
});

echo 'BROWSER_QA_EDITORIAL='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
