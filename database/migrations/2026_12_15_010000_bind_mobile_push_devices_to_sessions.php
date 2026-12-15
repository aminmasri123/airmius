<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_device_tokens', function (Blueprint $table) {
            // Keep the original login reference even on revocation. A missing login or
            // a legacy registration without a reference cannot receive notifications.
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('mobile_device_tokens', function (Blueprint $table) {
            $table->dropIndex(['personal_access_token_id']);
            $table->dropColumn('personal_access_token_id');
        });
    }
};
