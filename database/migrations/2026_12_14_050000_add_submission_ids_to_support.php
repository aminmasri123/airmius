<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->char('submission_id', 32)->nullable();
            $table->char('submission_hash', 64)->nullable();
            $table->unique(['user_id', 'submission_id'], 'support_ticket_submission');
        });

        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->char('submission_id', 32)->nullable();
            $table->unique(['support_ticket_id', 'user_id', 'submission_id'], 'support_message_submission');
        });
    }

    public function down(): void
    {
        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->dropUnique('support_message_submission');
            $table->dropColumn('submission_id');
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropUnique('support_ticket_submission');
            $table->dropColumn(['submission_id', 'submission_hash']);
        });
    }
};
