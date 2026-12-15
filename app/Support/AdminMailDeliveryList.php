<?php

namespace App\Support;

use App\Models\MailDelivery;
use App\Models\MailSenderAudit;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

final class AdminMailDeliveryList
{
    private const STATUSES = ['sent', 'failed', 'skipped', 'resolved', 'queued', 'scheduled', 'cancelled'];

    public static function page(Request $request, bool $api = false): LengthAwarePaginator
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'type' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
            ...($api ? ['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']] : []),
        ]);
        $query = MailDelivery::query()
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when(isset($filters['type']), fn ($query) => $query->where('mail_type', $filters['type']))
            ->latest()->latest('id');

        return AdminListPages::paginate($query, 'page', $api ? $request->integer('per_page', 100) : 20)
            ->through(fn (MailDelivery $delivery) => self::row($delivery, $api));
    }

    public static function canResolve(MailDelivery $delivery): bool
    {
        return in_array($delivery->status, ['failed', 'skipped'], true);
    }

    public static function audits(Request $request): array
    {
        if (! $request->user()?->hasRole('super_admin')) {
            return ['audits' => [], 'audit_pagination' => null, 'audit_categories' => []];
        }
        $filters = $request->validate([
            'audit_category' => ['nullable', 'string', 'max:120'],
            'audit_page' => ['sometimes', 'integer', 'min:1', 'max:10000000'],
        ]);
        $category = trim($filters['audit_category'] ?? '');
        $query = MailSenderAudit::query()
            ->select(['id', 'category', 'action', 'actor_id', 'after', 'created_at'])
            ->when($category !== '', fn ($builder) => $builder->where('category', $category))
            ->latest()->latest('id');
        $page = AdminListPages::paginate($query, 'audit_page', 20)
            ->through(fn (MailSenderAudit $audit) => [
                'id' => $audit->id,
                'category' => $audit->category,
                'action' => $audit->action,
                'actor_id' => $audit->actor_id,
                'after' => [
                    'password_changed' => (bool) ($audit->after['password_changed'] ?? false),
                    'from_address' => $audit->after['from_address'] ?? null,
                    'error' => isset($audit->after['error']) ? __('mail_delivery.failed') : null,
                ],
                'created_at' => $audit->created_at?->toIso8601String(),
            ]);

        return [
            'audits' => $page->items(),
            'audit_pagination' => AdminListPages::metadata($page) + ['category' => $category],
            'audit_categories' => MailSenderAudit::query()->distinct()->orderBy('category')->pluck('category')->all(),
        ];
    }

    private static function diagnostic(?string $error): ?string
    {
        return match ($error) {
            null, '' => null,
            'Skipped by throttle.' => __('mail_delivery.throttle'),
            'Recipient missing or no longer matches delivery.' => __('mail_delivery.recipient'),
            'Queued mail invoice is missing.' => __('mail_delivery.invoice'),
            default => __('mail_delivery.failed'),
        };
    }

    private static function row(MailDelivery $delivery, bool $api): array
    {
        $resolvable = self::canResolve($delivery);
        // Delivery context may include full recipient snapshots, message bodies and secrets.
        // Old API clients retain numeric diagnostics only. Never return arbitrary nested data.
        $diagnostics = collect($delivery->context ?: [])
            ->only(['invoice_id', 'resolved_by', 'resent_from_delivery_id', 'attempt', 'throttle_seconds'])
            ->filter(fn ($value) => is_int($value) || (is_string($value) && ctype_digit($value)));

        return [
            'id' => $delivery->id,
            'mail_type' => $delivery->mail_type,
            'status' => $delivery->status,
            'attempts' => $delivery->attempts,
            'recipient' => ['name' => $delivery->recipient_name, 'email' => $delivery->recipient_email],
            'from_address' => $delivery->from_address,
            'mailer' => $delivery->mailer,
            'used_category' => $delivery->used_category,
            'primary_category' => $delivery->primary_category,
            'fallback_category' => $delivery->fallback_category,
            'error_message' => self::diagnostic($delivery->error_message),
            'resolvable' => $resolvable,
            'resendable' => $resolvable && $delivery->recipient_id && (
                str_starts_with((string) $delivery->mail_type, 'inactive_account.')
                || ($diagnostics->get('invoice_id') && in_array($delivery->mail_type, [
                    'invoice.created', 'invoice.status_updated', 'club.invoice.created', 'recurring_contribution.invoice.created',
                ], true))
            ),
            'scheduled_at' => $delivery->scheduled_at?->toIso8601String(),
            'cancelled_at' => $delivery->cancelled_at?->toIso8601String(),
            'queued_at' => $delivery->queued_at?->toIso8601String(),
            'last_attempt_at' => $delivery->last_attempt_at?->toIso8601String(),
            'next_attempt_at' => $delivery->next_attempt_at?->toIso8601String(),
            'failed_at' => $delivery->failed_at?->toIso8601String(),
            'sent_at' => $delivery->sent_at?->toIso8601String(),
            'created_at' => $delivery->created_at?->toIso8601String(),
            ...($api ? [
                'adapter' => $delivery->adapter,
                'provider_status' => $delivery->provider_status,
                'provider_message_id' => $delivery->provider_message_id,
                'context' => $diagnostics->all(),
            ] : []),
        ];
    }
}
