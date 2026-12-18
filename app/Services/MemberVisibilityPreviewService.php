<?php

namespace App\Services;

use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Carbon;

class MemberVisibilityPreviewService
{
    public function buildPreview(Club $club, User $member): array
    {
        $isMinor = $this->isMinor($member);
        $guardianConsentRevoked = $this->isGuardianConsentRevoked($member);

        return [
            'club_id' => $club->getKey(),
            'user_id' => $member->getKey(),
            'is_minor' => $isMinor,
            'guardian_consent_revoked' => $guardianConsentRevoked,
            'perspectives' => [
                'public' => [
                    'label' => 'Öffentlich',
                    'fields' => [
                        'full_name' => ! $isMinor,
                        'email' => false,
                        'phone' => false,
                        'health_notes' => false,
                        'emergency_contact' => false,
                        'member_card_code' => false,
                        'personal_calendar_events' => false,
                        'invoices_and_iban' => false,
                    ],
                ],
                'team_member' => [
                    'label' => 'Teammitglied',
                    'fields' => [
                        'full_name' => true,
                        'email' => false,
                        'phone' => false,
                        'health_notes' => false,
                        'emergency_contact' => false,
                        'member_card_code' => false,
                        'personal_calendar_events' => false,
                        'invoices_and_iban' => false,
                    ],
                ],
                'trainer' => [
                    'label' => 'Zuständiger Trainer',
                    'fields' => [
                        'full_name' => true,
                        'email' => ! $isMinor,
                        'phone' => ! $isMinor,
                        'health_notes' => false,
                        'emergency_contact' => ! $guardianConsentRevoked,
                        'member_card_code' => false,
                        'personal_calendar_events' => ! $isMinor,
                        'invoices_and_iban' => false,
                    ],
                ],
                'club_admin' => [
                    'label' => 'Vereinsverwaltung (berechtigt)',
                    'fields' => [
                        'full_name' => true,
                        'email' => true,
                        'phone' => true,
                        'health_notes' => false,
                        'emergency_contact' => true,
                        'member_card_code' => ! $guardianConsentRevoked,
                        'personal_calendar_events' => false,
                        'invoices_and_iban' => true,
                    ],
                ],
                'guardian' => [
                    'label' => 'Zugeordneter Erziehungsberechtigter',
                    'fields' => [
                        'full_name' => $isMinor,
                        'email' => $isMinor,
                        'phone' => $isMinor,
                        'health_notes' => $isMinor,
                        'emergency_contact' => $isMinor,
                        'member_card_code' => $isMinor && ! $guardianConsentRevoked,
                        'personal_calendar_events' => $isMinor,
                        'invoices_and_iban' => $isMinor,
                    ],
                ],
            ],
            'youth_protection_notices' => $isMinor ? [
                'Termine von Minderjährigen können nicht für Teams freigegeben werden.',
                'Gesundheits- und Notizdaten bleiben bei regulären Teamzugriffen geschützt.',
                $guardianConsentRevoked
                    ? 'Elternfreigabe widerrufen: Mitgliedskartencodes und weitere Aufnahmen sind gesperrt.'
                    : 'Aktive Elternfreigabe steuert Mitgliedskartencodes und Vereinsfreigaben.',
            ] : [],
        ];
    }

    private function isMinor(User $member): bool
    {
        $birthDate = $member->birth_date ?? $member->date_of_birth ?? null;
        if (! $birthDate) {
            return false;
        }

        try {
            return Carbon::parse($birthDate)->age < 18;
        } catch (\Throwable) {
            return false;
        }
    }

    private function isGuardianConsentRevoked(User $member): bool
    {
        return ($member->guardian_consent_status ?? null) === 'revoked';
    }
}
