<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('clubs') && ! Schema::hasColumn('clubs', 'team_join_mode')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->string('team_join_mode', 32)->default('approval_required');
            });
        }

        if (Schema::hasTable('teams') && ! Schema::hasColumn('teams', 'join_mode')) {
            Schema::table('teams', function (Blueprint $table) {
                $table->string('join_mode', 32)->default('inherit_club');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('teams') && Schema::hasColumn('teams', 'join_mode')) {
            Schema::table('teams', function (Blueprint $table) {
                $table->dropColumn('join_mode');
            });
        }

        if (Schema::hasTable('clubs') && Schema::hasColumn('clubs', 'team_join_mode')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->dropColumn('team_join_mode');
            });
        }
    }
};
