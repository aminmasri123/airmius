<?php

use App\Models\Club;
use App\Models\GuardianChildRelationship;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SportsSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$root = dirname(__DIR__, 2);
$state = $root.'/tmp/browser-qa';
$database = $state.'/airmius.sqlite';
$samePath = static fn ($path, string $expected): bool => is_string($path)
    && str_replace('\\', '/', $path) === str_replace('\\', '/', $expected);

if (getenv('APP_ENV') !== 'browser-qa' || ! $samePath(getenv('AIRMIUS_BROWSER_QA_DIR'), $state)) {
    throw new RuntimeException('Start this fixture through scripts/browser-qa.mjs.');
}

if (PHP_SAPI === 'cli-server') {
    $public = realpath($root.'/public');
    $uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
    $asset = realpath($public.$uri);
    if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR)
        && is_file($asset) && ! str_ends_with(strtolower($asset), '.php')) {
        return false;
    }
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($state);
$app->loadEnvironmentFrom('isolated.env');
$app->useStoragePath($state.'/storage');
$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($database, $samePath) {
    $config = $app['config'];
    if ($app->configurationIsCached() || $config->get('app.env') !== 'browser-qa'
        || $config->get('database.default') !== 'sqlite' || $config->get('database.connections.sqlite.url')
        || ! $samePath($config->get('database.connections.sqlite.database'), $database)
        || $config->get('mail.default') !== 'array' || $config->get('queue.default') !== 'sync'
        || $config->get('broadcasting.default') !== 'null'
        || $config->get('filesystems.default') !== 'local' || $config->get('airmius_ai.enabled')) {
        throw new RuntimeException('Refusing to boot browser QA with an unexpected environment.');
    }
});
$app->afterBootstrapping(BootProviders::class, function ($app) use ($state) {
    $vite = $app->make(Vite::class)->useHotFile($state.'/vite.hot');
    if (is_file(public_path('browser-qa-build/manifest.json'))) {
        $vite->useBuildDirectory('browser-qa-build');
    }
    Http::preventStrayRequests();
    if (PHP_SAPI === 'cli-server') {
        header('X-Airmius-Browser-QA: isolated-sqlite');
    }
});

if (PHP_SAPI === 'cli-server') {
    $app->handleRequest(Request::capture());

    return true;
}

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'setup' || ! is_file($database)) {
    throw new RuntimeException('Expected browser QA setup and a local SQLite file.');
}

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$status = $kernel->call('migrate', ['--no-interaction' => true]);
echo $kernel->output();
if ($status !== 0) {
    exit($status);
}

DB::transaction(function () {
    (new RolesPermissionsSeeder)->run();
    (new SportsSeeder)->run();
    $accounts = [];
    foreach ([
        'sportler' => 'player', 'trainer' => 'coach', 'verein' => 'club_admin',
        'verein-b' => 'club_admin', 'elternteil' => 'guardian', 'kind' => 'minor_player',
        'sponsor' => 'sponsor', 'sponsor-b' => 'sponsor', 'admin' => 'super_admin',
    ] as $login => $role) {
        $email = $login.'@airmius.test';
        $accounts[$login] = User::query()->where('email', $email)->first()
            ?? User::factory()->create([
                'name' => 'QA '.$login, 'first_name' => 'QA', 'last_name' => $login, 'email' => $email,
                'birth_date' => now()->subYears($login === 'kind' ? 12 : 32)->toDateString(),
                'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            ]);
        $accounts[$login]->assignRole($role);
    }

    $club = null;
    $team = null;
    foreach (['A' => 'verein', 'B' => 'verein-b'] as $label => $login) {
        $owner = $accounts[$login];
        $workspace = Club::query()->firstOrCreate(['name' => 'QA Verein '.$label], [
            'owner_id' => $owner->id, 'verification_status' => 'verified',
        ]);
        $workspace->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $workspaceTeam = Team::query()->firstOrCreate(['club_id' => $workspace->id, 'name' => 'QA Team '.$label], [
            'sport_type' => $label === 'A' ? 'fussball' : 'basketball',
        ]);
        if ($label === 'A') {
            $club = $workspace;
            $team = $workspaceTeam;
        }
    }
    foreach (['sportler' => ['member', TeamRoles::PLAYER], 'trainer' => ['trainer', TeamRoles::COACH]] as $login => [$clubRole, $teamRole]) {
        $user = $accounts[$login];
        $club->users()->syncWithoutDetaching([$user->id => ['role' => $clubRole, 'membership_status' => 'active']]);
        $team->users()->syncWithoutDetaching([$user->id => ['role' => $teamRole]]);
    }

    $guardian = $accounts['elternteil'];
    $child = $accounts['kind'];
    $child->forceFill([
        'guardian_email' => $guardian->email, 'guardian_user_id' => $guardian->id, 'guardian_consent_at' => now(),
    ])->save();
    $club->users()->syncWithoutDetaching([$child->id => ['role' => 'member', 'membership_status' => 'active']]);
    GuardianChildRelationship::query()->firstOrCreate(
        ['club_id' => $club->id, 'child_user_id' => $child->id, 'guardian_user_id' => $guardian->id],
        ['guardian_email' => $guardian->email, 'is_primary' => true, 'status' => GuardianChildRelationship::STATUS_ACCEPTED, 'accepted_at' => now()],
    );

    foreach (['A' => 'sponsor', 'B' => 'sponsor-b'] as $label => $login) {
        $owner = $accounts[$login];
        $sponsor = Sponsor::query()->firstOrCreate(['name' => 'QA Sponsor '.$label], [
            'scope' => 'platform', 'owner_user_id' => $owner->id,
        ]);
        SponsorMembership::query()->firstOrCreate(['sponsor_id' => $sponsor->id, 'user_id' => $owner->id], [
            'email' => $owner->email, 'role' => SponsorMembership::ROLE_OWNER,
            'status' => SponsorMembership::STATUS_ACTIVE, 'accepted_at' => now(),
        ]);
    }
});
if (file_put_contents($state.'/ready', 'ready') === false) {
    exit(1);
}
echo "Prepared synthetic users, clubs, teams, sponsor workspaces and a family.\n";
