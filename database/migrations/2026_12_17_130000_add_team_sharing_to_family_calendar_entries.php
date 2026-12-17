<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_calendar_entries', function (Blueprint $table): void {
            $table->boolean('shared_with_team')->default(false)->after('club_id');
            $table->foreignId('team_id')->nullable()->after('shared_with_team')->constrained()->nullOnDelete();
            $table->index(['team_id', 'shared_with_team', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('family_calendar_entries', function (Blueprint $table): void {
            $table->dropIndex(['team_id', 'shared_with_team', 'starts_at']);
            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn('shared_with_team');
        });
    }
};
