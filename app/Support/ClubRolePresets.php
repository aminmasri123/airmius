<?php

namespace App\Support;

class ClubRolePresets
{
    public const HIGH_PRIVILEGE_PERMISSIONS = [
        ClubPermissions::FINANCE_MANAGE,
        ClubPermissions::FINANCE_EDIT,
        ClubPermissions::FINANCE_EXPORT,
        ClubPermissions::FINANCE_APPROVE,
        ClubPermissions::FINANCE_DELETE,
        ClubPermissions::MEMBERS_EXPORT,
        ClubPermissions::MEMBERS_DELETE,
        ClubPermissions::MEMBERS_ROLES,
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $presets = [
            [
                'key' => 'auditor_readonly',
                'name' => 'Kassenprüfer (nur lesend)',
                'summary' => 'Darf Finanzübersichten und Belege prüfen, aber nichts buchen, ändern oder exportieren.',
                'permissions' => [
                    ClubPermissions::FINANCE_VIEW,
                ],
            ],
            [
                'key' => 'department_lead_no_finance',
                'name' => 'Abteilungsleitung (ohne Finanzen)',
                'summary' => 'Verwaltet Mitgliederdaten der Abteilung ohne Zugriff auf Vereinskasse, SEPA oder Exporte.',
                'permissions' => [
                    ClubPermissions::MEMBERS_VIEW,
                    ClubPermissions::MEMBERS_EDIT,
                ],
            ],
            [
                'key' => 'membership_clerk',
                'name' => 'Mitgliederverwaltung (Standard)',
                'summary' => 'Pflegt Mitglieder, Anträge und Stammdaten ohne Finanzfreigaben.',
                'permissions' => [
                    ClubPermissions::MEMBERS_VIEW,
                    ClubPermissions::MEMBERS_MANAGE,
                    ClubPermissions::MEMBERS_APPROVE,
                ],
            ],
            [
                'key' => 'treasurer_standard',
                'name' => 'Kassenwart / Finanzen',
                'summary' => 'Verwaltet Beiträge, Kassenbuch, Rechnungen und Finanzexporte. Vier-Augen-Prinzip bleibt aktiv.',
                'permissions' => [
                    ClubPermissions::FINANCE_VIEW,
                    ClubPermissions::FINANCE_MANAGE,
                    ClubPermissions::FINANCE_EDIT,
                    ClubPermissions::FINANCE_EXPORT,
                ],
            ],
        ];

        return array_map(static function (array $preset): array {
            $sensitive = array_values(array_intersect($preset['permissions'], self::HIGH_PRIVILEGE_PERMISSIONS));
            $preset['high_privilege_warning'] = count($sensitive) > 0;
            $preset['sensitive_permissions'] = $sensitive;

            return $preset;
        }, $presets);
    }
}
