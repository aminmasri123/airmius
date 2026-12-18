<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table): void {
            $table->string('system_key', 100)->nullable()->after('name');
            $table->boolean('is_custom_name')->default(false)->after('system_key');
            $table->string('audience', 32)->default('club_members')->after('is_custom_name');

            $table->index(['club_id', 'system_key'], 'folders_club_system_key_index');
            $table->index(['user_id', 'system_key'], 'folders_user_system_key_index');
            $table->index(['club_id', 'audience'], 'folders_club_audience_index');
        });
    }

    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table): void {
            $table->dropIndex('folders_club_system_key_index');
            $table->dropIndex('folders_user_system_key_index');
            $table->dropIndex('folders_club_audience_index');
            $table->dropColumn(['system_key', 'is_custom_name', 'audience']);
        });
    }
};
