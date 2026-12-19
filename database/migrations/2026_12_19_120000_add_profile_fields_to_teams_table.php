<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            if (! Schema::hasColumn('teams', 'description')) {
                $table->text('description')->nullable()->after('sport_type');
            }

            if (! Schema::hasColumn('teams', 'visibility')) {
                $table->string('visibility', 24)->default('club')->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            if (Schema::hasColumn('teams', 'visibility')) {
                $table->dropColumn('visibility');
            }

            if (Schema::hasColumn('teams', 'description')) {
                $table->dropColumn('description');
            }
        });
    }
};
