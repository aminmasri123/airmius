<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_push_deliveries', function (Blueprint $table) {
            // Immutable login at queue time, not the current login of the device.
            // There is no reliable way to infer this for existing deliveries.
            $table->unsignedBigInteger('personal_access_token_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mobile_push_deliveries', function (Blueprint $table) {
            $table->dropColumn('personal_access_token_id');
        });
    }
};
