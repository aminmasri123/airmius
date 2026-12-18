<?php

namespace App\Services;

use App\Models\Club;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class ClubMemberHubService
{
    public const OFFLINE_QR_TTL_SECONDS = 86400; // 24h short-lived offline verification token

    public function buildHub(Club $club, User $user): array
    {
        $openInvoices = Invoice::query()
            ->where('club_id', $club->getKey())
            ->where('user_id', $user->getKey())
            ->whereIn('status', ['open', 'overdue', 'partial'])
            ->get();

        $openAmountCents = 0;
        $hasOverdue = false;
        $hasFamilyPayer = false;

        foreach ($openInvoices as $invoice) {
            $total = (int) ($invoice->amount_cents ?? round((float) ($invoice->amount ?? 0) * 100));
            $paid = (int) ($invoice->paid_amount_cents ?? round((float) ($invoice->paid_amount ?? 0) * 100));
            $remaining = max(0, $total - $paid);
            $openAmountCents += $remaining;

            if ($invoice->due_date && $invoice->due_date->isPast() && $remaining > 0) {
                $hasOverdue = true;
            }
            if (isset($invoice->payer_user_id) && $invoice->payer_user_id && (int) $invoice->payer_user_id !== (int) $user->getKey()) {
                $hasFamilyPayer = true;
            }
        }

        $trafficLight = $hasOverdue ? 'red' : ($openAmountCents > 0 ? 'yellow' : 'green');
        $expiresAt = now()->addSeconds(self::OFFLINE_QR_TTL_SECONDS);
        $offlineQrPayload = $this->signOfflineCardPayload($club, $user, $expiresAt->timestamp);

        return [
            'club_id' => $club->getKey(),
            'club_name' => (string) $club->name,
            'user_id' => $user->getKey(),
            'payment_status' => [
                'traffic_light' => $trafficLight,
                'open_invoices_count' => $openInvoices->count(),
                'open_amount_cents' => $openAmountCents,
                'has_overdue' => $hasOverdue,
                'has_family_payer' => $hasFamilyPayer,
            ],
            'member_card' => [
                'offline_qr_payload' => $offlineQrPayload,
                'expires_at' => $expiresAt->toIso8601String(),
                'ttl_seconds' => self::OFFLINE_QR_TTL_SECONDS,
            ],
            'annual_certificate_available' => Schema::hasTable('invoices'),
        ];
    }

    public function signOfflineCardPayload(Club $club, User $user, int $expiresAtTimestamp): string
    {
        $body = base64_encode(json_encode([
            'club_id' => $club->getKey(),
            'user_id' => $user->getKey(),
            'exp' => $expiresAtTimestamp,
        ], JSON_THROW_ON_ERROR));

        $sig = hash_hmac('sha256', $body, (string) config('app.key'));

        return $body.'.'.$sig;
    }

    public function verifyOfflineCardPayload(string $payload): ?array
    {
        $parts = explode('.', $payload, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$body, $sig] = $parts;
        $expected = hash_hmac('sha256', $body, (string) config('app.key'));
        if (! hash_equals($expected, $sig)) {
            return null;
        }

        $decoded = json_decode((string) base64_decode($body, true), true);
        if (! is_array($decoded) || ! isset($decoded['exp']) || (int) $decoded['exp'] < now()->timestamp) {
            return null;
        }

        return $decoded;
    }
}
