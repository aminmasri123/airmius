<?php

use App\Models\Club;
use App\Models\ClubSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\GuardianAccessCodeRequested;
use App\Notifications\GuardianConsentRequested;
use App\Notifications\VerifyEmailNotification;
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
    throw new RuntimeException('An isolated parent-path database and simulated mail are required.');
}

if (PHP_SAPI === 'cli-server' && ($_SERVER['HTTP_X_AIRMIUS_QA_PARENT_PATH'] ?? '') === 'local') {
    Notification::fake();
    app()->terminating(function () use ($state) {
        $capture = static function (string $email, string $kind, string $value) use ($state) {
            if (preg_match('/\Aqa-family-(parent|child)-[a-f0-9]{12}@airmius\.test\z/', $email)) {
                file_put_contents($state.'/'.hash('sha256', $email).'.'.$kind.'.parent-path', $value, LOCK_EX);
            }
        };
        foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $notifications) {
            foreach ($notifications[GuardianAccessCodeRequested::class] ?? [] as $item) {
                $capture($item['notifiable']->routes['mail'] ?? '', 'code', $item['notification']->code);
            }
            foreach ($notifications[GuardianConsentRequested::class] ?? [] as $item) {
                $message = $item['notification']->toMail($item['notifiable']);
                $capture($item['notifiable']->routes['mail'] ?? '', 'review', $message->viewData['reviewUrl']);
            }
        }
        foreach (Notification::sentNotifications()[User::class] ?? [] as $notifications) {
            foreach ($notifications[VerifyEmailNotification::class] ?? [] as $item) {
                $capture($item['notifiable']->email, 'verify', $item['notification']->toMail($item['notifiable'])->actionUrl);
            }
        }
    });

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-parent-path') {
    throw new RuntimeException('Expected the parent path seed command.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(6));
    $owner = User::factory()->create([
        'first_name' => 'Lou', 'last_name' => 'Leitung', 'name' => 'Lou Leitung',
        'email' => 'qa-family-owner-'.$id.'@airmius.test', 'birth_date' => '1985-01-01',
        'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $owner->assignRole('club_admin');
    $clubs = [];
    foreach (['A', 'B'] as $label) {
        $club = Club::create(['name' => 'Laufgruppe '.$label.' '.$id, 'owner_id' => $owner->id, 'verification_status' => 'verified']);
        $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $club->forceFill([
            'membership_requests_enabled' => true,
            'membership_payment_methods' => ['cash'],
            'membership_application_documents' => [[
                'id' => 'privacy-doc', 'type' => 'privacy', 'title' => 'Datenschutz im Testverein',
                'url' => url('/datenschutz'), 'is_visible' => true, 'is_required' => true,
            ]],
        ])->save();
        ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => SubscriptionPlan::where('slug', 'starter')->firstOrFail()->id, 'status' => 'active',
        ]);
        $clubs[$label] = ['id' => $club->id, 'name' => $club->name];
    }

    return compact('id', 'clubs');
});

echo 'BROWSER_QA_PARENT_PATH='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
