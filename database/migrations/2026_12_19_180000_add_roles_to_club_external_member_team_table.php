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
        Schema::table('club_external_member_team', function (Blueprint $table) {
            if (! Schema::hasColumn('club_external_member_team', 'roles')) {
                $table->json('roles')->nullable()->after('role');
            }
        });

        DB::table('club_external_member_team')
            ->select(['id', 'role', 'roles'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    if ($row->roles !== null) {
                        continue;
                    }

                    $roles = TeamRoles::normalize($row->role, []);
                    DB::table('club_external_member_team')
                        ->where('id', $row->id)
                        ->update(['roles' => json_encode($roles)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('club_external_member_team', function (Blueprint $table) {
            if (Schema::hasColumn('club_external_member_team', 'roles')) {
                $table->dropColumn('roles');
            }
        });
    }
};
