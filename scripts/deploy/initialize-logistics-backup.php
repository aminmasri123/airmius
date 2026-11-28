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
$backupPath = 'backups/database/logistics-preflight-'.gmdate('Ymd-His').'.sql';
$exit = Illuminate\Support\Facades\Artisan::call('airmius:backup-database', ['--path' => $backupPath]);
echo Illuminate\Support\Facades\Artisan::output();
if ($exit === 0) {
    $disk = Illuminate\Support\Facades\Storage::disk(config('airmius_backup.disk'));
    $manifest = json_decode($disk->get($backupPath.'.enc.json'), true, flags: JSON_THROW_ON_ERROR);
    $encrypted = tempnam(sys_get_temp_dir(), 'logistics-backup-check-');
    $plaintext = tempnam(sys_get_temp_dir(), 'logistics-backup-plain-');
    try {
        file_put_contents($encrypted, $disk->get($backupPath.'.enc'));
        if (!hash_equals($manifest['backup']['sha256'], hash_file('sha256', $encrypted))) {
            throw new RuntimeException('Stored backup checksum mismatch.');
        }
        app(App\Services\BackupEncryptionService::class)->decrypt($encrypted, $plaintext);
        if (!hash_equals($manifest['backup']['plaintext_sha256'], hash_file('sha256', $plaintext))) {
            throw new RuntimeException('Decrypted backup checksum mismatch.');
        }
        echo "Encrypted backup readback and decryption verified.\n";
        foreach (['marketplace_product_inventories', 'commerce_cart_items'] as $table) {
            $indexes = Illuminate\Support\Facades\DB::select('SHOW INDEX FROM '.$table);
            foreach ($indexes as $index) {
                echo $table.' index '.$index->Key_name.' column '.$index->Column_name.PHP_EOL;
            }
        }
    } finally {
        @unlink($encrypted);
        @unlink($plaintext);
    }
}
exit($exit);
