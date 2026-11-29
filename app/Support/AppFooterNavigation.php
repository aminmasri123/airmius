<?php

namespace App\Support;

class AppFooterNavigation
{
    public const DEFAULT = ['training', 'teams', 'feed', 'nutrition', 'profile'];

    private const LABELS = [
        'training' => 'Training',
        'teams' => 'Teams',
        'feed' => 'Feed',
        'nutrition' => 'Ernährung',
        'profile' => 'Profil',
        'events' => 'Events',
        'drink' => 'Trinken',
        'courses' => 'Kurse',
        'sport_map' => 'Sportkarte',
        'messages' => 'Nachrichten',
        'sport_matching' => 'Sport-Matching',
        'carpool' => 'Fahrgemeinschaften',
        'files' => 'Dateien',
        'marketplace' => 'Marketplace',
        'settings' => 'Einstellungen',
        'workspaces' => 'Arbeitsbereiche',
        'coach_cockpit' => 'Trainer-Cockpit',
        'club_cockpit' => 'Vereins-Cockpit',
        'club_todos' => 'Vereinsaufgaben',
        'club_calendar' => 'Vereinskalender',
        'sponsors' => 'Sponsoren',
    ];

    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    public static function sanitize(?array $items): array
    {
        $items = collect($items ?? self::DEFAULT)
            ->filter(fn ($item) => is_string($item) && array_key_exists($item, self::LABELS))
            ->unique()
            ->take(5)
            ->values()
            ->all();

        return count($items) >= 3 ? $items : self::DEFAULT;
    }

    public static function payload(?array $selected): array
    {
        return [
            'selected' => self::sanitize($selected),
            'options' => collect(self::LABELS)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
                ->values()
                ->all(),
            'minimum' => 3,
            'maximum' => 5,
        ];
    }
}
