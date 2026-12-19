<?php

use App\Support\TeamRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            if (! Schema::hasColumn('team_user', 'roles')) {
                $table->json('roles')->nullable()->after('role');
            }
        });

        DB::table('team_user')
            ->select(['team_id', 'user_id', 'role'])
            ->orderBy('team_id')
            ->get()
            ->each(function ($membership) {
                $roles = TeamRoles::normalize($membership->role, []);

                DB::table('team_user')
                    ->where('team_id', $membership->team_id)
                    ->where('user_id', $membership->user_id)
                    ->update(['roles' => json_encode($roles)]);
            });
    }

    public function down(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            if (Schema::hasColumn('team_user', 'roles')) {
                $table->dropColumn('roles');
            }
        });
    }
};
