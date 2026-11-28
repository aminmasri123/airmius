<?php

$root = $argv[1] ?? '';
if ($root !== '/home/u270834523/domains/airmius.com/public_html/airmius') {
    throw new RuntimeException('Unexpected application root.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$environment = file_get_contents($root.'/.env');
$values = Dotenv\Dotenv::parse($environment);
$encoded = (string) ($values['BACKUP_ENCRYPTION_KEY'] ?? '');
if ($encoded === '') {
    $encoded = base64_encode(random_bytes(32));
    $line = 'BACKUP_ENCRYPTION_KEY='.$encoded;
    $environment = preg_match('/^BACKUP_ENCRYPTION_KEY=/m', $environment)
        ? preg_replace('/^BACKUP_ENCRYPTION_KEY=.*$/m', $line, $environment)
        : rtrim($environment).PHP_EOL.$line.PHP_EOL;
    if (file_put_contents($root.'/.env', $environment, LOCK_EX) === false) {
        throw new RuntimeException('Could not persist backup encryption configuration.');
    }
    echo "Missing backup encryption key initialized privately.\n";
}
$decoded = base64_decode($encoded, true);
if ($decoded === false || strlen($decoded) !== 32) {
    throw new RuntimeException('Existing nonempty backup key is invalid; it was preserved.');
}
$_ENV['BACKUP_ENCRYPTION_KEY'] = $encoded;
$_SERVER['BACKUP_ENCRYPTION_KEY'] = $encoded;
Illuminate\Support\Facades\Artisan::call('config:cache');
config(['airmius_backup.encryption_key' => $encoded]);
$exit = Illuminate\Support\Facades\Artisan::call('airmius:backup-database');
echo Illuminate\Support\Facades\Artisan::output();
exit($exit);
