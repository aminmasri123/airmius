<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PushSessionMigrationTest extends TestCase
{
    public function test_upgrading_a_populated_push_queue_preserves_records_without_guessing_a_login(): void
    {
        config(['database.connections.push_upgrade' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);

        try {
            DB::usingConnection('push_upgrade', function () {
                foreach (['users', 'notifications'] as $table) {
                    Schema::create($table, fn (Blueprint $t) => $t->id());
                    DB::table($table)->insert(['id' => 1]);
                }
                (require database_path('migrations/2026_06_03_000001_create_mobile_device_tokens_table.php'))->up();
                (require database_path('migrations/2026_06_03_000002_create_mobile_push_deliveries_table.php'))->up();
                (require database_path('migrations/2026_07_20_000001_add_retry_fields_to_mobile_push_deliveries.php'))->up();

                DB::table('mobile_device_tokens')->insert([
                    'user_id' => 1, 'device_id' => 'phone', 'token' => 'synthetic', 'token_hash' => hash('sha256', 'synthetic'),
                ]);
                foreach (['queued', 'sent'] as $status) {
                    DB::table('mobile_push_deliveries')->insert([
                        'user_id' => 1, 'notification_id' => 1, 'mobile_device_token_id' => 1,
                        'channel' => 'event_reminders', 'provider' => 'fcm', 'status' => $status,
                    ]);
                }
                $read = fn (string $table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
                $tables = ['mobile_device_tokens', 'mobile_push_deliveries'];
                $before = array_map($read, $tables);

                (require database_path('migrations/2026_12_15_010000_bind_mobile_push_devices_to_sessions.php'))->up();
                (require database_path('migrations/2026_12_15_020000_bind_push_deliveries_to_sessions.php'))->up();

                foreach ($tables as $i => $table) {
                    $this->assertSame(
                        array_map(fn ($row) => $row + ['personal_access_token_id' => null], $before[$i]),
                        $read($table)
                    );
                }
            });
        } finally {
            DB::purge('push_upgrade');
        }
    }
}
