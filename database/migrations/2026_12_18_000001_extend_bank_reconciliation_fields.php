<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $table->foreignId('finance_entry_id')
                    ->nullable()
                    ->after('payment_id')
                    ->constrained('club_finance_entries')
                    ->nullOnDelete();
            }
        });

        Schema::table('club_money_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('club_money_accounts', 'csv_mapping')) {
                $table->json('csv_mapping')->nullable()->after('bic');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bank_transactions', function (Blueprint $table) {
            if (Schema::hasColumn('bank_transactions', 'finance_entry_id')) {
                $table->dropConstrainedForeignId('finance_entry_id');
            }
        });

        Schema::table('club_money_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('club_money_accounts', 'csv_mapping')) {
                $table->dropColumn('csv_mapping');
            }
        });
    }
};
