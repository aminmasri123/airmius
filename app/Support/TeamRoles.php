<?php

namespace App\Support;

use App\Models\Team;
use App\Models\User;
use App\Support\Performance\ResourceReadCache;

class TeamRoles
{
    public const COACH = 'Coach';
    public const ASSISTANT_COACH = 'AssistantCoach';
    public const TEAM_MANAGER = 'TeamManager';
    public const CAPTAIN = 'Captain';
    public const PLAYER = 'Player';
    public const TREASURER = 'Treasurer';
    public const PARENT_CONTACT = 'ParentContact';

    /**
     * Legacy team role kept for backwards compatibility with existing records.
     * Club leadership belongs to ClubRoles rather than newly assigned team roles.
     */
    public const CLUB_PRESIDENT = 'ClubPresident';

    public const TEAM_COACHING_ROLES = [
        self::COACH,
        self::ASSISTANT_COACH,
    ];

    public const TEAM_LEADERSHIP_ROLES = [
        self::COACH,
        self::ASSISTANT_COACH,
        self::TEAM_MANAGER,
    ];

    public const TEAM_FINANCE_ROLES = [
        self::COACH,
        self::TEAM_MANAGER,
        self::TREASURER,
    ];

    public const TEAM_STAFF_ROLES = [
        self::COACH,
        self::ASSISTANT_COACH,
        self::TEAM_MANAGER,
        self::CAPTAIN,
    ];

    public const TEAM_ASSIGNABLE_ROLES = [
        self::COACH,
        self::ASSISTANT_COACH,
        self::TEAM_MANAGER,
        self::CAPTAIN,
        self::PLAYER,
        self::TREASURER,
        self::PARENT_CONTACT,
    ];

    public const ALL = [
        self::COACH,
        self::ASSISTANT_COACH,
        self::TEAM_MANAGER,
        self::CAPTAIN,
        self::TREASURER,
        self::PLAYER,
        self::PARENT_CONTACT,
        self::CLUB_PRESIDENT,
    ];

    public const PROFILE_DEFINITIONS = [
        self::COACH => [
            'label' => 'Trainer',
            'description' => 'Leitet Trainingseinheiten und Inhalte, plant Termine und Aufstellungen.',
            'group' => 'team_management',
            'is_lead_role' => true,
        ],
        self::ASSISTANT_COACH => [
            'label' => 'Co-Trainer',
            'description' => 'Unterstützt das Training, die Betreuung und die sportliche Organisation im Team.',
            'group' => 'team_management',
            'is_lead_role' => true,
        ],
        self::TEAM_MANAGER => [
            'label' => 'Team-Manager / Betreuer',
            'description' => 'Organisiert Abläufe, Termine, Kader-Logistik und Kommunikation rund um das Team.',
            'group' => 'team_operations',
            'is_lead_role' => true,
        ],
        self::CAPTAIN => [
            'label' => 'Kapitän',
            'description' => 'Verbindet Team und Trainerteam als Ansprechperson aus der Mannschaft.',
            'group' => 'team_coordination',
            'is_lead_role' => false,
        ],
        self::PLAYER => [
            'label' => 'Spieler / Sportler',
            'description' => 'Aktive Teilnahme an Training, Terminen und Wettbewerben der Gruppe oder Mannschaft.',
            'group' => 'team_member',
            'is_lead_role' => false,
        ],
        self::TREASURER => [
            'label' => 'Kassenwart',
            'description' => 'Verwaltet Teamkasse, Strafen, Beiträge und kleine Team-Finanzvorgänge.',
            'group' => 'team_operations',
            'is_lead_role' => false,
        ],
        self::PARENT_CONTACT => [
            'label' => 'Elternkontakt',
            'description' => 'Knotenpunkt für Elterngespräche, Fahrgemeinschaften und Familien-Kommunikation.',
            'group' => 'communication',
            'is_lead_role' => false,
        ],
        self::CLUB_PRESIDENT => [
            'label' => 'Vorsitzender (Legacy)',
            'description' => 'Veraltete Teamrolle. Vereinsleitung wird über Clubrollen verwaltet.',
            'group' => 'team_operations',
            'is_lead_role' => false,
            'legacy' => true,
        ],
    ];

    public static function normalize(?string $role, mixed $roles = null): array
    {
        if (is_string($roles)) {
            $decoded = json_decode($roles, true);
            $roles = is_array($decoded) ? $decoded : [];
        }

        $roles = is_array($roles) ? $roles : [];

        if ($role) {
            $roles[] = $role;
        }

        $roles = collect($roles)
            ->filter(fn ($value) => is_string($value) && in_array($value, self::ALL, true))
            ->unique()
            ->values()
            ->all();

        return $roles ?: [self::PLAYER];
    }

    public static function primary(array $roles): string
    {
        foreach (self::ALL as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }

        return self::PLAYER;
    }

    public static function memberRoles(mixed $pivot): array
    {
        if (! $pivot) {
            return [self::PLAYER];
        }

        return self::normalize($pivot->role ?? null, $pivot->roles ?? null);
    }

    public static function whereAny($query, array $roles, string $table = 'team_user')
    {
        return $query->where(function ($roleQuery) use ($roles, $table) {
            $roleQuery->whereIn($table.'.role', $roles);

            foreach ($roles as $role) {
                $roleQuery->orWhere($table.'.roles', 'like', '%"'.$role.'"%');
            }
        });
    }

    public static function hasAnyRole(Team $team, User $user, array $roles): bool
    {
        if (! request()->attributes->has(ResourceReadCache::class)) {
            return $team->users()
                ->whereKey($user->id)
                ->where(fn ($query) => self::whereAny($query, $roles))
                ->exists();
        }

        $ids = ResourceReadCache::remember(
            'team-role-ids:'.$team->club_id.':'.$user->id.':'.json_encode($roles),
            fn () => $user->teams()
                ->where('teams.club_id', $team->club_id)
                ->where(fn ($query) => self::whereAny($query, $roles))
                ->pluck('teams.id')
                ->all(),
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
