<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table) {
            $table->string('contract_file_path')->nullable();
            $table->string('contract_file_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sponsors', fn (Blueprint $table) => $table->dropColumn(['contract_file_path', 'contract_file_name']));
    }
};
