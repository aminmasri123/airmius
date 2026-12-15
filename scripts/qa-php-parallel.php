<?php

// Local, disposable QA checkouts only. Run with php scripts/qa-php-parallel.php 6.
use Symfony\Component\Process\Process;

chdir(dirname(__DIR__));
require 'vendor/autoload.php';

$workers = filter_var($argv[1] ?? 4, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 6],
]);
if (! $workers || is_file('.env') || is_file('.env.testing') || is_file('bootstrap/cache/config.php')) {
    throw new RuntimeException('Use 1–6 workers in an isolated checkout without an environment file or cached configuration.');
}
$start = hrtime(true);
$run = 'tmp/phpunit-'.bin2hex(random_bytes(6));
mkdir($run, 0700, true);
echo "PHPUnit logs in {$run}\n";
$phpunit = [PHP_BINARY, '-d', 'memory_limit=1024M', 'vendor/phpunit/phpunit/phpunit', '--do-not-cache-result'];
$env = [
    'APP_ENV' => 'testing', 'APP_URL' => 'http://localhost', 'APP_DEBUG' => 'false',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
    'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array',
    'CACHE_STORE' => 'array', 'BROADCAST_CONNECTION' => 'null', 'FILESYSTEM_DISK' => 'local',
    'UPLOAD_DISK' => 'public', 'PRIVATE_UPLOAD_DISK' => 'public',
];

// Discover the real cases, including all data sets, before assigning work.
$inventory = "{$run}/inventory.xml";
(new Process([...$phpunit, '--list-tests-xml', $inventory], null, $env, null, 120))->mustRun();
$files = $expected = [];
foreach (simplexml_load_file($inventory)->xpath('//*[local-name()="testClass"]') as $class) {
    $file = str_replace('\\', '/', substr((string) $class['file'], strlen(getcwd()) + 1));
    if (! str_starts_with($file, 'tests/') || ! is_file($file)) {
        throw new RuntimeException("Unexpected test file {$file}");
    }
    foreach ($class->xpath('./*[local-name()="testMethod"]') as $test) {
        $id = (string) $test['id'];
        if (isset($expected[$id])) {
            throw new RuntimeException("Duplicate case {$id}");
        }
        $expected[$id] = true;
        $files[$file][] = (string) $test['name'];
    }
}
if (! $expected) {
    throw new RuntimeException('Empty PHPUnit inventory.');
}

// Keep ordinary files together. Distribute very large parameterized suites
// by method so the last worker does not spend minutes running alone.
uasort($files, static fn ($a, $b) => count($b) <=> count($a));
$groups = array_fill(0, $workers, []);
$weights = array_fill(0, $workers, 0);
$large = [];
foreach ($files as $file => $methods) {
    if (count($methods) > count($expected) / $workers && $workers > 1) {
        $large[$file] = true;
        $counts = array_count_values($methods);
        arsort($counts);
        foreach ($counts as $method => $weight) {
            $index = array_search(min($weights), $weights, true);
            $groups[$index][$file][] = preg_quote($method, '~');
            $weights[$index] += $weight;
        }
    } else {
        $index = array_search(min($weights), $weights, true);
        $groups[$index][$file] = [];
        $weights[$index] += count($methods);
    }
}

$processes = [];
foreach ($groups as $index => $group) {
    if (! $group) {
        continue;
    }
    $dir = "{$run}/{$index}";
    foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'app/private', 'app/public', 'logs'] as $folder) {
        mkdir("{$dir}/storage/{$folder}", 0700, true);
    }
    $filter = '';
    foreach (array_intersect_key($group, $large) as $file => $names) {
        $class = preg_quote(basename($file, '.php'), '~');
        $filter .= '(?!.*'.$class.'::(?!(?:'.implode('|', $names).')\b))';
    }
    $args = [...$phpunit, '--display-skipped', '--display-warnings', '--log-junit', "{$dir}/report.xml"];
    if (($argv[2] ?? '') === '--observe-routes') {
        array_push($args, '--bootstrap', 'scripts/qa-route-observer.php');
    }
    if ($filter !== '') {
        array_push($args, '--filter', '~^'.$filter.'~');
    }
    $paths = array_keys($group);
    sort($paths);
    $process = new Process([...$args, ...($workers === 1 ? [] : $paths)], null, [
        ...$env, 'TEST_TOKEN' => basename($run).'-'.$index,
        'LARAVEL_STORAGE_PATH' => realpath("{$dir}/storage"),
    ], null, null);
    $process->start();
    $processes[$index] = $process;
}

$seen = [];
$failed = false;
$skipped = $assertions = 0;
foreach ($processes as $index => $process) {
    $dir = "{$run}/{$index}";
    $code = $process->wait();
    file_put_contents("{$dir}/log.txt", $process->getOutput().$process->getErrorOutput());
    echo "Worker {$index} exited with {$code}\n";
    if ($code !== 0 || ! is_file("{$dir}/report.xml")) {
        $failed = true;
        if (! is_file("{$dir}/report.xml")) {
            continue;
        }
    }
    $report = simplexml_load_file("{$dir}/report.xml");
    foreach ($report->xpath('//testcase') as $case) {
        $name = preg_replace('/ with data set (?:"(.+)"|#(\d+))$/', '#$1$2', (string) $case['name']);
        $id = $case['class'].'::'.$name;
        if (isset($seen[$id]) || ! isset($expected[$id])) {
            fwrite(STDERR, "Unexpected or repeated case {$id}\n");
            $failed = true;
        }
        $seen[$id] = true;
        $skipped += (int) isset($case->skipped);
        $assertions += (int) $case['assertions'];
    }
}
$missing = array_diff_key($expected, $seen);
if ($missing) {
    file_put_contents("{$run}/missing.txt", implode("\n", array_keys($missing)));
}
printf("%d/%d cases, %d assertions, %d skipped, %.1f seconds\n",
    count($seen), count($expected), $assertions, $skipped, (hrtime(true) - $start) / 1e9);
exit($failed || $missing ? 1 : 0);
