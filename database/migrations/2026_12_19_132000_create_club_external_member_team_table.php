<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_external_member_team', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('club_external_member_id')->constrained('club_external_members')->cascadeOnDelete();
            $table->string('role')->default('Player');
            $table->timestamps();

            $table->unique(['team_id', 'club_external_member_id'], 'team_external_member_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_external_member_team');
    }
};
