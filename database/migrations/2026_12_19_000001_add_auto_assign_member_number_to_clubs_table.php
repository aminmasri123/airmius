<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            if (! Schema::hasColumn('clubs', 'auto_assign_member_number')) {
                $table->boolean('auto_assign_member_number')->default(false)->after('member_pause_max_months');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clubs', function (Blueprint $table) {
            if (Schema::hasColumn('clubs', 'auto_assign_member_number')) {
                $table->dropColumn('auto_assign_member_number');
            }
        });
    }
};
