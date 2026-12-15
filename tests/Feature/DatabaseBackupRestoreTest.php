<?php

namespace Tests\Feature;

use App\Services\DeletionRecoveryLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class DatabaseBackupRestoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'airmius_backup.encryption_enabled' => false,
            'airmius_backup.encryption_key' => base64_encode(random_bytes(32)),
        ]);
    }

    public function test_sqlite_database_backup_can_be_restored_and_read(): void
    {
        Storage::fake('local');

        $directory = sys_get_temp_dir().'/airmius-backup-restore-'.uniqid('', true);
        File::ensureDirectoryExists($directory);

        $source = $directory.'/source.sqlite';
        $target = $directory.'/restored.sqlite';
        touch($source);

        $originalDefault = config('database.default');
        $originalSqliteDatabase = config('database.connections.sqlite.database');

        try {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $source,
            ]);

            DB::purge('sqlite');
            DB::statement('create table backup_probe (id integer primary key, name varchar(255) not null)');
            DB::table('backup_probe')->insert(['id' => 7, 'name' => 'restore-ok']);

            $this->artisan('airmius:backup-database', [
                '--disk' => 'local',
                '--path' => 'backups/database/test.sqlite',
            ])->assertExitCode(0);

            Storage::disk('local')->assertExists('backups/database/test.sqlite');
            Storage::disk('local')->assertExists('backups/database/test.sqlite.json');
            $manifest = json_decode(Storage::disk('local')->get('backups/database/test.sqlite.json'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('airmius.database-backup.v3', $manifest['schema']);
            $this->assertSame(24, $manifest['operations']['rpo_hours']);
            $this->assertSame(4, $manifest['operations']['rto_hours']);
            $this->assertSame('DevOps / SRE', $manifest['operations']['responsible_role']);
            $this->assertTrue($manifest['operations']['encryption_at_rest_required']);
            $this->assertTrue($manifest['operations']['restore_drill_required']);

            $this->artisan('airmius:restore-database', [
                'backup' => 'backups/database/test.sqlite',
                '--disk' => 'local',
                '--target' => $target,
            ])->assertExitCode(0);

            $pdo = new PDO('sqlite:'.$target);
            $row = $pdo->query('select id, name from backup_probe limit 1')->fetch(PDO::FETCH_ASSOC);

            $this->assertSame(7, (int) $row['id']);
            $this->assertSame('restore-ok', $row['name']);
        } finally {
            DB::purge('sqlite');
            config([
                'database.default' => $originalDefault,
                'database.connections.sqlite.database' => $originalSqliteDatabase,
            ]);
            File::deleteDirectory($directory);
        }
    }

    public function test_encrypted_sqlite_backup_can_be_restored(): void
    {
        Storage::fake('local');
        $directory = sys_get_temp_dir().'/airmius-encrypted-backup-'.uniqid('', true);
        File::ensureDirectoryExists($directory);
        $source = $directory.'/source.sqlite';
        $target = $directory.'/restored.sqlite';
        touch($source);
        $originalDefault = config('database.default');
        $originalSqliteDatabase = config('database.connections.sqlite.database');

        try {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $source,
                'airmius_backup.encryption_enabled' => true,
                'airmius_backup.encryption_key' => base64_encode(random_bytes(32)),
            ]);
            DB::purge('sqlite');
            DB::statement('create table encrypted_probe (id integer primary key, value varchar(255) not null)');
            DB::table('encrypted_probe')->insert(['id' => 1, 'value' => 'secret-ok']);

            $this->artisan('airmius:backup-database', [
                '--disk' => 'local', '--path' => 'backups/database/encrypted.sqlite',
            ])->assertExitCode(0);
            Storage::disk('local')->assertExists('backups/database/encrypted.sqlite.enc');
            $raw = Storage::disk('local')->get('backups/database/encrypted.sqlite.enc');
            $this->assertStringNotContainsString('secret-ok', $raw);

            $this->artisan('airmius:restore-database', [
                'backup' => 'backups/database/encrypted.sqlite.enc', '--disk' => 'local', '--target' => $target,
            ])->assertExitCode(0);
            $pdo = new PDO('sqlite:'.$target);
            $this->assertSame('secret-ok', $pdo->query('select value from encrypted_probe')->fetchColumn());
        } finally {
            DB::purge('sqlite');
            config([
                'database.default' => $originalDefault,
                'database.connections.sqlite.database' => $originalSqliteDatabase,
                'airmius_backup.encryption_enabled' => false,
                'airmius_backup.encryption_key' => null,
            ]);
            File::deleteDirectory($directory);
        }
    }

    public function test_encrypted_restore_includes_committed_wal_changes_and_keeps_source_separate(): void
    {
        $disk = Storage::fake('drill');
        $source = $disk->path('source.sqlite');
        $target = $disk->path('separate.sqlite');
        $writer = new PDO('sqlite:'.$source);
        $writer->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
        $writer->exec("INSERT INTO teams VALUES (1, 'West')");
        $this->assertSame('wal', $writer->query('PRAGMA journal_mode=WAL')->fetchColumn());
        $writer->exec('PRAGMA wal_autocheckpoint=0');
        $writer->exec("INSERT INTO teams VALUES (2, 'Nord')");
        $writer->exec("UPDATE teams SET title = 'Süd' WHERE id = 1");
        $this->assertFileExists($source.'-wal');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $source,
            'airmius_backup.encryption_enabled' => true,
        ]);
        DB::purge('sqlite');

        $this->artisan('airmius:backup-database', [
            '--disk' => 'drill', '--path' => 'snapshot.sqlite',
        ])->assertSuccessful();
        $writer->exec("INSERT INTO teams VALUES (3, 'Später')");
        $this->artisan('airmius:restore-database', [
            'backup' => 'snapshot.sqlite.enc', '--disk' => 'drill', '--target' => $target,
        ])->assertSuccessful();
        $reader = new PDO('sqlite:'.$target);
        $this->assertSame('ok', $reader->query('PRAGMA integrity_check')->fetchColumn());
        $this->assertSame(['Süd', 'Nord'], $reader->query('SELECT title FROM teams ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(3, (int) $writer->query('SELECT COUNT(*) FROM teams')->fetchColumn());
        $writer = null;

        $this->artisan('airmius:restore-database', [
            'backup' => $disk->path('snapshot.sqlite.enc'), '--disk' => 'drill',
            '--target' => $disk->path('absolute.sqlite'),
        ])->assertSuccessful();
        $this->assertSame(hash_file('sha256', $target), hash_file('sha256', $disk->path('absolute.sqlite')));
        $this->artisan('airmius:restore-database', [
            'backup' => 'snapshot.sqlite.enc', '--disk' => 'drill', '--target' => $source, '--force' => true,
        ])->assertFailed();
        $this->assertSame(3, (int) (new PDO('sqlite:'.$source))->query('SELECT COUNT(*) FROM teams')->fetchColumn());
    }

    public function test_failed_backup_writes_are_reported_for_the_data_and_the_manifest(): void
    {
        $disk = Storage::fake('drill');
        $source = $disk->path('test.sqlite');
        (new PDO('sqlite:'.$source))->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY)');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $source]);
        DB::purge('sqlite');
        foreach ([false, true] as $canWriteData) {
            $storage = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
            $storage->shouldReceive('put')->once()->with('test.sqlite', \Mockery::type('resource'))->andReturn($canWriteData);
            if ($canWriteData) {
                $storage->shouldReceive('put')->once()->with('test.sqlite.json', \Mockery::type('string'))->andReturn(false);
            }
            Storage::set('unavailable', $storage);
            $this->artisan('airmius:backup-database', [
                '--disk' => 'unavailable', '--path' => 'test.sqlite',
            ])->assertFailed();
        }
    }

    public function test_a_verified_hash_alone_does_not_make_an_sql_dump_a_sqlite_database(): void
    {
        $disk = Storage::fake('drill');
        $data = "SELECT 1;\n";
        $disk->put('dump.sql', $data);
        foreach (['mysql', 'sqlite'] as $driver) {
            $disk->put('dump.sql.json', json_encode([
                'schema' => 'airmius.database-backup.v3',
                'database' => ['driver' => $driver],
                'backup' => ['sha256' => hash('sha256', $data)],
            ], JSON_THROW_ON_ERROR));
            $this->artisan('airmius:restore-database', [
                'backup' => 'dump.sql', '--disk' => 'drill', '--target' => $disk->path('target.sqlite'),
            ])->assertFailed();
            $disk->assertMissing('target.sqlite');
        }
    }

    public function test_native_mariadb_uses_the_sql_dump_format_and_refuses_the_source_as_a_target(): void
    {
        $disk = Storage::fake('drill');
        config([
            'database.default' => 'mariadb',
            'database.connections.mariadb' => ['driver' => 'mariadb', 'database' => 'qa_source'],
            'airmius_backup.path' => 'snapshots',
        ]);
        $command = new class extends \App\Console\Commands\CreateDatabaseBackup
        {
            protected function dumpMysql(string $connection, string $target): string
            {
                file_put_contents($target, 'SELECT 1;');

                return config("database.connections.{$connection}.database");
            }
        };
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->registerCommand($command);

        $this->artisan('airmius:backup-database', ['--disk' => 'drill'])->assertSuccessful();
        $objects = array_values(preg_grep('/\.sql$/', $disk->files('snapshots')));
        $this->assertCount(1, $objects);
        $manifest = json_decode($disk->get($objects[0].'.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('mariadb', $manifest['database']['driver']);
        $this->assertSame('qa_source', $manifest['database']['source']);
        $this->artisan('airmius:restore-database', [
            'backup' => $objects[0], '--disk' => 'drill', '--target-database' => 'qa_source', '--force' => true,
        ])->expectsOutputToContain('Refusing to restore')->assertFailed();
    }

    public function test_backup_pruning_removes_only_expired_database_backup_objects(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/database/expired.sql', 'old');
        Storage::disk('local')->put('backups/database/current.sql', 'new');
        touch(Storage::disk('local')->path('backups/database/expired.sql'), now()->subDays(31)->getTimestamp());

        $this->artisan('airmius:prune-database-backups', ['--disk' => 'local', '--days' => 30])
            ->assertExitCode(0);

        Storage::disk('local')->assertMissing('backups/database/expired.sql');
        Storage::disk('local')->assertExists('backups/database/current.sql');
    }

    public function test_pruning_refuses_the_storage_root_and_an_invalid_retention_period(): void
    {
        $disk = Storage::fake('pruning');
        $disk->put('unrelated.txt', 'keep');
        touch($disk->path('unrelated.txt'), now()->subDays(31)->getTimestamp());
        foreach (['/', '.', 'backups/..', '\\'] as $path) {
            $this->artisan('airmius:prune-database-backups', [
                '--disk' => 'pruning', '--path' => $path,
            ])->assertFailed();
            $disk->assertExists('unrelated.txt');
        }
        $this->artisan('airmius:prune-database-backups', [
            '--disk' => 'pruning', '--days' => '0',
        ])->assertFailed();
    }

    public function test_pruning_reports_failed_deletions_and_never_deletes_in_dry_run(): void
    {
        $path = 'backups/database/expired.sql.enc';
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('allFiles')->twice()->with('backups/database')->andReturn([$path]);
        $disk->shouldReceive('lastModified')->twice()->with($path)->andReturn(now()->subDays(31)->getTimestamp());
        $disk->shouldReceive('delete')->once()->with([$path])->andReturn(false);
        Storage::set('unavailable', $disk);
        $options = ['--disk' => 'unavailable', '--path' => 'backups/database', '--days' => 30];
        $this->artisan('airmius:prune-database-backups', $options + ['--dry-run' => true])
            ->expectsOutput($path)->assertSuccessful();
        $this->artisan('airmius:prune-database-backups', $options)->assertFailed();
    }

    public function test_restore_requires_explicit_absolute_target(): void
    {
        $this->artisan('airmius:restore-database', [
            'backup' => 'backups/database/test.sqlite',
        ])->assertExitCode(1);
    }

    public function test_restore_rejects_a_backup_without_a_verifiable_manifest(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/database/unverified.sqlite', 'unverified');
        $target = sys_get_temp_dir().'/airmius-unverified-'.uniqid().'.sqlite';

        $this->artisan('airmius:restore-database', [
            'backup' => 'backups/database/unverified.sqlite',
            '--disk' => 'local',
            '--target' => $target,
        ])->assertExitCode(1);

        $this->assertFileDoesNotExist($target);
    }

    public function test_restore_refuses_to_pass_when_backup_resurrects_a_deleted_account(): void
    {
        Storage::fake('local');
        config([
            'airmius_backup.deletion_ledger_enabled' => true,
            'airmius_backup.deletion_ledger_disk' => 'local',
            'airmius_backup.deletion_ledger_path' => 'backups/privacy-deletions',
        ]);
        $directory = sys_get_temp_dir().'/airmius-backup-ledger-'.uniqid('', true);
        File::ensureDirectoryExists($directory);
        $source = $directory.'/source.sqlite';
        $target = $directory.'/restored.sqlite';
        touch($source);
        $originalDefault = config('database.default');
        $originalSqliteDatabase = config('database.connections.sqlite.database');
        try {
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $source]);
            DB::purge('sqlite');
            DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, created_at TEXT)');
            DB::table('users')->insert(['id' => 34, 'created_at' => '2026-10-01 10:00:00']);
            $this->artisan('airmius:backup-database', [
                '--disk' => 'local', '--path' => 'backups/database/old.sqlite',
            ])->assertExitCode(0);

            $ledger = app(DeletionRecoveryLedger::class);
            $ledger->complete($ledger->prepare('user', 34, '2026-10-01 10:00:00'));
            $this->artisan('airmius:restore-database', [
                'backup' => 'backups/database/old.sqlite', '--disk' => 'local', '--target' => $target,
            ])->assertExitCode(1);
            $this->assertTrue(File::exists($target));
        } finally {
            DB::purge('sqlite');
            config(['database.default' => $originalDefault, 'database.connections.sqlite.database' => $originalSqliteDatabase]);
            File::deleteDirectory($directory);
        }
    }
}
