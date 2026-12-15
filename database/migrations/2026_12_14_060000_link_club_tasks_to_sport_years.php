<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_tasks', function (Blueprint $table) {
            $table->foreignId('sport_year_period_id')->nullable()->constrained('club_year_periods')->restrictOnDelete();
            $table->index(['club_id', 'sport_year_period_id']);
        });
    }

    public function down(): void
    {
        Schema::table('club_tasks', function (Blueprint $table) {
            $table->dropIndex(['club_id', 'sport_year_period_id']);
            $table->dropConstrainedForeignId('sport_year_period_id');
        });
    }
};
