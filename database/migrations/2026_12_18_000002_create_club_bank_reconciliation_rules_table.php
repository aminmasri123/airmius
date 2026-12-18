<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('club_bank_reconciliation_rules')) {
            Schema::create('club_bank_reconciliation_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('club_id')->constrained()->cascadeOnDelete();
                $table->string('match_field', 32)->default('debtor_name'); // debtor_iban | debtor_name | purpose_keyword
                $table->string('match_value', 190);
                $table->string('direction', 16)->default('both'); // income | expense | both
                $table->string('action', 32)->default('finance_entry'); // finance_entry | ignore
                $table->string('category', 120)->nullable();
                $table->string('tax_sphere', 40)->nullable();
                $table->string('title_template', 180)->nullable();
                $table->unsignedInteger('hits_count')->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['club_id', 'match_field']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('club_bank_reconciliation_rules');
    }
};
