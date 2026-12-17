<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clubs', 'normalized_name')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->string('normalized_name', 255)->nullable()->after('name');
            });

            $seen = [];
            DB::table('clubs')
                ->orderByRaw("CASE WHEN verification_status = 'verified' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->select(['id', 'name', 'verification_status'])
                ->chunkById(200, function ($clubs) use (&$seen): void {
                    foreach ($clubs as $club) {
                        if ($club->verification_status === 'rejected') {
                            continue;
                        }

                        $normalized = mb_strtolower(
                            preg_replace('/\s+/u', ' ', trim((string) $club->name)) ?? '',
                            'UTF-8'
                        );

                        if ($normalized === '') {
                            continue;
                        }

                        $stored = isset($seen[$normalized])
                            ? $normalized.'#'.$club->id
                            : $normalized;

                        $seen[$stored] = true;

                        DB::table('clubs')
                            ->where('id', $club->id)
                            ->update(['normalized_name' => $stored]);
                    }
                });

            Schema::table('clubs', function (Blueprint $table) {
                $table->unique('normalized_name', 'clubs_normalized_name_unique');
            });
        }

        if (! Schema::hasTable('club_name_claims')) {
            Schema::create('club_name_claims', function (Blueprint $table) {
                $table->id();
                $table->string('claimed_name', 255);
                $table->string('normalized_name', 255)->index();
                $table->foreignId('existing_club_id')->nullable()->constrained('clubs')->nullOnDelete();
                $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
                $table->string('status', 32)->default('open')->index();
                $table->text('reason');
                $table->string('registry_authority', 160)->nullable();
                $table->string('registry_number', 80)->nullable();
                $table->string('official_club_number', 120)->nullable();
                $table->string('website_url', 500)->nullable();
                $table->string('contact_email', 255)->nullable();
                $table->string('contact_phone', 40)->nullable();
                $table->string('proof_path', 500)->nullable();
                $table->string('proof_original_name', 255)->nullable();
                $table->string('proof_mime_type', 120)->nullable();
                $table->unsignedBigInteger('proof_size')->nullable();
                $table->text('admin_note')->nullable();
                $table->text('decision_reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['normalized_name', 'status'], 'club_name_claims_normalized_status_idx');
                $table->index(['requester_id', 'status'], 'club_name_claims_requester_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('club_name_claims');

        if (Schema::hasColumn('clubs', 'normalized_name')) {
            Schema::table('clubs', function (Blueprint $table) {
                $table->dropUnique('clubs_normalized_name_unique');
                $table->dropColumn('normalized_name');
            });
        }
    }
};
