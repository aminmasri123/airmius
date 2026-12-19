<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_announcements', function (Blueprint $table): void {
            if (! Schema::hasColumn('club_announcements', 'priority')) {
                $table->string('priority', 20)->default('normal')->after('content_type');
            }
            if (! Schema::hasColumn('club_announcements', 'requires_read_confirmation')) {
                $table->boolean('requires_read_confirmation')->default(false)->after('priority');
            }
            if (! Schema::hasColumn('club_announcements', 'include_guardians')) {
                $table->boolean('include_guardians')->default(false)->after('requires_read_confirmation');
            }
            if (! Schema::hasColumn('club_announcements', 'last_reminded_at')) {
                $table->timestamp('last_reminded_at')->nullable()->after('notified_at');
            }
        });

        Schema::table('club_surveys', function (Blueprint $table): void {
            if (! Schema::hasColumn('club_surveys', 'allow_multiple')) {
                $table->boolean('allow_multiple')->default(false)->after('quorum');
            }
            if (! Schema::hasColumn('club_surveys', 'is_anonymous')) {
                $table->boolean('is_anonymous')->default(false)->after('allow_multiple');
            }
            if (! Schema::hasColumn('club_surveys', 'results_visibility')) {
                $table->string('results_visibility', 24)->default('always')->after('is_anonymous');
            }
            if (! Schema::hasColumn('club_surveys', 'allow_vote_change')) {
                $table->boolean('allow_vote_change')->default(false)->after('results_visibility');
            }
        });

        Schema::table('club_survey_votes', function (Blueprint $table): void {
            $table->dropUnique(['club_survey_id', 'user_id']);
            $table->unique(
                ['club_survey_id', 'user_id', 'club_survey_option_id'],
                'club_survey_votes_survey_user_option_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('club_survey_votes', function (Blueprint $table): void {
            $table->dropUnique('club_survey_votes_survey_user_option_unique');
            $table->unique(['club_survey_id', 'user_id']);
        });

        Schema::table('club_surveys', function (Blueprint $table): void {
            foreach (['allow_vote_change', 'results_visibility', 'is_anonymous', 'allow_multiple'] as $column) {
                if (Schema::hasColumn('club_surveys', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('club_announcements', function (Blueprint $table): void {
            foreach (['last_reminded_at', 'include_guardians', 'requires_read_confirmation', 'priority'] as $column) {
                if (Schema::hasColumn('club_announcements', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
