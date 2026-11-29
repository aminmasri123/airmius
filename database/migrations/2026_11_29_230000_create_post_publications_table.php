<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('published_at');
            $table->index(['user_id', 'published_at']);
        });

        DB::table('post_publications')->insertUsing(
            ['user_id', 'published_at'],
            DB::table('posts')->select('user_id', 'created_at')
                ->whereNotNull('user_id')->where('created_at', '>', now()->subHours(24)),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('post_publications');
    }
};
