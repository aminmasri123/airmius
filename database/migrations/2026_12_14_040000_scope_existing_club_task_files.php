<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('files')
            ->where('audience', 'club_members')
            ->whereIn('id', DB::table('club_task_attachments')->select('file_id'))
            ->update(['audience' => 'club_task']);
    }

    public function down(): void
    {
        // Never widen the audience of files whose task link was removed.
        DB::table('files')
            ->where('audience', 'club_task')
            ->whereIn('id', DB::table('club_task_attachments')->select('file_id'))
            ->update(['audience' => 'club_members']);
    }
};
