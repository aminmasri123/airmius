<?php

use App\Mail\PublicGuestConfirmation;
use App\Models\Friendship;
use App\Models\LearningCourse;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Notifications\MyCustomResetPassword;
use App\Notifications\TwoFactorChangeCodeRequested;
use App\Notifications\TwoFactorLoginCodeRequested;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Carbon;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\MailFake;

if (! app()->environment('browser-qa') || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath($state.'/airmius.sqlite')
    || ! Mail::getFacadeRoot() instanceof MailFake) {
    throw new RuntimeException('Identity tests require the local SQLite fixture and a fake mailer.');
}

if (PHP_SAPI === 'cli-server' && ($_SERVER['HTTP_X_AIRMIUS_QA_IDENTITY'] ?? '') === 'local') {
    // Multiple requests need the same rate-limit store and distinct sessions.
    config([
        'cache.default' => 'file',
        'cache.stores.file.path' => $state.'/storage/framework/cache/identity',
        'cache.stores.file.lock_path' => $state.'/storage/framework/cache/identity',
        'session.driver' => 'database',
        'session.lottery' => [0, 100],
        'filesystems.disks.public.root' => $state.'/public/storage',
        'filesystems.private_uploads_disk' => 'local',
        'filesystems.disks.local.root' => $state.'/storage/app/private',
    ]);
    $offset = (int) ($_SERVER['HTTP_X_AIRMIUS_QA_ELAPSED'] ?? 0);
    if (in_array($offset, [181, 601, 3700, 14400], true)) {
        Carbon::setTestNow(now()->addSeconds($offset));
    }
    Notification::fake();
    app()->terminating(function () use ($state) {
        $capture = static function (string $email, string $kind, string $value) use ($state) {
            if (preg_match('/\Aqa-identity-[a-z]+-[a-f0-9]{12}@airmius\.test\z/', $email)) {
                file_put_contents($state.'/'.hash('sha256', $email).'.'.$kind.'.identity', $value, LOCK_EX);
            }
        };
        foreach (Mail::sent(PublicGuestConfirmation::class) as $mail) {
            $capture($mail->to[0]['address'] ?? '', 'guest', $mail->code);
        }
        foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $notifications) {
            foreach ($notifications[AccountSecurityNotice::class] ?? [] as $item) {
                if ($url = $item['notification']->verificationUrl) {
                    $capture($item['notifiable']->routes['mail'] ?? '', 'address', $url);
                }
            }
        }
        foreach (Notification::sentNotifications()[User::class] ?? [] as $notifications) {
            foreach ($notifications as $items) {
                foreach ($items as $item) {
                    $user = $item['notifiable'];
                    $notice = $item['notification'];
                    if ($notice instanceof VerifyEmailNotification || $notice instanceof MyCustomResetPassword) {
                        $capture($user->email, $notice instanceof VerifyEmailNotification ? 'verify' : 'reset', $notice->toMail($user)->actionUrl);
                    }
                    if ($notice instanceof TwoFactorChangeCodeRequested || $notice instanceof TwoFactorLoginCodeRequested) {
                        $capture($user->email, $notice instanceof TwoFactorChangeCodeRequested ? 'change' : 'login', $notice->code);
                    }
                }
            }
        }
    });

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-identity') {
    throw new RuntimeException('Unexpected identity fixture mode.');
}

$data = DB::transaction(function () {
    $id = bin2hex(random_bytes(6));
    $users = [];
    foreach (['owner', 'friend', 'other', 'locked', 'incomplete', 'security', 'session', 'reset', 'limit', 'profile', 'address', 'expiry'] as $label) {
        $user = User::factory()->create([
            'first_name' => 'Mara', 'last_name' => $label.' '.$id, 'name' => 'Mara '.$label.' '.$id,
            'email' => 'qa-identity-'.$label.'-'.$id.'@airmius.test',
            'birth_date' => $label === 'incomplete' ? null : '1992-03-04', 'country' => 'DE', 'gender' => 'not_specified',
            'bio' => 'Profiltext '.$label.' '.$id, 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole('player');
        if ($label === 'locked') {
            $user->forceFill(['account_status' => 'suspended', 'suspended_until' => now()->addDay()])->save();
        }
        $users[$label] = $user->id;
    }
    Friendship::create(['user_id' => $users['profile'], 'friend_id' => $users['friend']]);
    Friendship::create(['user_id' => $users['friend'], 'friend_id' => $users['profile']]);
    $course = LearningCourse::create([
        'user_id' => $users['owner'], 'title' => 'Kontowechsel '.$id, 'category' => 'training', 'language' => 'de',
        'level' => 'beginner', 'status' => 'published', 'is_public' => true, 'published_at' => now(),
        'is_free' => true, 'price_cents' => 0, 'currency' => 'EUR',
    ]);

    return [
        'id' => $id, 'users' => $users, 'course' => $course->id,
        'before' => today()->subYears(16)->addDay()->format('d.m.Y'),
        'on' => today()->subYears(16)->format('d.m.Y'),
        'after' => today()->subYears(16)->subDay()->format('d.m.Y'),
    ];
});
echo 'BROWSER_QA_IDENTITY='.json_encode($data, JSON_THROW_ON_ERROR).PHP_EOL;
