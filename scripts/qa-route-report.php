<?php

declare(strict_types=1);

// Offline only. No application bootstrap, request bodies, concrete URLs or test data.
if (PHP_SAPI !== 'cli' || $argc < 2) {
    throw new RuntimeException('Usage: php scripts/qa-route-report.php tmp/routes-observed-*.jsonl');
}
$root = dirname(__DIR__);
$registry = fopen($root.'/tests/Fixtures/route_cases.csv', 'rb');
$routes = $examples = $responses = $seen = $outside = [];
fgetcsv($registry, null, ';', '"', '');
while (($row = fgetcsv($registry, null, ';', '"', '')) !== false) {
    [$method, $domain, $uri] = $row;
    $key = "$method $domain/$uri";
    if (isset($routes[$key])) {
        throw new RuntimeException("Duplicate inventory entry: $key");
    }
    $routes[$key] = $row;
}
fclose($registry);

foreach (array_slice($argv, 1) as $path) {
    $file = realpath($path);
    if (! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR)
        || ! preg_match('/\Aroutes-observed-[a-z0-9-]+\.jsonl\z/', basename($file)) || isset($seen[$file])) {
        throw new RuntimeException('Expected separate observations under tmp/.');
    }
    $seen[$file] = true;
    $input = fopen($file, 'rb');
    while (($line = fgets($input)) !== false) {
        $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        $test = $event['test'];
        if (! preg_match('/\ATests\\\\[A-Za-z0-9_\\\\]+::[A-Za-z0-9_]+\z/', $test) || ! is_array($event['requests'])) {
            throw new RuntimeException('Invalid observation.');
        }
        foreach ($event['requests'] as [$method, $domain, $uri, $name, $action, $status]) {
            $key = "$method $domain/$uri";
            $route = $routes[$key] ?? null;
            $action = ltrim($action, '\\');
            if ($action !== 'Closure' && ! str_contains($action, '@')) {
                $action .= '@__invoke';
            }
            // Some tests add temporary routes to simulate a server error or a login.
            if (! $route) {
                $outside[$test] = ($outside[$test] ?? 0) + 1;
                continue;
            }
            if ($route[3] !== (string) $name ||
                ($action === 'Closure' ? ! str_starts_with($route[4], 'Closure@') : $route[4] !== $action)
                || ! is_int($status) || $status < 100 || $status > 599) {
                throw new RuntimeException('Observation differs from the inventory in '.basename($file).' for '.$test);
            }
            $responses[$key][$status] = ($responses[$key][$status] ?? 0) + 1;
            // Keep one directly searchable example, sorted by status and test name.
            $candidate = [$status, $test];
            if (! isset($examples[$key]) || $candidate < $examples[$key]) {
                $examples[$key] = $candidate;
            }
        }
    }
    fclose($input);
}

$totals = ['requests' => 0, 'methods' => count($routes), 'observed' => count($responses)];
$byVerb = $registration = $actions = $cases = [];
fputcsv(STDOUT, ['Methode', 'Domain', 'URI', 'Antwortcodes', 'Anfragen', 'Beispielstatus', 'PHPUnit'], ';', '"', '');
foreach ($routes as $key => [$method, $domain, $uri, $name, $action, $ids]) {
    $counts = $responses[$key] ?? [];
    ksort($counts);
    $hit = (int) (bool) $counts;
    $totals['requests'] += array_sum($counts);
    $byVerb[$method] ??= ['observed' => 0, 'methods' => 0];
    $byVerb[$method]['observed'] += $hit;
    $byVerb[$method]['methods']++;
    // One entry may expose multiple HTTP verbs. A GET never implies a HEAD observation.
    $registration["$domain/$uri $name $action"][] = $hit;
    if (! str_starts_with($action, 'Closure@')) {
        $actions[$action] = max($actions[$action] ?? 0, $hit);
    }
    foreach (explode(',', $ids) as $id) {
        $cases[$id] = max($cases[$id] ?? 0, $hit);
    }
    if (! $counts) {
        fputcsv(STDOUT, [$method, $domain, $uri, '', 0, '', ''], ';', '"', '');
        continue;
    }
    $category = match (true) {
        min(array_keys($counts)) < 300 => 'with2xx',
        min(array_keys($counts)) < 400 => 'with3xxNo2xx',
        default => 'only4xx5xx',
    };
    $totals[$category] = ($totals[$category] ?? 0) + 1;
    fputcsv(STDOUT, [$method, $domain, $uri, implode(',', array_keys($counts)), array_sum($counts), ...$examples[$key]], ';', '"', '');
}
$totals['registrations'] = count($registration);
$totals['withAnyVerb'] = array_sum(array_map('max', $registration));
$totals['withAllVerbs'] = array_sum(array_map('min', $registration));
$totals['distinctActions'] = count($actions);
$totals['actionsOnMatchedRoutes'] = array_sum($actions);
$totals['outsideInventory'] = $outside;
ksort($cases);
$totals['casesWithoutRequests'] = array_keys(array_filter($cases, fn ($hit) => ! $hit));
$totals['verbs'] = $byVerb;
fwrite(STDERR, json_encode($totals, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL);
