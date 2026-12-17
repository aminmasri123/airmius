<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('training_exercises', 'is_global')) {
            Schema::table('training_exercises', function (Blueprint $table) {
                $table->boolean('is_global')->default(false)->after('team_id');
                $table->index(['is_global', 'is_active'], 'training_exercises_global_active_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('training_exercises', 'is_global')) {
            Schema::table('training_exercises', function (Blueprint $table) {
                $table->dropIndex('training_exercises_global_active_idx');
                $table->dropColumn('is_global');
            });
        }
    }
};
