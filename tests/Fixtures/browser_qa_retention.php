<?php

use App\Models\Club;
use App\Models\ClubFinanceEntry;
use App\Models\ClubGovernanceAssignment;
use App\Models\ClubGovernanceBody;
use App\Models\User;
use App\Notifications\ClubDeletionCodeRequested;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
if (! app()->environment('browser-qa') || config('mail.default') !== 'array'
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.(basename($stateDir) === 'browser-qa' ? 'airmius.sqlite' : 'retention.sqlite')) {
    throw new RuntimeException('An isolated club deletion fixture is required.');
}

if (PHP_SAPI === 'cli-server') {
    // Preserve the real hashed challenge between HTTP requests in this test's SQLite database.
    config(['cache.stores.database.connection' => 'sqlite']);
    app('cache')->setDefaultDriver('database');
    Event::listen(NotificationSending::class, static function (NotificationSending $event): void {
        if ($event->notification instanceof ClubDeletionCodeRequested
            && $event->channel === 'mail'
            && preg_match('/^qa-retention-owner-[a-f0-9]{10}@airmius\.test$/D', $event->notifiable->email)) {
            header('X-Airmius-QA-Test-Code: '.$event->notification->code);
        }
    });

    return;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'seed-retention' || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('Expected an isolated seed command.');
}

$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $account = static function (string $name) use ($suffix) {
        $login = 'qa-retention-'.$name.'-'.$suffix;
        $user = User::factory()->create([
            'email' => $login.'@airmius.test', 'name' => ucfirst($name).' '.$suffix, 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole($name === 'owner' ? 'club_admin' : 'player');

        return ['id' => $user->id, 'login' => $login];
    };
    $owner = $account('owner');
    $board = $account('board');
    $former = $account('former');
    $clubs = [];
    foreach (['A', 'B'] as $label) {
        $club = Club::create([
            'name' => 'Verein '.$label.' '.$suffix, 'country' => 'DE',
            'owner_id' => $owner['id'], 'verification_status' => 'verified',
        ]);
        if ($label === 'A') {
            $body = ClubGovernanceBody::create(['club_id' => $club->id, 'type' => 'board', 'name' => 'Vorstand']);
            foreach ([$board, $former] as $user) {
                $club->users()->attach($user['id'], ['role' => 'admin', 'membership_status' => 'active']);
                ClubGovernanceAssignment::create([
                    'club_id' => $club->id, 'club_governance_body_id' => $body->id,
                    'user_id' => $user['id'], 'position_title' => 'Vorsitz',
                    'ends_on' => $user === $former ? today()->subDays(2) : null,
                ]);
            }
        } else {
            ClubFinanceEntry::create([
                'club_id' => $club->id, 'booked_on' => today(), 'type' => 'income',
                'category' => 'other', 'title' => 'Testbeleg', 'amount' => 25, 'account' => 'cash',
            ]);
        }
        $clubs[$label] = ['id' => $club->id, 'name' => $club->name];
    }

    return $clubs + compact('owner', 'board', 'former');
});
echo 'BROWSER_QA_RETENTION='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
