<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('club_membership_pauses')) {
            return;
        }

        Schema::create('club_membership_pauses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('club_external_member_id')->nullable()->constrained('club_external_members')->nullOnDelete();
            $table->foreignId('membership_request_id')->nullable()->constrained('club_membership_requests')->nullOnDelete();
            $table->date('paused_from');
            $table->date('paused_until');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['club_id', 'user_id', 'paused_from', 'paused_until'], 'cmp_club_user_period_idx');
            $table->index(['club_id', 'club_external_member_id', 'paused_from', 'paused_until'], 'cmp_club_ext_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_membership_pauses');
    }
};
