<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_users', function (Blueprint $table) {
            $table->timestamp('mute_sort_at')->nullable();
        });
        // Existing active mutes retain their position from deployment onward.
        DB::table('conversation_users')->where('muted_until', '>', now())->update([
            'mute_sort_at' => DB::raw('COALESCE((SELECT MAX(messages.created_at) FROM messages WHERE messages.conversation_id = conversation_users.conversation_id), (SELECT conversations.created_at FROM conversations WHERE conversations.id = conversation_users.conversation_id))'),
        ]);
    }

    public function down(): void
    {
        Schema::table('conversation_users', fn (Blueprint $table) => $table->dropColumn('mute_sort_at'));
    }
};
