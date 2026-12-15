<?php

use App\Models\Post;
use App\Models\User;
use App\Notifications\AccountDeletionCodeRequested;
use App\Notifications\AccountDeletionCompleted;
use App\Notifications\UserDataErasureCodeRequested;
use App\Notifications\UserDataErasureCompleted;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\MailFake;

$state = getenv('AIRMIUS_BROWSER_QA_DIR');
if (! app()->environment('browser-qa') || DB::connection()->getDriverName() !== 'sqlite'
    || ! $state || ! is_file($state.'/airmius.sqlite')
    || realpath(DB::connection()->getDatabaseName()) !== realpath($state.'/airmius.sqlite')
    || ! Mail::getFacadeRoot() instanceof MailFake) {
    throw new RuntimeException('An isolated account erasure database and simulated mail are required.');
}

if (PHP_SAPI === 'cli-server' && ($_SERVER['HTTP_X_AIRMIUS_QA_ACCOUNT_ERASURE'] ?? '') === 'local') {
    config([
        'cache.default' => 'file',
        'cache.stores.file.path' => $state.'/storage/framework/cache/erasure',
        'cache.stores.file.lock_path' => $state.'/storage/framework/cache/erasure',
        'session.driver' => 'database',
        'session.lottery' => [0, 100],
        'filesystems.disks.public.root' => $state.'/public/storage',
        'filesystems.private_uploads_disk' => 'local',
        'filesystems.disks.local.root' => $state.'/storage/app/private',
        'airmius_backup.deletion_ledger_enabled' => false,
    ]);
    Notification::fake();
    app()->terminating(function () use ($state) {
        foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $notifications) {
            foreach ([
                AccountDeletionCodeRequested::class => 'delete',
                AccountDeletionCompleted::class => 'deleted',
                UserDataErasureCodeRequested::class => 'erase',
                UserDataErasureCompleted::class => 'erased',
            ] as $type => $kind) {
                foreach ($notifications[$type] ?? [] as $item) {
                    $email = $item['notifiable']->routes['mail'] ?? '';
                    if (preg_match('/\Aqa-erasure-(partial|full|control|child)-[a-f0-9]{12}@airmius\.test\z/', $email)) {
                        file_put_contents($state.'/'.hash('sha256', $email).'.'.$kind.'.erasure', $item['notification']->code ?? 'done', LOCK_EX);
                    }
                }
            }
        }
    });

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-account-erasure') {
    throw new RuntimeException('Expected an account erasure test seed.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(6));
    $accounts = $tokens = $posts = $codes = [];
    foreach (['partial', 'full', 'control', 'notice', 'admin', 'child'] as $label) {
        $user = User::factory()->create([
            'first_name' => 'Luca', 'last_name' => 'Test '.$id, 'name' => 'Luca Test '.$id,
            'email' => 'qa-erasure-'.$label.'-'.$id.'@airmius.test',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            'birth_date' => '1990-05-04', 'language' => 'de', 'city' => 'Bonn',
            'account_status' => 'active', 'profile_visibility' => 'private',
        ]);
        if ($label === 'child') {
            $user->forceFill([
                'birth_date' => today()->subYears(13),
                'guardian_email' => 'qa-erasure-control-'.$id.'@airmius.test',
                'guardian_user_id' => $accounts['control'],
                'guardian_consent_at' => now(),
            ])->save();
        }
        $user->assignRole(match ($label) {
            'admin' => 'super_admin',
            'child' => 'minor_player',
            default => 'player',
        });
        if ($label === 'admin') {
            app(EnableTwoFactorAuthentication::class)($user);
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            $codes[$label] = $user->recoveryCodes();
        } else {
            $tokens[$label] = $user->createToken('qa-erasure-'.$id)->plainTextToken;
        }
        if ($label === 'notice') {
            $user->forceFill(['created_at' => now()->subMonths(17), 'last_login_at' => now()->subMonths(14),
                'last_seen_at' => now()->subMonths(14)])->save();
        }
        if (in_array($label, ['partial', 'control'], true)) {
            $posts[$label] = Post::factory()->create([
                'user_id' => $user->id, 'content' => 'Nur Test '.$label.' '.$id, 'image' => null,
            ])->id;
        }
        $accounts[$label] = $user->id;
    }

    return compact('id', 'accounts', 'codes', 'posts', 'tokens');
});

echo 'BROWSER_QA_ACCOUNT_ERASURE='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
