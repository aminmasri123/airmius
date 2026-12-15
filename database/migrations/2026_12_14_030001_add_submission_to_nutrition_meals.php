<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_meals', function (Blueprint $table) {
            $table->char('submission_id', 32)->nullable();
            $table->char('submission_hash', 64)->nullable();
            $table->unique(['user_id', 'submission_id']);
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_meals', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'submission_id']);
            $table->dropColumn(['submission_id', 'submission_hash']);
        });
    }
};
