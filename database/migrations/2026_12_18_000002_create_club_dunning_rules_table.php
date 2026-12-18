<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('club_dunning_rules')) {
            return;
        }

        Schema::create('club_dunning_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedSmallInteger('days_overdue')->default(7);
            $table->unsignedSmallInteger('grace_days')->default(7);
            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('message_template')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['club_id', 'level', 'is_active'], 'cdr_club_level_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_dunning_rules');
    }
};
