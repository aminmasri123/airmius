<?php

use App\Models\Club;
use App\Models\Event;
use App\Models\GuardianChildRelationship;
use App\Models\Friendship;
use App\Http\Controllers\CommerceCheckoutController;
use App\Models\CommerceOrder;
use App\Models\LearningCourse;
use App\Models\LearningEnrollment;
use App\Models\MarketplaceProduct;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\Team;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\TeamRoles;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SportsSeeder;
use Database\Seeders\SportSkillSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$root = dirname(__DIR__, 2);
$shop = getenv('AIRMIUS_BROWSER_QA_SHOP') === '1';
$suite = getenv('AIRMIUS_BROWSER_QA_SUITE') ?: '';
$state = $root . match ($suite) {
    'chat-contacts' => '/tmp/browser-qa-chat-contacts',
    'commerce-catalog' => '/tmp/browser-qa-commerce-catalog',
    'commerce-reports' => '/tmp/browser-qa-commerce-reports',
    'club-keys' => '/tmp/browser-qa-club-keys',
    'market' => '/tmp/browser-qa-market',
    'social' => '/tmp/browser-qa-social',
    'invoices' => '/tmp/browser-qa-invoices',
    'role-lists' => '/tmp/browser-qa-role-lists',
    'support-lists' => '/tmp/browser-qa-support-lists',
    'mail-lists' => '/tmp/browser-qa-mail-lists',
    '' => $shop ? '/tmp/browser-qa-shop' : '/tmp/browser-qa',
};
$database = $state.'/airmius.sqlite';
$samePath = static fn ($path, string $expected): bool => is_string($path)
    && str_replace('\\', '/', $path) === str_replace('\\', '/', $expected);

if (getenv('APP_ENV') !== 'browser-qa' || ! $samePath(getenv('AIRMIUS_BROWSER_QA_DIR'), $state)) {
    throw new RuntimeException('Start this fixture through scripts/browser-qa.mjs.');
}

if (PHP_SAPI === 'cli-server') {
    $public = realpath((($shop || $suite !== '') ? $state : $root).'/public');
    $uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
    $asset = realpath($public.$uri);
    if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR)
        && is_file($asset) && ! str_ends_with(strtolower($asset), '.php')) {
        return false;
    }
    require __DIR__.'/browser_qa_club_images.php';
}

define('LARAVEL_START', microtime(true));
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if ($shop || $suite !== '') {
    $app->usePublicPath($state.'/public');
}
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
    if (PHP_SAPI === 'cli-server' && getenv('AIRMIUS_BROWSER_QA_SUITE') === 'social') {
        require __DIR__.'/browser_qa_social.php';
    }
    if (PHP_SAPI === 'cli-server') {
        if (($_SERVER['HTTP_X_AIRMIUS_QA_IDENTITY'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_identity.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_PARENT_PATH'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_parent_path.php';
        }
        if (preg_match('~^/(?:api/v1/)?clubs/\d+/deletion(?:-code)?$~D', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
            require __DIR__.'/browser_qa_retention.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_EDITORIAL'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_editorial.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_PUBLIC'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_public.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_ROUTES'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_routes.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_NUTRITION'] ?? '') === 'local'
            && str_contains((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/nutrition')) {
            require __DIR__.'/browser_qa_nutrition.php';
        }
        if (getenv('AIRMIUS_BROWSER_QA_CAPACITY') === '1'
            && isset($_SERVER['HTTP_X_QA_PAIR']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            require __DIR__.'/browser_qa_capacity.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_ACCOUNT_ERASURE'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_account_erasure.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_TRAINING'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_training_ai.php';
        }
        if (($_SERVER['HTTP_X_AIRMIUS_QA_DRAFT'] ?? '') === 'local') {
            require __DIR__.'/browser_qa_communication_ai.php';
        }
        header('X-Airmius-Browser-QA: isolated-sqlite');
        if (getenv('AIRMIUS_BROWSER_QA_SUITE')) {
            header('X-Airmius-QA-Suite: '.getenv('AIRMIUS_BROWSER_QA_SUITE'));
        }
    }
});

if (PHP_SAPI === 'cli-server') {
    $app->handleRequest(Request::capture());

    return true;
}

if (PHP_SAPI === 'cli' && $suite === 'support-lists' && in_array($argv[1] ?? null, ['seed-support-lists', 'seed-revoke-support-lists', 'seed-support-clubs', 'seed-revoke-support-clubs'], true)) {
    $app->make(Kernel::class)->bootstrap();
    require __DIR__.'/browser_qa_support_lists.php';

    return;
}

if (PHP_SAPI === 'cli' && $suite === 'role-lists' && in_array($argv[1] ?? null, ['seed-role-lists', 'seed-revoke-role-lists', 'seed-role-catalog'], true)) {
    $app->make(Kernel::class)->bootstrap();
    require __DIR__.'/browser_qa_role_lists.php';

    return;
}

if (PHP_SAPI === 'cli' && $suite === 'mail-lists' && in_array($argv[1] ?? null, ['seed-mail-lists', 'seed-revoke-mail-lists'], true)) {
    $app->make(Kernel::class)->bootstrap();
    require __DIR__.'/browser_qa_mail_lists.php';

    return;
}

if (PHP_SAPI !== 'cli' || ! in_array(($argv[1] ?? null), ['setup', 'seed-shop', 'confirm-shop', 'migrate', 'seed-learning', 'seed-learning-paid', 'seed-sponsor', 'seed-routes', 'seed-public', 'seed-market', 'seed-market-reports', 'seed-identity', 'seed-org', 'seed-sepa', 'seed-editorial', 'seed-isolation', 'seed-parent-path', 'seed-account-erasure', 'seed-retention', 'seed-club-lifecycle', 'process-club-exit', 'seed-guest-journeys', 'seed-usability', 'seed-operations', 'seed-admin', 'seed-admin-assignments', 'seed-plans', 'seed-funds', 'seed-learning-studio', 'seed-learning-quality', 'seed-learning-unlock', 'seed-readability', 'confirm-learning', 'seed-motivation', 'finish-challenge', 'replay-training', 'seed-trainer-cockpit', 'seed-ai-training', 'seed-chat', 'seed-chat-request', 'seed-team-role', 'seed-team-debt', 'seed-workspace', 'seed-members', 'seed-teams', 'seed-member-records', 'seed-newsletter', 'seed-support', 'seed-search', 'seed-pdf-qa-family', 'seed-pdf-qa-moderation', 'seed-pdf-qa-billing', 'verification-link'], true) || ! is_file($database)) {
    throw new RuntimeException('Expected browser QA fixture command and a local SQLite file.');
}

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if ($argv[1] === 'seed-admin-assignments') {
    require __DIR__.'/browser_qa_admin_assignments.php';

    return;
}

if ($argv[1] === 'seed-market-reports') {
    require __DIR__.'/browser_qa_market_reports.php';

    return;
}
if ($argv[1] === 'seed-sponsor') {
    require __DIR__.'/browser_qa_sponsor.php';

    return;
}
if ($argv[1] === 'seed-routes') {
    require __DIR__.'/browser_qa_routes.php';

    return;
}
if ($argv[1] === 'seed-public') {
    require __DIR__.'/browser_qa_public.php';

    return;
}
if ($argv[1] === 'seed-market') {
    require __DIR__.'/browser_qa_market.php';

    return;
}
if ($argv[1] === 'seed-identity') {
    require __DIR__.'/browser_qa_identity.php';

    return;
}
if ($argv[1] === 'seed-org') {
    require __DIR__.'/browser_qa_org.php';

    return;
}
if ($argv[1] === 'seed-editorial') {
    require __DIR__.'/browser_qa_editorial.php';

    exit(0);
}

if ($argv[1] === 'seed-isolation') {
    require __DIR__.'/browser_qa_isolation.php';

    exit(0);
}

if ($argv[1] === 'seed-parent-path') {
    require __DIR__.'/browser_qa_parent_path.php';

    exit(0);
}

if (in_array($argv[1], ['seed-club-lifecycle', 'process-club-exit'], true)) {
    require __DIR__.'/browser_qa_club_lifecycle.php';

    exit(0);
}

if ($argv[1] === 'seed-readability') {
    require __DIR__.'/browser_qa_readability.php';

    exit(0);
}

if ($argv[1] === 'seed-learning-unlock') {
    require __DIR__.'/browser_qa_learning_unlock.php';

    exit(0);
}

if ($argv[1] === 'seed-learning-quality') {
    require __DIR__.'/browser_qa_learning_quality.php';

    exit(0);
}

if ($argv[1] === 'seed-account-erasure') {
    require __DIR__.'/browser_qa_account_erasure.php';

    exit(0);
}

if ($argv[1] === 'seed-retention') {
    require __DIR__.'/browser_qa_retention.php';

    exit(0);
}

if ($argv[1] === 'seed-guest-journeys') {
    require __DIR__.'/browser_qa_guest_journeys.php';

    exit(0);
}

if ($argv[1] === 'seed-usability') {
    require __DIR__.'/browser_qa_usability.php';

    exit(0);
}

if ($argv[1] === 'seed-operations') {
    require __DIR__.'/browser_qa_operations.php';

    return;
}

if ($argv[1] === 'seed-admin') {
    require __DIR__.'/browser_qa_admin.php';

    return;
}

if ($argv[1] === 'seed-plans') {
    if ($suite === 'invoices' && is_file($state.'/admin-lists.json')) {
        throw new RuntimeException('Invoice test data already exists. Reuse the current fixture.');
    }
    require ($suite === 'invoices' ? __DIR__.'/browser_qa_admin_invoice_window.php' : __DIR__.'/browser_qa_plans.php');

    return;
}

if ($argv[1] === 'seed-funds') {
    require __DIR__.'/browser_qa_funds.php';

    return;
}

if ($argv[1] === 'seed-sepa') {
    require __DIR__.'/browser_qa_sepa.php';

    return;
}
if ($argv[1] === 'seed-learning-studio') {
    require __DIR__.'/learning_studio.php';

    return;
}
if ($argv[1] === 'seed-ai-training') {
    require __DIR__.'/browser_qa_training_ai.php';

    return;
}
if ($argv[1] === 'seed-trainer-cockpit') {
    require __DIR__.'/trainer_cockpit.php';

    return;
}
if (in_array($argv[1], ['seed-shop', 'confirm-shop'], true)) {
    require __DIR__.'/browser_qa_shop.php';

    return;
}
if (in_array($argv[1], ['seed-motivation', 'finish-challenge', 'replay-training'], true)) {
    require __DIR__.'/browser_qa_motivation.php';

    return;
}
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
    foreach (['autor' => 'player', 'melder' => 'coach', 'moderation' => 'super_admin', 'limited' => 'security_admin'] as $label => $role) {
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
    $limited = $accounts['limited'];
    foreach ([$moderator, $limited] as $operator) {
        app(EnableTwoFactorAuthentication::class)($operator);
        $operator->forceFill(['two_factor_confirmed_at' => now()])->save();
    }
    echo 'BROWSER_QA_MODERATION='.json_encode([
        'author_email' => $accounts['autor']->email,
        'reporter_email' => $accounts['melder']->email,
        'moderator_email' => $moderator->email,
        'limited_email' => $limited->email,
        'limited_id' => $limited->id,
        'limited_code' => $limited->recoveryCodes()[0],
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
if (in_array($argv[1] ?? null, ['seed-workspace', 'seed-members', 'seed-teams', 'seed-member-records', 'seed-newsletter', 'seed-support', 'seed-search'], true)) {
    $withTeams = $argv[1] === 'seed-teams';
    $withRecords = $argv[1] === 'seed-member-records';
    $withMembers = $withTeams || $withRecords || $argv[1] === 'seed-members';
    $withNewsletter = $argv[1] === 'seed-newsletter';
    $withSearch = $argv[1] === 'seed-search';
    $withSupport = $argv[1] === 'seed-support';
    $fixture = DB::transaction(function () use ($withSearch, $withSupport, $withNewsletter, $withMembers, $withTeams, $withRecords) {
        $suffix = bin2hex(random_bytes(5));
        $login = 'qa-workspace-'.$suffix;
        $owner = User::factory()->create([
            'email' => $login.'@airmius.test', 'name' => 'QA Leitung '.$suffix, 'birth_date' => '1985-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $owner->assignRole('club_admin');
        $clubs = [];
        foreach (['A', 'B', 'C'] as $label) {
            $club = Club::create(['name' => 'QA '.$label.' '.$suffix, 'owner_id' => $owner->id, 'verification_status' => 'verified']);
            $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
            $clubs[$label] = ['id' => $club->id, 'name' => $club->name];
            if ($label === 'C') {
                if ($withMembers) {
                    $expired = \App\Models\ClubExternalMember::create([
                        'club_id' => $club->id, 'created_by' => $owner->id,
                        'email' => $clubs['B']['memberLogin'].'@airmius.test',
                        'role' => 'member', 'membership_status' => 'pending',
                    ])->issueInvitation(now()->subDay());
                    $clubs['C']['expiredPath'] = parse_url($expired->invitationUrl(), PHP_URL_PATH);
                }
                continue;
            }
            if ($withMembers) {
                \App\Models\ClubSubscription::updateOrCreate(['club_id' => $club->id], [
                    'subscription_plan_id' => \App\Models\SubscriptionPlan::where('slug', 'starter')->firstOrFail()->id,
                    'status' => 'active',
                ]);
            }
            $team = Team::create(['club_id' => $club->id, 'name' => 'Team '.$label.' '.$suffix, 'sport_type' => 'fussball']);
            $member = User::factory()->create([
                'name' => 'Mitglied '.$label.' '.$suffix, 'email' => 'qa-team-'.strtolower($label).'-'.$suffix.'@airmius.test', 'birth_date' => '1990-01-01',
                'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            ]);
            $member->assignRole('player');
            $club->users()->attach($member, ['role' => 'member', 'membership_status' => 'active']);
            $team->users()->attach($member, ['role' => TeamRoles::PLAYER]);
            $clubs[$label] += ['teamId' => $team->id, 'memberId' => $member->id, 'team' => $team->name, 'member' => $member->name, 'memberLogin' => strstr($member->email, '@', true)];
            if ($label === 'B') {
                $second = User::factory()->create([
                    'name' => 'Zweites Mitglied '.$suffix, 'email' => 'qa-second-'.$suffix.'@airmius.test', 'birth_date' => '1990-01-01',
                    'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
                ]);
                $second->assignRole('player');
                $clubs[$label] += ['second' => $second->name, 'secondLogin' => strstr($second->email, '@', true)];
                $club->users()->attach($second, ['role' => 'member', 'membership_status' => 'active']);
                if ($withMembers) {
                    $club->users()->updateExistingPivot($second->id, ['contribution_amount' => 14, 'contribution_interval' => 'monthly']);
                    $duplicate = \App\Models\ClubExternalMember::create([
                        'club_id' => $club->id, 'created_by' => $owner->id, 'name' => 'Externe Dublette',
                        'email' => $second->email, 'role' => 'member', 'membership_status' => 'paused',
                        'family_group_key' => 'familie-zwei', 'contribution_amount' => 24, 'contribution_interval' => 'yearly',
                    ]);
                    \App\Models\ClubMemberTimelineEntry::create([
                        'club_id' => $club->id, 'created_by' => $owner->id, 'type' => 'note',
                        'subject_type' => 'external_member', 'subject_id' => $duplicate->id,
                        'occurred_on' => now(), 'title' => 'Erste Begegnung',
                    ]);
                }
            }
        }

        if ($withSupport) {
            $operator = User::factory()->create([
                'email' => 'qa-support-'.$suffix.'@airmius.test', 'name' => 'QA Support '.$suffix, 'birth_date' => '1985-01-01',
                'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            ]);
            $operator->assignRole('player');
            foreach (['support.tickets', 'support.safety'] as $name) {
                $operator->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($name, 'web'));
            }
            $clubs['A']['safetyLogin'] = 'qa-support-'.$suffix;
        }
        $search = [];
        if ($withSearch) {
            $club = $clubs['A'];
            $applicant = User::factory()->create(['name' => 'Beitritt '.$suffix, 'email' => 'qa-join-'.$suffix.'@airmius.test']);
            $clubs['A']['applicant'] = $applicant->name;
            \App\Models\ClubMembershipRequest::create([
                'club_id' => $club['id'], 'user_id' => $applicant->id, 'type' => 'membership', 'status' => 'pending',
            ]);
            $search = [
                'user' => $club['member'], 'team' => $club['team'], 'club' => $club['name'],
                'event' => 'Termin '.$suffix, 'course' => 'Kurs '.$suffix,
                'product' => 'Produkt '.$suffix, 'file' => 'Bericht '.$suffix.'.txt',
                'invoice' => 'QA-INV-'.$suffix,
            ];
            Event::create(['user_id' => $owner->id, 'title' => $search['event'], 'type' => 'training',
                'visibility' => 'public', 'status' => 'scheduled', 'start_time' => now()->addDay()]);
            LearningCourse::create(['user_id' => $owner->id, 'title' => $search['course'],
                'slug' => 'kurs-'.$suffix, 'status' => 'published', 'is_public' => true, 'published_at' => now()]);
            MarketplaceProduct::create(['user_id' => $owner->id, 'title' => $search['product'],
                'description' => 'QA Testprodukt', 'status' => 'published', 'moderation_status' => 'approved']);
            $path = 'private-files/qa-'.$suffix.'.txt';
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $search['file']);
            \App\Models\File::create(['user_id' => $owner->id, 'display_name' => $search['file'],
                'path' => $path, 'type' => 'text/plain', 'size' => strlen($search['file'])]);
            \App\Models\Invoice::create([
                'club_id' => $club['id'], 'user_id' => $owner->id, 'number' => $search['invoice'],
                'title' => 'Jahresbeitrag', 'amount' => 42, 'status' => 'open', 'source' => 'membership',
                'due_date' => now()->addWeek(), 'issued_at' => now(),
            ]);
        }

        if ($withNewsletter) {
            if (config('mail.default') !== 'array') {
                throw new RuntimeException('Newsletter tests require the local array mailer.');
            }
            // Use an in-memory transport for opt-in only. MailFake returns no message ID.
            config(['mail.mailers' => ['array' => ['transport' => 'array']]]);
            \Illuminate\Support\Facades\Mail::swap(new \Illuminate\Mail\MailManager(app()));
            $service = app(\App\Services\ClubNewsletterService::class);
            $club = Club::findOrFail($clubs['A']['id']);
            foreach (['member', 'bounce', 'remaining'] as $name) {
                $email = $name === 'member' ? $clubs['A']['memberLogin'].'@airmius.test' : $name.'-'.$suffix.'@airmius.test';
                [$subscription, $token] = $service->requestOptIn($club, $email);
                if (! $token || $subscription->status !== 'pending') {
                    throw new RuntimeException('Expected an unconfirmed local subscription.');
                }
                $clubs['A']['recipients'][$name] = [
                    'email' => $email,
                    'confirm' => route('guest.newsletter.confirm', $token, false),
                ];
            }
        }

        if ($withTeams) {
            require __DIR__.'/browser_qa_teams.php';
        }
        if ($withRecords) {
            require __DIR__.'/browser_qa_member_records.php';
        }

        return compact('login', 'clubs', 'search');
    });
    echo 'BROWSER_QA_WORKSPACE='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
    return;
}

if (in_array($argv[1] ?? null, ['seed-team-role', 'seed-team-debt'], true)) {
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
    if ($argv[1] === 'seed-team-debt') {
        \App\Models\Invoice::create([
            'club_id' => $club->id, 'user_id' => $club->owner_id, 'membership_user_id' => $member->id,
            'number' => 'QA-LEAVE-'.$suffix, 'title' => 'QA membership', 'amount' => 20, 'source' => 'manual',
            'status' => 'open', 'due_date' => now()->addWeek(), 'issued_at' => now(),
        ]);
    }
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
    if ($suite === 'chat-contacts') {
        foreach (range(1, 120) as $i) {
            $email = "qa-contact-{$i}@airmius.test";
            $contact = User::where('email', $email)->first() ?? User::factory()->create([
                'name' => $i === 120 ? 'Zürich 🏃 '.str_repeat('Sport', 18) : sprintf('Kontakt %03d', $i),
                'email' => $email, 'birth_date' => now()->subYears(32)->toDateString(),
            ]);
            Friendship::firstOrCreate(['user_id' => $athlete->id, 'friend_id' => $contact->id]);
            Friendship::firstOrCreate(['user_id' => $contact->id, 'friend_id' => $athlete->id]);
        }
    }
    echo "Prepared synthetic chat contacts.\n";
    return;
}
if ($argv[1] === 'confirm-learning') {
    // Only the synthetic buyer and an order created by seed-learning-paid can be activated.
    $buyer = User::where('email', 'sportler@airmius.test')->firstOrFail();
    $order = CommerceOrder::where('user_id', $buyer->id)
        ->where('type', 'marketplace_product')->where('provider', 'bank_transfer')
        ->where('orderable_type', MarketplaceProduct::class)
        ->where('payload->browser_qa', 'learning')->findOrFail((int) ($argv[2] ?? 0));
    if ($order->status === 'pending') {
        app(CommerceCheckoutController::class)->activate($order);
    }
    $courseId = $order->orderable->learning_course_id;
    $enrollment = LearningEnrollment::where('user_id', $buyer->id)->where('learning_course_id', $courseId)->sole();
    echo 'BROWSER_QA_PAID='.json_encode([
        'order_id' => $order->id, 'enrollment_id' => $enrollment->id,
        'status' => $order->fresh()->status, 'course_id' => $courseId,
        'orders' => CommerceOrder::where('user_id', $buyer->id)->where('orderable_type', MarketplaceProduct::class)
            ->where('orderable_id', $order->orderable_id)->count(),
    ], JSON_THROW_ON_ERROR)."\n";
    return;
}
if (in_array($argv[1], ['seed-learning', 'seed-learning-paid'], true)) {
    $paid = $argv[1] === 'seed-learning-paid';
    $trainer = User::query()->where('email', 'trainer@airmius.test')->firstOrFail();
    $course = LearningCourse::create([
        'user_id' => $trainer->id, 'title' => 'QA Handbuch Kurs '.bin2hex(random_bytes(4)),
        'requirements' => ['QA Voraussetzung für den Einstieg'],
        'category' => 'training', 'level' => 'beginner', 'language' => 'de',
        'status' => 'published', 'is_public' => true, 'is_free' => ! $paid, 'price_cents' => $paid ? 4900 : 0, 'currency' => 'EUR', 'published_at' => now(),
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
    $order = null;
    if ($paid) {
        $product = MarketplaceProduct::create([
            'user_id' => $trainer->id, 'learning_course_id' => $course->id, 'title' => $course->title,
            'category' => 'course', 'offer_type' => 'online_course', 'product_type' => 'digital',
            'is_shippable' => false, 'manages_stock' => false, 'price_cents' => 4900, 'currency' => 'EUR',
            'status' => 'published', 'moderation_status' => 'approved',
        ]);
        $order = CommerceOrder::create([
            'user_id' => User::where('email', 'sportler@airmius.test')->firstOrFail()->id,
            'orderable_type' => MarketplaceProduct::class, 'orderable_id' => $product->id,
            'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'amount_cents' => 4900,
            'currency' => 'EUR', 'status' => 'pending',
            'payload' => ['browser_qa' => 'learning', 'pricing' => ['item_gross_cents' => 4900, 'gross_cents' => 4900]],
        ]);
    }
    echo 'BROWSER_QA_COURSE='.json_encode(['id' => $course->id, 'title' => $course->title, 'order_id' => $order?->id], JSON_THROW_ON_ERROR)."\n";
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
    (new SportSkillSeeder)->run();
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
