<?php

use App\Models\SupportTicket;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Tests\Fixtures\SafetyInboxUsers;

$root = dirname(__DIR__, 2);
$state = $root.'/tmp/qa41safety';
$database = $state.'/isolation.sqlite';
$samePath = static fn ($path, string $expected): bool => is_string($path)
    && str_replace('\\', '/', $path) === str_replace('\\', '/', $expected);

if (getenv('AIRMIUS_QA_SAFETY_INBOX') !== '1' || getenv('APP_ENV') !== 'browser-qa' || ! $samePath(getenv('AIRMIUS_BROWSER_QA_DIR'), $state)) {
    throw new RuntimeException('Start this fixture through tests/Fixtures/SafetyInbox.mjs.');
}

if (PHP_SAPI === 'cli-server') {
    $public = realpath($state.'/public');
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
$app->usePublicPath($state.'/public');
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
        header('X-Airmius-QA-Suite: safety-inbox');
        header('X-Airmius-Browser-QA: isolated-sqlite');
    }
});

if (PHP_SAPI === 'cli-server') {
    $app->handleRequest(Request::capture());

    return true;
}

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? '', ['setup', 'seed'], true)) {
    throw new RuntimeException('Unexpected fixture command.');
}
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (! Mail::getFacadeRoot() instanceof MailFake || DB::connection()->getDriverName() !== 'sqlite'
    || ! $samePath(realpath(DB::connection()->getDatabaseName()), $database) || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('Expected an isolated SQLite fixture with disabled delivery.');
}
if ($argv[1] === 'setup') {
    if (filesize($database) !== 0 || $kernel->call('migrate', ['--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Safety inbox setup requires a new SQLite database.');
    }
    (new RolesPermissionsSeeder)->run();
    file_put_contents($state.'/ready', 'ready');
    return;
}

$accounts = DB::transaction(function () {
    $users = SafetyInboxUsers::make(getenv('AIRMIUS_BROWSER_QA_PASSWORD'));
    for ($i = 1; $i <= 26; $i++) {
        $ticket = SupportTicket::create([
            'club_id' => $users['club']->id, 'user_id' => $users['lead']->id,
            'subject' => 'Schutz '.$users['key'].' '.$i, 'message' => 'Synthetische Testnachricht',
            'category' => 'safety', 'status' => 'open', 'priority' => 'normal',
            'is_confidential' => true, 'allow_follow_up' => true,
        ]);
        if ($i === 1) {
            $users['oldest'] = $ticket;
        }
    }

    return $users;
});
echo 'QA_SAFETY_INBOX='.json_encode(array_map(
    static fn ($value) => is_string($value) ? $value : $value->id, $accounts
), JSON_THROW_ON_ERROR).PHP_EOL;
