<?php

declare(strict_types=1);

if ($argc < 4) {
    fwrite(STDERR, "Usage: php scripts/ci/build-phpunit-shard-config.php <shard-index-1-based> <total-shards> <output-xml>\n");
    exit(1);
}

$shardIndex = (int) $argv[1];
$totalShards = (int) $argv[2];
$outputPath = $argv[3];

if ($shardIndex < 1 || $totalShards < 1 || $shardIndex > $totalShards) {
    fwrite(STDERR, "Invalid shard arguments: index={$shardIndex}, total={$totalShards}\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$baseConfigPath = $root.'/phpunit.xml';
$xml = simplexml_load_file($baseConfigPath);
if ($xml === false) {
    fwrite(STDERR, "Unable to parse {$baseConfigPath}\n");
    exit(1);
}

// Executed in dedicated `fast-gates` and `tariff-tests` jobs.
$excludedFiles = [
    'tests/Feature/RouteCaseInventoryTest.php' => true,
    'tests/Feature/LocalizationIntegrityTest.php' => true,
    'tests/Feature/CriticalJourneyContractTest.php' => true,
    'tests/Feature/ReleasePreflightTest.php' => true,
    'tests/Feature/TariffAccountAccessTest.php' => true,
];

$weightedFiles = [];
foreach (['tests/Unit', 'tests/Feature'] as $dir) {
    $fullDir = $root.'/'.$dir;
    if (! is_dir($fullDir)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), 'Test.php')) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
        if (isset($excludedFiles[$relative])) {
            continue;
        }

        $contents = file_get_contents($file->getPathname()) ?: '';
        $testMethods = preg_match_all('/function\s+test_|@test\b|#\[Test\]/', $contents) ?: 1;
        $usesDatabase = str_contains($contents, 'RefreshDatabase') || str_contains($contents, 'DatabaseTransactions');
        $sizeScore = max(1, (int) ceil($file->getSize() / 1024));
        $weight = ($testMethods * 10 + $sizeScore) * ($usesDatabase ? 3 : 1);

        $weightedFiles[] = [
            'path' => $relative,
            'weight' => $weight,
        ];
    }
}

usort($weightedFiles, static function (array $a, array $b): int {
    return ($b['weight'] <=> $a['weight']) ?: strcmp($a['path'], $b['path']);
});

$shardFiles = array_fill(1, $totalShards, []);
$shardWeights = array_fill(1, $totalShards, 0);

foreach ($weightedFiles as $entry) {
    $targetShard = 1;
    for ($s = 2; $s <= $totalShards; $s++) {
        if ($shardWeights[$s] < $shardWeights[$targetShard]) {
            $targetShard = $s;
        }
    }

    $shardFiles[$targetShard][] = $entry['path'];
    $shardWeights[$targetShard] += $entry['weight'];
}

$selected = $shardFiles[$shardIndex];
sort($selected, SORT_STRING);

if ($selected === []) {
    fwrite(STDERR, "Shard {$shardIndex}/{$totalShards} matched zero test files.\n");
    exit(1);
}

unset($xml->testsuites);
$testsuites = $xml->addChild('testsuites');
$suite = $testsuites->addChild('testsuite');
$suite->addAttribute('name', "Shard {$shardIndex} of {$totalShards}");

foreach ($selected as $relativePath) {
    $suite->addChild('file', $relativePath);
}

$dom = new DOMDocument('1.0', 'UTF-8');
$dom->preserveWhiteSpace = false;
$dom->formatOutput = true;
$dom->loadXML($xml->asXML());

if ($dom->save($outputPath) === false) {
    fwrite(STDERR, "Unable to write {$outputPath}\n");
    exit(1);
}

fwrite(
    STDOUT,
    sprintf(
        "Generated %s with %d/%d test files (weight %d, shard %d of %d).\n",
        $outputPath,
        count($selected),
        count($weightedFiles),
        $shardWeights[$shardIndex],
        $shardIndex,
        $totalShards,
    ),
);
