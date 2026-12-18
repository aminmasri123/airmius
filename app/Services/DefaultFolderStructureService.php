<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Folder;
use App\Models\User;
use App\Support\ClubFileAudience;

class DefaultFolderStructureService
{
    /**
     * @return list<array{key: string, audience: string, children: list<string>}>
     */
    public function clubBlueprint(): array
    {
        return [
            [
                'key' => 'club_finance',
                'audience' => ClubFileAudience::BOARD,
                'children' => [
                    'club_finance_receipts',
                    'club_finance_dues',
                    'club_finance_budgets',
                ],
            ],
            [
                'key' => 'club_members',
                'audience' => ClubFileAudience::BOARD,
                'children' => [
                    'club_members_registrations',
                    'club_members_consents',
                    'club_members_lists',
                ],
            ],
            [
                'key' => 'club_organization',
                'audience' => ClubFileAudience::BOARD,
                'children' => [
                    'club_organization_statutes',
                    'club_organization_minutes',
                    'club_organization_insurance',
                ],
            ],
            [
                'key' => 'club_contracts',
                'audience' => ClubFileAudience::BOARD,
                'children' => [
                    'club_contracts_sponsors',
                    'club_contracts_partners',
                ],
            ],
            [
                'key' => 'club_training',
                'audience' => ClubFileAudience::TRAINERS,
                'children' => [
                    'club_training_plans',
                    'club_training_schedules',
                    'club_training_equipment',
                ],
            ],
            [
                'key' => 'club_events',
                'audience' => ClubFileAudience::MEMBERS,
                'children' => [
                    'club_events_announcements',
                    'club_events_results',
                    'club_events_helpers',
                ],
            ],
            [
                'key' => 'club_media',
                'audience' => ClubFileAudience::MEMBERS,
                'children' => [
                    'club_media_branding',
                    'club_media_photos_videos',
                    'club_media_press',
                ],
            ],
        ];
    }

    /**
     * @return list<array{key: string, children: list<string>}>
     */
    public function trainerBlueprint(): array
    {
        return [
            [
                'key' => 'trainer_plans',
                'children' => [
                    'trainer_plans_season',
                    'trainer_plans_weekly',
                    'trainer_plans_sessions',
                ],
            ],
            [
                'key' => 'trainer_drills',
                'children' => [
                    'trainer_drills_technique',
                    'trainer_drills_tactics',
                    'trainer_drills_athletics',
                ],
            ],
            [
                'key' => 'trainer_participants',
                'children' => [
                    'trainer_participants_lists',
                    'trainer_participants_feedback',
                    'trainer_participants_consents',
                ],
            ],
            [
                'key' => 'trainer_competitions',
                'children' => [
                    'trainer_competitions_preparation',
                    'trainer_competitions_analysis',
                    'trainer_competitions_results',
                ],
            ],
            [
                'key' => 'trainer_licenses',
                'children' => [
                    'trainer_licenses_credentials',
                    'trainer_licenses_certificates',
                    'trainer_licenses_materials',
                ],
            ],
            [
                'key' => 'trainer_templates',
                'children' => [
                    'trainer_templates_checklists',
                    'trainer_templates_forms',
                    'trainer_templates_media',
                ],
            ],
        ];
    }

    /**
     * Provision default folders for a club (idempotent).
     *
     * @return int Number of newly created folders
     */
    public function provisionForClub(Club $club, ?User $actor = null): int
    {
        $ownerId = $actor?->id ?? $club->owner_id;
        $created = 0;

        foreach ($this->clubBlueprint() as $group) {
            $parent = $this->findOrCreateClubFolder(
                club: $club,
                ownerId: $ownerId,
                systemKey: $group['key'],
                audience: $group['audience'],
                parentId: null,
                createdCount: $created,
            );

            foreach ($group['children'] as $childKey) {
                $this->findOrCreateClubFolder(
                    club: $club,
                    ownerId: $ownerId,
                    systemKey: $childKey,
                    audience: $group['audience'],
                    parentId: $parent->id,
                    createdCount: $created,
                );
            }
        }

        return $created;
    }

    /**
     * Provision default personal folders for a trainer (idempotent).
     *
     * @return int Number of newly created folders
     */
    public function provisionForTrainer(User $user): int
    {
        $created = 0;

        foreach ($this->trainerBlueprint() as $group) {
            $parent = $this->findOrCreatePersonalFolder(
                user: $user,
                systemKey: $group['key'],
                parentId: null,
                createdCount: $created,
            );

            foreach ($group['children'] as $childKey) {
                $this->findOrCreatePersonalFolder(
                    user: $user,
                    systemKey: $childKey,
                    parentId: $parent->id,
                    createdCount: $created,
                );
            }
        }

        return $created;
    }

    private function findOrCreateClubFolder(
        Club $club,
        ?int $ownerId,
        string $systemKey,
        string $audience,
        ?int $parentId,
        int &$createdCount,
    ): Folder {
        $existing = Folder::query()
            ->where('club_id', $club->id)
            ->whereNull('team_id')
            ->whereNull('event_id')
            ->where('system_key', $systemKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $createdCount++;

        return Folder::create([
            'user_id' => $ownerId,
            'club_id' => $club->id,
            'team_id' => null,
            'event_id' => null,
            'parent_id' => $parentId,
            'name' => $this->fallbackName($systemKey),
            'system_key' => $systemKey,
            'is_custom_name' => false,
            'audience' => $audience,
        ]);
    }

    private function findOrCreatePersonalFolder(
        User $user,
        string $systemKey,
        ?int $parentId,
        int &$createdCount,
    ): Folder {
        $existing = Folder::query()
            ->where('user_id', $user->id)
            ->whereNull('club_id')
            ->whereNull('team_id')
            ->whereNull('event_id')
            ->where('system_key', $systemKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $createdCount++;

        return Folder::create([
            'user_id' => $user->id,
            'club_id' => null,
            'team_id' => null,
            'event_id' => null,
            'parent_id' => $parentId,
            'name' => $this->fallbackName($systemKey),
            'system_key' => $systemKey,
            'is_custom_name' => false,
            'audience' => ClubFileAudience::MEMBERS,
        ]);
    }

    private function fallbackName(string $systemKey): string
    {
        $translationKey = 'file_manager.default_folders.'.$systemKey;
        $translated = __($translationKey);

        return is_string($translated) && $translated !== $translationKey
            ? $translated
            : $systemKey;
    }
}
