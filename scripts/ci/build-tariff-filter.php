<?php

declare(strict_types=1);

if ($argc < 3) {
    fwrite(STDERR, "Usage: php scripts/ci/build-tariff-filter.php <half-1-based> <total-halves>\n");
    exit(1);
}

$half = (int) $argv[1];
$total = (int) $argv[2];

if ($half < 1 || $total < 1 || $half > $total) {
    fwrite(STDERR, "Invalid arguments: half={$half}, total={$total}\n");
    exit(1);
}

$file = dirname(__DIR__, 2).'/tests/Feature/TariffAccountAccessTest.php';
$contents = file_get_contents($file);
if ($contents === false) {
    fwrite(STDERR, "Unable to read {$file}\n");
    exit(1);
}

preg_match_all('/public\s+function\s+(test_[A-Za-z0-9_]+)\s*\(/', $contents, $matches);
$methods = array_values(array_unique($matches[1]));
sort($methods, SORT_STRING);

$selected = [];
foreach ($methods as $idx => $method) {
    if (($idx % $total) === ($half - 1)) {
        $selected[] = preg_quote($method, '/');
    }
}

if ($selected === []) {
    fwrite(STDERR, "No test methods matched for half {$half}/{$total}.\n");
    exit(1);
}

fwrite(STDOUT, '/^('.implode('|', $selected).')( with data set .*)?$/');
