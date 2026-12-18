<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('club_dunning_rules')) {
            return;
        }

        Schema::table('club_dunning_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('club_dunning_rules', 'level')) {
                $table->unsignedTinyInteger('level')->default(1);
            }
            if (! Schema::hasColumn('club_dunning_rules', 'days_overdue')) {
                $table->unsignedSmallInteger('days_overdue')->default(7);
            }
            if (! Schema::hasColumn('club_dunning_rules', 'grace_days')) {
                $table->unsignedSmallInteger('grace_days')->default(7);
            }
            if (! Schema::hasColumn('club_dunning_rules', 'fee_amount')) {
                $table->decimal('fee_amount', 10, 2)->default(0);
            }
            if (! Schema::hasColumn('club_dunning_rules', 'message_template')) {
                $table->text('message_template')->nullable();
            }
            if (! Schema::hasColumn('club_dunning_rules', 'created_by')) {
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('club_dunning_rules')) {
            return;
        }

        Schema::table('club_dunning_rules', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['level', 'days_overdue', 'grace_days', 'fee_amount', 'message_template'],
                fn (string $column) => Schema::hasColumn('club_dunning_rules', $column),
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
