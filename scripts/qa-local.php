<?php

// One command for the repeatable, isolated local suites. Never points a browser at a live site.
use Symfony\Component\Process\Process;

chdir(dirname(__DIR__));
require 'vendor/autoload.php';

if (PHP_SAPI !== 'cli' || is_file('.env') || is_file('.env.testing') || is_file('bootstrap/cache/config.php')
    || getenv('APP_CONFIG_CACHE') || getenv('APP_ROUTES_CACHE') || getenv('DB_URL')) {
    throw new RuntimeException('Run in an isolated checkout without environment files, database URLs or cached configuration.');
}
$sdk = getenv('FLUTTER_ROOT');
$dart = $sdk.'/bin/cache/dart-sdk/bin/dart'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
$flutter = $sdk.'/bin/cache/flutter_tools.snapshot';
if (! $sdk || ! is_file($dart) || ! is_file($flutter) || ! is_file('mobile/airmius_mobile/.dart_tool/package_config.json')
    || ! is_file('node_modules/vite/bin/vite.js')) {
    throw new RuntimeException('Set FLUTTER_ROOT and install dependencies before starting local QA.');
}

$run = 'tmp/local-qa-'.bin2hex(random_bytes(6));
mkdir($run, 0700, true);
echo "Local test logs in {$run}\n";
$env = [
    'CI' => 'true', 'RUN_LOCAL_SMTP_TESTS' => '1', 'TEST_TOKEN' => basename($run),
    'APP_ENV' => 'testing', 'APP_URL' => 'http://localhost', 'APP_DEBUG' => 'false',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_URL' => '',
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'MAIL_MAILER' => 'array',
    'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
    'BROADCAST_CONNECTION' => 'null', 'FILESYSTEM_DISK' => 'local', 'UPLOAD_DISK' => 'public',
    'PRIVATE_UPLOAD_DISK' => 'public',
];
$jobs = [
    'php' => [PHP_BINARY, 'scripts/qa-php-parallel.php', '6', '--observe-routes'],
    'web' => ['node', '--test', '--test-concurrency=4', 'tests/Frontend/*.test.mjs'],
    'build' => ['node', '--max-old-space-size=6144', 'node_modules/vite/bin/vite.js', 'build',
        '--mode', 'browser-qa', '--outDir', $run.'/web'],
    'flutter' => [$dart, $flutter, 'test', '--no-pub', '--reporter', 'expanded'],
    'analysis' => [$dart, $flutter, 'analyze', '--no-pub'],
];
$active = [];
$start = hrtime(true);
foreach ($jobs as $name => $args) {
    $directory = in_array($name, ['flutter', 'analysis'], true) ? 'mobile/airmius_mobile' : null;
    $process = new Process($args, $directory, $env, null, null);
    $process->start();
    $active[$name] = $process;
}

$failed = false;
while ($active) {
    foreach ($active as $name => $process) {
        if ($process->isRunning()) {
            continue;
        }
        $output = $process->getOutput();
        file_put_contents("{$run}/{$name}.log", $output.$process->getErrorOutput());
        $failed = $failed || ! $process->isSuccessful();
        printf("%s %s (%.1fs)\n", $name, $process->isSuccessful() ? 'OK' : 'FAILED', (hrtime(true) - $start) / 1e9);
        if ($name === 'php') {
            echo $output;
        }
        unset($active[$name]);
    }
    usleep(100000);
}
if ($failed) {
    exit(1);
}

// Check skipped names against the actual JUnit output, never just the total.
$log = file_get_contents("{$run}/php.log");
if (! preg_match('~PHPUnit logs in (tmp/phpunit-[a-f0-9]{12})~', $log, $match)) {
    throw new RuntimeException('Missing PHPUnit run directory.');
}
$skipped = [];
foreach (glob($match[1].'/*/report.xml') as $file) {
    foreach (simplexml_load_file($file)->xpath('//testcase[skipped]') as $case) {
        $skipped[] = $case['class'].'::'.$case['name'];
    }
}
$conditional = [
    'Tests\Feature\ApiTokenPermissionsTest::test_api_token_permissions_can_be_updated',
    'Tests\Feature\CreateApiTokenTest::test_api_tokens_can_be_created',
    'Tests\Feature\DeleteApiTokenTest::test_api_tokens_can_be_deleted',
    'Tests\Feature\RegistrationTest::test_registration_screen_cannot_be_rendered_if_support_is_disabled',
];
sort($skipped);
if ($skipped !== $conditional) {
    throw new RuntimeException('Review changed PHPUnit skips: '.implode(', ', $skipped));
}
$extra = new Process([
    PHP_BINARY, '-d', 'memory_limit=1024M', 'vendor/phpunit/phpunit/phpunit', '--do-not-cache-result',
    '--bootstrap', 'tests/Fixtures/alternate_auth_features.php', '--fail-on-risky', '--fail-on-skipped',
    '--filter', 'test_api_token|test_registration_screen_cannot_be_rendered_if_support_is_disabled',
    '--log-junit', "{$run}/alternate.xml", 'tests/Feature/ApiTokenPermissionsTest.php',
    'tests/Feature/CreateApiTokenTest.php', 'tests/Feature/DeleteApiTokenTest.php', 'tests/Feature/RegistrationTest.php',
], null, $env, null, 180);
$extra->run();
file_put_contents("{$run}/alternate.log", $extra->getOutput().$extra->getErrorOutput());
if (! $extra->isSuccessful()) {
    throw new RuntimeException("Check {$run}/alternate.log");
}
$passed = [];
foreach (simplexml_load_file("{$run}/alternate.xml")->xpath('//testcase[not(skipped or failure or error)]') as $case) {
    $passed[] = $case['class'].'::'.$case['name'];
}
sort($passed);
if ($passed !== $skipped) {
    throw new RuntimeException('Conditional tests do not match the skipped cases.');
}
printf("All %d conditional cases passed in a separate process. Total %.1fs.\n", count($passed), (hrtime(true) - $start) / 1e9);
