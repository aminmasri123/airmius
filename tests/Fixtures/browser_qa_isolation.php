<?php

use App\Models\Club;
use App\Models\ClubSubscription;
use App\Models\SubscriptionPlan;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'seed-isolation' || ! app()->environment('browser-qa')
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.(basename($stateDir) === 'browser-qa' ? 'airmius.sqlite' : 'isolation.sqlite')
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated club and team fixture is required.');
}

$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $account = static function (string $role, string $name) use ($suffix) {
        $login = 'qa-iso-'.strtolower($name).'-'.$suffix;
        $user = User::factory()->create([
            'email' => $login.'@airmius.test', 'name' => $name.' '.$suffix, 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole($role);

        return ['id' => $user->id, 'name' => $user->name, 'login' => $login];
    };
    $shared = $account('player', 'Wechsel');
    $clubs = [];
    foreach (['A', 'B'] as $label) {
        $owner = $account('club_admin', 'Leitung'.$label);
        $player = $account('player', 'Sportler'.$label);
        $coach = $account('coach', 'Trainer'.$label);
        $club = Club::create([
            'name' => 'Verein '.$label.' '.$suffix, 'country' => 'DE', 'tax_number' => 'INTERN-'.$label.'-'.$suffix,
            'owner_id' => $owner['id'], 'verification_status' => 'verified',
        ]);
        ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => SubscriptionPlan::where('slug', 'pro')->firstOrFail()->id, 'status' => 'active',
        ]);
        $team = Team::create(['name' => 'Auswahl '.$suffix, 'club_id' => $club->id, 'sport_type' => 'fussball']);
        foreach ([$player, $coach, $shared] as $user) {
            $club->users()->attach($user['id'], ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($user['id'], ['role' => $user === $coach ? 'Coach' : 'Player']);
        }
        $clubs[$label] = [
            'id' => $club->id, 'name' => $club->name, 'team' => $team->name, 'teamId' => $team->id,
            'owner' => $owner, 'player' => $player, 'coach' => $coach,
        ];
    }

    return $clubs + ['shared' => $shared];
});
echo 'BROWSER_QA_ISOLATION='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
