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

$files = [];
foreach (['tests/Unit', 'tests/Feature'] as $dir) {
    $fullDir = $root.'/'.$dir;
    if (! is_dir($fullDir)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $files[] = $relative;
        }
    }
}

sort($files, SORT_STRING);

$selected = [];
foreach ($files as $idx => $relativePath) {
    if (($idx % $totalShards) === ($shardIndex - 1)) {
        $selected[] = $relativePath;
    }
}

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

fwrite(STDOUT, sprintf("Generated %s with %d/%d test files (shard %d of %d).\n", $outputPath, count($selected), count($files), $shardIndex, $totalShards));
