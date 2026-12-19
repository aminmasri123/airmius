<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_fees', function (Blueprint $table): void {
            if (! Schema::hasColumn('team_fees', 'cancel_reason')) {
                $table->string('cancel_reason', 500)->nullable()->after('note');
            }
        });
    }

    public function down(): void
    {
        Schema::table('team_fees', function (Blueprint $table): void {
            if (Schema::hasColumn('team_fees', 'cancel_reason')) {
                $table->dropColumn('cancel_reason');
            }
        });
    }
};
