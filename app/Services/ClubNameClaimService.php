<?php

namespace App\Services;

use App\Models\Club;
use App\Models\ClubNameClaim;
use App\Models\User;
use App\Support\AppNotification;
use App\Support\ClubAuditLog;
use App\Support\Validation\ClubProfileRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ClubNameClaimService
{
    public const PROOF_DISK = 'local';

    public static function submissionRules(): array
    {
        return [
            'claimed_name' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:10', 'max:3000'],
            'registry_authority' => ['nullable', 'string', 'max:160'],
            'registry_number' => ['nullable', 'string', 'max:80'],
            'official_club_number' => ['nullable', 'string', 'max:120'],
            'website_url' => ['nullable', 'url:http,https', 'max:500'],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+() .\/-]+$/'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    public function submit(User $requester, array $data, ?UploadedFile $proof = null): ClubNameClaim
    {
        $claimedName = trim((string) ($data['claimed_name'] ?? ''));
        $normalized = Club::normalizeName($claimedName);

        if ($normalized === null) {
            throw ValidationException::withMessages([
                'claimed_name' => [__('validation.required', ['attribute' => 'claimed_name'])],
            ]);
        }

        $existingClub = Club::query()
            ->where('normalized_name', $normalized)
            ->first();

        if (! $existingClub) {
            throw ValidationException::withMessages([
                'claimed_name' => [__('organization.club.name_claim_not_taken')],
            ]);
        }

        $alreadyOpen = ClubNameClaim::query()
            ->where('requester_id', $requester->id)
            ->where('normalized_name', $normalized)
            ->whereIn('status', ClubNameClaim::OPEN_STATUSES)
            ->exists();

        if ($alreadyOpen) {
            throw ValidationException::withMessages([
                'claimed_name' => [__('organization.club.name_claim_duplicate_open')],
            ]);
        }

        $proofPath = null;
        $proofOriginalName = null;
        $proofMimeType = null;
        $proofSize = null;

        if ($proof) {
            $proofPath = Storage::disk(self::PROOF_DISK)->putFile('club-name-claims', $proof);
            $proofOriginalName = $proof->getClientOriginalName();
            $proofMimeType = $proof->getClientMimeType() ?: $proof->getMimeType();
            $proofSize = $proof->getSize();
        }

        try {
            $claim = DB::transaction(function () use (
                $requester,
                $existingClub,
                $claimedName,
                $normalized,
                $data,
                $proofPath,
                $proofOriginalName,
                $proofMimeType,
                $proofSize,
            ): ClubNameClaim {
                return ClubNameClaim::query()->create([
                    'claimed_name' => $claimedName,
                    'normalized_name' => $normalized,
                    'existing_club_id' => $existingClub->id,
                    'requester_id' => $requester->id,
                    'status' => ClubNameClaim::STATUS_OPEN,
                    'reason' => trim((string) $data['reason']),
                    'registry_authority' => $this->nullableTrim($data['registry_authority'] ?? null),
                    'registry_number' => $this->nullableTrim($data['registry_number'] ?? null),
                    'official_club_number' => $this->nullableTrim($data['official_club_number'] ?? null),
                    'website_url' => $this->nullableTrim($data['website_url'] ?? null),
                    'contact_email' => filled($data['contact_email'] ?? null)
                        ? strtolower(trim((string) $data['contact_email']))
                        : null,
                    'contact_phone' => $this->nullableTrim($data['contact_phone'] ?? null),
                    'proof_path' => $proofPath,
                    'proof_original_name' => $proofOriginalName,
                    'proof_mime_type' => $proofMimeType,
                    'proof_size' => $proofSize,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Storage::disk(self::PROOF_DISK)->delete($proofPath);
            }

            throw $exception;
        }

        $this->notifyReviewers($claim, $requester);

        return $claim;
    }

    public function review(ClubNameClaim $claim, User $reviewer, array $data): ClubNameClaim
    {
        $previousStatus = $claim->status;
        $previousDecision = $claim->decision_reason;
        $nextStatus = (string) $data['status'];
        $decisionReason = $this->nullableTrim($data['decision_reason'] ?? null);
        $adminNote = $this->nullableTrim($data['admin_note'] ?? null);

        $claim->forceFill([
            'status' => $nextStatus,
            'admin_note' => $adminNote,
            'decision_reason' => $decisionReason,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'resolved_at' => in_array($nextStatus, [ClubNameClaim::STATUS_RESOLVED, ClubNameClaim::STATUS_REJECTED], true)
                ? now()
                : null,
        ])->save();

        if ($claim->requester && ($previousStatus !== $nextStatus || $previousDecision !== $decisionReason)) {
            $reasonSuffix = filled($decisionReason) ? ' '.$decisionReason : '';

            AppNotification::sendLocalized(
                $claim->requester,
                'club.name_claim.updated',
                'organization.club.name_claim_status_title',
                'organization.club.name_claim_status_body',
                [
                    'name' => $claim->claimed_name,
                    'status' => AppNotification::translatedReplacement(
                        'organization.club.name_claim_statuses.'.$nextStatus,
                        $nextStatus,
                    ),
                    'reason' => $reasonSuffix,
                ],
                [
                    'url' => route('auth.teams.index'),
                    'club_name_claim_id' => $claim->id,
                    'status' => $nextStatus,
                ],
            );
        }

        return $claim->refresh();
    }

    public function renameExistingClub(ClubNameClaim $claim, User $admin, string $newName, ?string $decisionReason = null): Club
    {
        $club = $claim->existingClub;
        abort_unless($club instanceof Club, 404);

        $trimmedName = trim($newName);
        if ($trimmedName === '' || ClubProfileRules::isNameTaken($trimmedName, $club)) {
            throw ValidationException::withMessages([
                'new_name' => [__('organization.club.name_taken')],
            ]);
        }

        $previousName = $club->name;
        $reason = $this->nullableTrim($decisionReason);

        DB::transaction(function () use ($club, $claim, $admin, $trimmedName, $previousName, $reason): void {
            $club->forceFill(['name' => $trimmedName])->save();

            ClubAuditLog::record($club, $admin, 'club.name_claim.club_renamed', $claim, [
                'claim_id' => $claim->id,
                'previous_name' => $previousName,
                'new_name' => $trimmedName,
                'reason' => $reason,
            ]);

            if (in_array($claim->status, ClubNameClaim::OPEN_STATUSES, true)) {
                $claim->forceFill([
                    'status' => ClubNameClaim::STATUS_RESOLVED,
                    'decision_reason' => $reason ?? $claim->decision_reason,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                    'resolved_at' => now(),
                ])->save();
            }
        });

        if ($club->owner) {
            $reasonSuffix = filled($reason) ? ' '.$reason : '';

            AppNotification::sendLocalized(
                $club->owner,
                'club.name_claim.club_renamed',
                'organization.club.name_claim_owner_renamed_title',
                'organization.club.name_claim_owner_renamed_body',
                [
                    'previous' => $previousName,
                    'next' => $trimmedName,
                    'reason' => $reasonSuffix,
                ],
                [
                    'url' => route('auth.clubs.show', $club->id),
                    'club_id' => $club->id,
                ],
            );
        }

        if ($claim->requester) {
            $reasonSuffix = filled($reason) ? ' '.$reason : '';

            AppNotification::sendLocalized(
                $claim->requester,
                'club.name_claim.updated',
                'organization.club.name_claim_status_title',
                'organization.club.name_claim_status_body',
                [
                    'name' => $claim->claimed_name,
                    'status' => AppNotification::translatedReplacement(
                        'organization.club.name_claim_statuses.'.$claim->status,
                        $claim->status,
                    ),
                    'reason' => $reasonSuffix,
                ],
                [
                    'url' => route('auth.teams.index'),
                    'club_name_claim_id' => $claim->id,
                    'status' => $claim->status,
                ],
            );
        }

        return $club->refresh();
    }

    private function notifyReviewers(ClubNameClaim $claim, User $requester): void
    {
        $existingPermissions = \Spatie\Permission\Models\Permission::query()
            ->whereIn('name', ['system.manage', 'moderation.manage', 'admin.moderation.view'])
            ->pluck('name')
            ->all();

        $reviewers = $existingPermissions === []
            ? collect()
            : User::query()
                ->where(function ($query) use ($existingPermissions): void {
                    foreach ($existingPermissions as $index => $permissionName) {
                        if ($index === 0) {
                            $query->permission($permissionName);
                        } else {
                            $query->orWhere(fn ($nested) => $nested->permission($permissionName));
                        }
                    }
                })
                ->whereKeyNot($requester->id)
                ->get()
                ->unique('id');

        foreach ($reviewers as $reviewer) {
            AppNotification::sendLocalized(
                $reviewer,
                'club.name_claim.submitted',
                'organization.club.name_claim_new_title',
                'organization.club.name_claim_new_body',
                [
                    'user' => $requester->name,
                    'name' => $claim->claimed_name,
                ],
                [
                    'url' => route('admin.club-verifications.index', ['tab' => 'claims']),
                    'club_name_claim_id' => $claim->id,
                ],
            );
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
