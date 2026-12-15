<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use App\Support\Performance\ResourceReadCache;

class TeamRoles
{
    public const COACH = 'Coach';
    public const CAPTAIN = 'Captain';
    public const PLAYER = 'Player';
    public const TREASURER = 'Treasurer';
    public const CLUB_PRESIDENT = 'ClubPresident';
    public const PARENT_CONTACT = 'ParentContact';

    public const TEAM_STAFF_ROLES = [
        self::COACH,
        self::CAPTAIN,
        self::TREASURER,
        self::CLUB_PRESIDENT,
    ];

    public const TEAM_ASSIGNABLE_ROLES = [
        self::COACH,
        self::CAPTAIN,
        self::PLAYER,
        self::TREASURER,
        self::CLUB_PRESIDENT,
        self::PARENT_CONTACT,
    ];

    public const PROFILE_DEFINITIONS = [
        self::COACH => [
            'label' => 'Trainer',
            'description' => 'Leitet Trainingseinheiten und Inhalte, stellt Spielaufstellungen zusammen.',
            'group' => 'team_management',
            'is_lead_role' => true,
        ],
        self::CAPTAIN => [
            'label' => 'Kapitän',
            'description' => 'Verbindet Team und Trainer auf dem Platz.',
            'group' => 'team_management',
            'is_lead_role' => true,
        ],
        self::PLAYER => [
            'label' => 'Spieler',
            'description' => 'Teilnehmerrolle für Mannschaftsmitglieder.',
            'group' => 'team_member',
            'is_lead_role' => false,
        ],
        self::TREASURER => [
            'label' => 'Kassenwart',
            'description' => 'Verwaltet Gebühren, Teamkasse und kleine Finanzvorgänge.',
            'group' => 'team_operations',
            'is_lead_role' => true,
        ],
        self::CLUB_PRESIDENT => [
            'label' => 'Vorsitzender',
            'description' => 'Organisation, Kontaktpersonen und Teamstruktur auf Clubebene.',
            'group' => 'team_operations',
            'is_lead_role' => true,
        ],
        self::PARENT_CONTACT => [
            'label' => 'Elternkontakt',
            'description' => 'Knotenpunkt für Elterngespräche und Kommunikation.',
            'group' => 'communication',
            'is_lead_role' => false,
        ],
    ];

    public static function hasAnyRole(Team $team, User $user, array $roles): bool
    {
        if (! request()->attributes->has(ResourceReadCache::class)) {
            return $team->users()->whereKey($user->id)->wherePivotIn('role', $roles)->exists();
        }

        $ids = ResourceReadCache::remember(
            'team-role-ids:'.$team->club_id.':'.$user->id.':'.json_encode($roles),
            fn () => $user->teams()->where('teams.club_id', $team->club_id)
                ->wherePivotIn('role', $roles)->pluck('teams.id')->all(),
        );

        return in_array($team->id, $ids, true);
    }

    public static function all(): array
    {
        return self::TEAM_ASSIGNABLE_ROLES;
    }

    public static function leadRoles(): array
    {
        return array_keys(array_filter(self::PROFILE_DEFINITIONS, fn ($entry) => $entry['is_lead_role'] ?? false));
    }

    public static function definition(string $role): array
    {
        return self::PROFILE_DEFINITIONS[$role] ?? [
            'label' => $role,
            'description' => 'Teamrolle',
            'group' => 'team_member',
            'is_lead_role' => false,
        ];
    }
}
