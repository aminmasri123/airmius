<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

// Loaded by the isolated, two-worker browser fixture only. Pause each real
// transaction after its first locked read to ensure both snapshots overlap.
$capacityRoot = realpath(dirname(__DIR__, 2)).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR;
$capacityDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$capacityDb = realpath((string) config('database.connections.sqlite.database'));
if (PHP_SAPI !== 'cli-server' || getenv('AIRMIUS_BROWSER_QA_CAPACITY') !== '1'
    || getenv('APP_ENV') !== 'browser-qa' || ! app()->environment('browser-qa')
    || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
    || ! in_array($capacityDir, [$capacityRoot.'browser-qa', $capacityRoot.'qa15-nutrition'], true)
    || $capacityDb !== $capacityDir.DIRECTORY_SEPARATOR.'airmius.sqlite' || ! is_file($capacityDb)) {
    throw new RuntimeException('Expected an isolated SQLite capacity fixture.');
}

$pair = $_SERVER['HTTP_X_QA_PAIR'] ?? '';
$lane = $_SERVER['HTTP_X_QA_LANE'] ?? '';
if (! preg_match('/^[a-f0-9]{24}$/D', $pair) || ! in_array($lane, ['a', 'b'], true)
    || $_SERVER['REQUEST_METHOD'] !== 'POST'
    || ! preg_match('#^/(rides|events)/\d+/(join|requests/\d+/approve)$#D', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), $action)) {
    throw new RuntimeException('Unexpected capacity rendezvous.');
}

$table = $action[1];
$prefix = $capacityDir.DIRECTORY_SEPARATOR.'capacity-'.$pair.'-';
$arrived = false;
DB::listen(function (QueryExecuted $query) use ($table, $prefix, $lane, &$arrived): void {
    if ($arrived || $query->connection->transactionLevel() < 1
        || ! str_contains($query->sql, 'from "'.$table.'"')) {
        return;
    }

    $arrived = true;
    $peer = $prefix.($lane === 'a' ? 'b' : 'a');
    file_put_contents($prefix.$lane, (string) getmypid(), LOCK_EX);
    $deadline = microtime(true) + 10;
    do {
        clearstatcache(true, $peer);
        if (is_file($peer) && ($pid = (int) file_get_contents($peer)) > 0 && $pid !== getmypid()) {
            header('X-QA-Reader: '.getmypid());
            header('X-QA-Peer: '.$pid);

            return;
        }
        usleep(10000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException('The other database reader did not arrive.');
});
