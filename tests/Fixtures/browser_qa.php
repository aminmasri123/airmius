<?php

use App\Models\Club;
use App\Models\Event;
use App\Models\GuardianChildRelationship;
use App\Models\Friendship;
use App\Models\LearningCourse;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\Team;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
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
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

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
    // Named transactional mailers must be isolated too, not just mail.default.
    foreach (array_keys($app['config']->get('mail.mailers', [])) as $mailer) {
        $app['config']->set('mail.mailers.'.$mailer, ['transport' => 'array']);
    }
    foreach ($app['config']->get('airmius_mail.senders', []) as $category => $sender) {
        $app['config']->set('airmius_mail.senders.'.$category.'.mailer', 'array');
    }
    \Illuminate\Support\Facades\Mail::fake();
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

if (PHP_SAPI !== 'cli' || ! in_array(($argv[1] ?? null), ['setup', 'migrate', 'seed-learning', 'seed-chat', 'seed-chat-request', 'seed-team-role', 'seed-pdf-qa-family', 'seed-pdf-qa-moderation', 'seed-pdf-qa-billing', 'verification-link'], true) || ! is_file($database)) {
    throw new RuntimeException('Expected browser QA fixture command and a local SQLite file.');
}

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if ($argv[1] === 'seed-pdf-qa-billing') {
    require __DIR__.'/browser_qa_billing.php';

    return;
}
if ($argv[1] === 'verification-link') {
    $email = $argv[2] ?? '';
    if (! preg_match('/\Aqa-onboarding-[a-f0-9]{16}@airmius\.test\z/', $email)) {
        throw new RuntimeException('Expected an isolated synthetic onboarding account.');
    }

    $athlete = User::query()->where('email', $email)->whereNull('email_verified_at')->firstOrFail();
    if (! $athlete->hasRole('player')) {
        throw new RuntimeException('Expected the athlete role on the onboarding account.');
    }

    $mail = (new VerifyEmailNotification)->toMail($athlete);
    echo 'BROWSER_QA_VERIFICATION_LINK='.$mail->actionUrl."\n";
    return;
}
if ($argv[1] === 'migrate') {
    $status = $kernel->call('migrate', ['--no-interaction' => true]);
    echo $kernel->output();
    exit($status);
}
if ($argv[1] === 'seed-pdf-qa-moderation') {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['autor' => 'player', 'melder' => 'coach', 'moderation' => 'super_admin'] as $label => $role) {
        $accounts[$label] = User::factory()->create([
            'name' => 'QA '.ucfirst($label),
            'email' => 'qa-'.$label.'-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01',
            'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$label]->assignRole($role);
    }
    $moderator = $accounts['moderation'];
    app(EnableTwoFactorAuthentication::class)($moderator);
    $moderator->forceFill(['two_factor_confirmed_at' => now()])->save();
    echo 'BROWSER_QA_MODERATION='.json_encode([
        'author_email' => $accounts['autor']->email,
        'reporter_email' => $accounts['melder']->email,
        'moderator_email' => $moderator->email,
        'recovery_code' => $moderator->recoveryCodes()[0],
    ], JSON_THROW_ON_ERROR)."\n";

    return;
}
if ($argv[1] === 'seed-pdf-qa-family') {
    $snapshot = DB::transaction(function () {
        $suffix = bin2hex(random_bytes(5));
        $guardian = User::factory()->create([
            'name' => 'QA Elternteil '.$suffix,
            'email' => 'qa-eltern-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01',
            'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $guardian->assignRole('guardian');
        $snapshot = ['guardian_email' => $guardian->email, 'guardian_name' => $guardian->name, 'children' => []];
        $start = now()->addDay()->setHour(15)->startOfHour();
        $snapshot['month'] = $start->format('Y-m');
        foreach (['A', 'B'] as $label) {
            $club = Club::query()->where('name', 'QA Verein '.$label)->firstOrFail();
            $team = Team::query()->where('club_id', $club->id)->where('name', 'QA Team '.$label)->firstOrFail();
            $club->users()->attach($guardian, ['role' => 'member', 'membership_status' => 'active']);
            $child = User::factory()->create([
                'name' => 'QA Kind '.$label.' '.$suffix,
                'email' => 'qa-kind-'.strtolower($label).'-'.$suffix.'@airmius.test',
                'birth_date' => now()->subYears(11)->toDateString(),
                'guardian_user_id' => $guardian->id,
                'guardian_email' => $guardian->email,
                'guardian_consent_at' => now(),
            ]);
            $child->assignRole('minor_player');
            $club->users()->attach($child, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($child, ['role' => TeamRoles::PLAYER]);
            $relationship = GuardianChildRelationship::create([
                'club_id' => $club->id,
                'child_user_id' => $child->id,
                'guardian_user_id' => $guardian->id,
                'guardian_email' => $guardian->email,
                'status' => GuardianChildRelationship::STATUS_ACCEPTED,
                'accepted_at' => now(),
            ]);
            $event = Event::create([
                'user_id' => $club->owner_id,
                'club_id' => $club->id,
                'team_id' => $team->id,
                'title' => 'QA Training '.$label.' '.$suffix,
                'type' => 'training',
                'visibility' => 'private',
                'status' => 'scheduled',
                'start_time' => $start,
                'end_time' => $start->copy()->addHour(),
            ]);
            $snapshot['children'][$label] = [
                'id' => $child->id,
                'name' => $child->name,
                'club_id' => $club->id,
                'club_name' => $club->name,
                'event_id' => $event->id,
                'event_title' => $event->title,
                'relationship_id' => $relationship->id,
            ];
        }

        return $snapshot;
    });
    echo 'BROWSER_QA_FAMILY='.json_encode($snapshot, JSON_THROW_ON_ERROR)."\n";

    return;
}
if (($argv[1] ?? null) === 'seed-team-role') {
    $suffix = bin2hex(random_bytes(5));
    $member = User::factory()->create([
        'name' => 'QA Teammitglied '.$suffix,
        'email' => 'qa-teammitglied-'.$suffix.'@airmius.test',
        'birth_date' => '1990-01-01',
        'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $member->assignRole('player');
    $club = Club::query()->where('name', 'QA Verein A')->firstOrFail();
    $team = Team::query()->where('club_id', $club->id)->where('name', 'QA Team A')->firstOrFail();
    $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
    $team->users()->attach($member, ['role' => TeamRoles::PLAYER]);
    echo 'BROWSER_QA_TEAM_ROLE='.json_encode(['name' => $member->name, 'email' => $member->email], JSON_THROW_ON_ERROR)."\n";
    return;
}
if (($argv[1] ?? null) === 'seed-chat-request') {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['sender', 'recipient'] as $label) {
        $accounts[$label] = User::factory()->create([
            'name' => 'QA Anfrage '.$label.' '.$suffix,
            'email' => 'qa-'.$label.'-'.$suffix.'@airmius.test',
            'birth_date' => '1990-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            'direct_message_privacy' => 'everyone',
        ]);
        $accounts[$label]->assignRole('player');
    }
    echo 'BROWSER_QA_CHAT_REQUEST='.json_encode([
        'sender_email' => $accounts['sender']->email,
        'recipient_email' => $accounts['recipient']->email,
        'sender_name' => $accounts['sender']->name,
        'recipient_id' => $accounts['recipient']->id,
    ], JSON_THROW_ON_ERROR)."\n";
    return;
}
if (($argv[1] ?? null) === 'seed-chat') {
    $athlete = User::query()->where('email', 'sportler@airmius.test')->firstOrFail();
    $trainer = User::query()->where('email', 'trainer@airmius.test')->firstOrFail();
    Friendship::firstOrCreate(['user_id' => $athlete->id, 'friend_id' => $trainer->id]);
    Friendship::firstOrCreate(['user_id' => $trainer->id, 'friend_id' => $athlete->id]);
    echo "Prepared synthetic chat contacts.\n";
    return;
}
if (($argv[1] ?? null) === 'seed-learning') {
    $trainer = User::query()->where('email', 'trainer@airmius.test')->firstOrFail();
    $course = LearningCourse::create([
        'user_id' => $trainer->id, 'title' => 'QA Handbuch Kurs '.bin2hex(random_bytes(4)),
        'category' => 'training', 'level' => 'beginner', 'language' => 'de',
        'status' => 'published', 'is_public' => true, 'is_free' => true, 'published_at' => now(),
    ]);
    $section = $course->sections()->create(['title' => 'Erste Schritte', 'position' => 1]);
    $intro = $section->lessons()->create([
        'learning_course_id' => $course->id, 'title' => 'QA Grundlagen', 'position' => 1,
        'content' => 'Synthetischer Inhalt für den Handbuchtest.',
    ]);
    $course->assignments()->create([
        'learning_lesson_id' => $intro->id, 'title' => 'Aufwärmphase planen',
        'instructions' => 'Beschreibe zwei Übungen zur Vorbereitung auf das Training.',
        'is_required' => false, 'grading_mode' => 'manual', 'points' => 10,
    ]);
    $section->lessons()->create([
        'learning_course_id' => $course->id, 'title' => 'QA Trainingsplanung', 'position' => 2,
        'content' => 'Zweiter Abschnitt des Handbuchtests.',
    ]);
    echo 'BROWSER_QA_COURSE='.json_encode(['id' => $course->id, 'title' => $course->title], JSON_THROW_ON_ERROR)."\n";
    return;
}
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
