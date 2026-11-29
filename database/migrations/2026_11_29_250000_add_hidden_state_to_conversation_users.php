<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_users', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable()->after('cleared_at');
            $table->unsignedBigInteger('hidden_message_id')->nullable()->after('hidden_at')->index();
        });

        DB::table('conversation_users')->whereNotNull('cleared_message_id')->update([
            'hidden_at' => DB::raw('cleared_at'),
            'hidden_message_id' => DB::raw('cleared_message_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('conversation_users', function (Blueprint $table) {
            $table->dropIndex(['hidden_message_id']);
            $table->dropColumn(['hidden_at', 'hidden_message_id']);
        });
    }
};
