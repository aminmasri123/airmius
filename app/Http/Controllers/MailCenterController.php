<?php

namespace App\Http\Controllers;

use App\Models\MailDelivery;
use App\Models\MailSenderAudit;
use App\Models\MailSenderSetting;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminInvoiceCreated;
use App\Notifications\AdminInvoiceStatusUpdated;
use App\Notifications\ClubInvoiceCreated;
use App\Notifications\InactiveAccountNotice;
use App\Support\AdminMailDeliveryList;
use App\Support\MailInvoiceRecipient;
use App\Support\QueueInspection;
use App\Support\TransactionalMail;
use Illuminate\Http\Request;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MailCenterController extends Controller
{
    public function index(Request $request): Response
    {
        $deliveries = AdminMailDeliveryList::page($request)->withQueryString();
        $filters = $request->only(['status', 'type']);

        return Inertia::render('Auth/Dashboard/Admin/MailCenter/Index', [
            'deliveries' => $deliveries,
            'summary' => $this->summary(),
            'queue' => app(QueueInspection::class)->summary($request),
            'senders' => $this->senders(),
            'preferences' => $this->preferences(),
            'canManageSecrets' => $this->canManageSecrets($request),
            ...AdminMailDeliveryList::audits($request),
            'categories' => array_keys(config('airmius_mail.senders', [])),
            'types' => MailDelivery::query()->select('mail_type')->distinct()->orderBy('mail_type')->pluck('mail_type')->values(),
            'filters' => [
                'status' => $filters['status'] ?? '',
                'type' => $filters['type'] ?? '',
            ],
        ]);
    }

    public function updatePreferences(Request $request)
    {
        $categories = array_keys(config('airmius_mail.senders', []));

        $data = $request->validate([
            'invoice_primary_category' => ['required', Rule::in($categories)],
            'invoice_fallback_category' => ['nullable', Rule::in($categories)],
            'disabled_categories' => ['nullable', 'array'],
            'disabled_categories.*' => [Rule::in($categories)],
        ]);

        $data['disabled_categories'] = collect($data['disabled_categories'] ?? [])
            ->reject(fn (string $category) => $category === 'system')
            ->values()
            ->all();

        Setting::setValue('mail_preferences', json_encode($data, JSON_PRETTY_PRINT));

        return back()->with('success', 'Mail-Regeln wurden aktualisiert.');
    }

    public function updateSender(Request $request, string $category)
    {
        $this->authorizeSecrets($request);

        abort_unless(array_key_exists($category, config('airmius_mail.senders', [])), 404);

        $data = $request->validate([
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'email', 'max:255'],
            'new_password' => ['nullable', 'string', 'max:255'],
            'scheme' => ['nullable', 'string', Rule::in(['', 'smtp', 'smtps'])],
            'active' => ['boolean'],
        ]);

        if (filled($data['new_password'] ?? null)) {
            $this->authorizeSecretPasswordChange($request);
        }

        $defaults = config("airmius_mail.senders.{$category}", []);
        $setting = MailSenderSetting::query()->firstOrNew(['category' => $category]);
        $before = $this->safeSenderSnapshot($category, $setting->exists ? $setting : null);

        $setting->fill([
            'mailer' => $defaults['mailer'] ?? 'smtp',
            'from_address' => $data['from_address'],
            'from_name' => ($data['from_name'] ?? null) ?: config('mail.from.name'),
            'host' => ($data['host'] ?? null) ?: config('mail.mailers.'.($defaults['mailer'] ?? 'smtp').'.host'),
            'port' => ($data['port'] ?? null) ?: config('mail.mailers.'.($defaults['mailer'] ?? 'smtp').'.port'),
            'username' => ($data['username'] ?? null) ?: $data['from_address'],
            'scheme' => ($data['scheme'] ?? null) ?: null,
            'active' => (bool) ($data['active'] ?? false),
            'updated_by' => $request->user()->id,
        ]);

        if (filled($data['new_password'] ?? null)) {
            $setting->password = $data['new_password'];
            $setting->password_updated_at = now();
        }

        $setting->save();

        $this->auditSender($request, $category, 'sender.updated', $before, $this->safeSenderSnapshot($category, $setting), [
            'password_changed' => filled($data['new_password'] ?? null),
        ]);

        return back()->with('success', 'Mailbox wurde aktualisiert.');
    }

    public function testSender(Request $request, string $category)
    {
        $this->sendTest($request, $category);

        return back()->with('success', 'Testmail wurde gesendet.');
    }

    public function sendTest(Request $request, string $category): void
    {
        $this->authorizeSecrets($request);
        abort_unless(array_key_exists($category, config('airmius_mail.senders', [])), 404);

        try {
            $transport = app(TransactionalMail::class)->transportFor($category);
            $sent = Mail::mailer($transport['mailer'])
                ->raw('Dies ist eine Testmail für die Mailbox-Kategorie '.$category.'.', function ($message) use ($request, $transport, $category) {
                    $message
                        ->to($request->user()->email)
                        ->from($transport['address'], $transport['name'])
                        ->subject('Airmius Testmail: '.$category);
                });
        } catch (\Throwable) {
            $sent = null;
        }

        $snapshot = [
            'category' => $category,
            'mailer' => $transport['mailer'] ?? null,
            'from_address' => $transport['address'] ?? null,
        ];
        if (! $sent) {
            $this->auditSender($request, $category, 'sender.test_failed', null, $snapshot + ['error' => 'sender.test_failed']);
            throw ValidationException::withMessages(['sender_test' => __('mail_delivery.failed')]);
        }

        $this->auditSender($request, $category, 'sender.test_sent', null, $snapshot + [
            'test_recipient' => $request->user()->email,
        ]);
    }

    public function resend(Request $request, MailDelivery $mailDelivery)
    {
        $this->retryDelivery($request, $mailDelivery);

        return back()->with('success', 'Mail wurde erneut gesendet.');
    }

    public function retryDelivery(Request $request, MailDelivery $mailDelivery): void
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(config('airmius_mail.senders', [])))],
        ]);

        // Reserve before any SMTP operation. A second request (or a manual resolve)
        // must never see a retryable row while the outcome of this send is unknown.
        [$delivery, $recipient, $notification] = DB::transaction(function () use ($mailDelivery) {
            $delivery = MailDelivery::query()->lockForUpdate()->findOrFail($mailDelivery->id);
            if (! AdminMailDeliveryList::canResolve($delivery)) {
                throw ValidationException::withMessages(['resend' => __('mail_delivery.not_retryable')]);
            }

            $recipient = User::query()->find($delivery->recipient_id);
            if (! $recipient?->email || ! hash_equals(strtolower($recipient->email), strtolower((string) $delivery->recipient_email))) {
                throw ValidationException::withMessages(['resend' => __('mail_delivery.recipient')]);
            }

            $notification = $this->notificationFor($delivery);
            if (! $notification) {
                throw ValidationException::withMessages(['resend' => __('mail_delivery.not_retryable')]);
            }

            $reserved = MailDelivery::query()->whereKey($delivery->id)
                ->whereIn('status', ['failed', 'skipped'])
                ->update([
                    'status' => 'processing',
                    'attempts' => DB::raw('attempts + 1'),
                    'last_attempt_at' => now(),
                ]);
            if (! $reserved) {
                throw ValidationException::withMessages(['resend' => __('mail_delivery.not_retryable')]);
            }

            return [$delivery->refresh(), $recipient, $notification];
        });

        try {
            $transport = app(TransactionalMail::class)->transportFor($data['category']);
            // These synchronous, mail-only notifications need the transport receipt.
            // notify() returns void even if a MessageSending listener cancels delivery.
            $sent = app(MailChannel::class)->send($recipient, $notification($transport));
        } catch (\Throwable) {
            $sent = null;
        }

        if (! $sent) {
            $delivery->update([
                'status' => 'failed', 'failed_at' => now(), 'error_message' => 'manual_resend_failed',
                'provider_status' => 'failed',
            ]);
            throw ValidationException::withMessages(['resend' => __('mail_delivery.failed')]);
        }

        // If recording the receipt fails, the reservation remains in place. Do not retry
        // a message already accepted by the transport as if sending itself had failed.
        DB::transaction(function () use ($delivery, $recipient, $transport, $data, $request) {
            MailDelivery::create([
                'dedupe_key' => 'manual-resend:'.$delivery->id,
                'mail_type' => $delivery->mail_type,
                'club_id' => $delivery->club_id,
                'recipient_id' => $recipient->id,
                'recipient_email' => $recipient->email,
                'recipient_name' => $recipient->name,
                'status' => 'sent',
                'primary_category' => $data['category'],
                'used_category' => $transport['category'],
                'mailer' => $transport['mailer'],
                'from_address' => $transport['address'],
                'context' => ['resent_from_delivery_id' => $delivery->id, 'manual_resend' => true],
                'sent_at' => now(),
            ]);
            $delivery->update([
                'status' => 'resolved',
                'context' => array_merge($delivery->context ?: [], [
                    'resolved_by' => $request->user()->id,
                    'resolved_at' => now()->toIso8601String(),
                ]),
            ]);
        });
    }

    public function resolve(MailDelivery $mailDelivery)
    {
        DB::transaction(function () use ($mailDelivery) {
            $delivery = MailDelivery::query()->lockForUpdate()->findOrFail($mailDelivery->id);
            abort_unless(AdminMailDeliveryList::canResolve($delivery), 409);

            $delivery->update([
                'status' => 'resolved',
                'error_message' => $delivery->error_message ?: 'Manuell erledigt.',
                'context' => ($delivery->context ?: []) + [
                    'resolved_by' => auth()->id(),
                    'resolved_at' => now()->toIso8601String(),
                ],
            ]);
        });

        return back()->with('success', 'Mail-Eintrag wurde erledigt.');
    }

    private function summary(): array
    {
        return [
            'total' => MailDelivery::query()->count(),
            'sent' => MailDelivery::query()->where('status', 'sent')->count(),
            'failed' => MailDelivery::query()->where('status', 'failed')->count(),
            'skipped' => MailDelivery::query()->where('status', 'skipped')->count(),
            'resolved' => MailDelivery::query()->where('status', 'resolved')->count(),
            'last_24h' => MailDelivery::query()->where('created_at', '>=', now()->subDay())->count(),
        ];
    }


    private function senders(): array
    {
        $mail = app(TransactionalMail::class);
        $settings = MailSenderSetting::query()->get()->keyBy('category');

        return collect(config('airmius_mail.senders', []))
            ->map(function (array $sender, string $category) use ($mail, $settings) {
                $setting = $settings->get($category);
                $resolved = $mail->transportFor($category);

                return [
                    'category' => $category,
                    'mailer' => $sender['mailer'] ?? null,
                    'address' => $setting?->from_address ?: ($sender['address'] ?? null),
                    'name' => $setting?->from_name ?: ($sender['name'] ?? null),
                    'host' => $setting?->host ?: config('mail.mailers.'.($sender['mailer'] ?? 'smtp').'.host'),
                    'port' => $setting?->port ?: config('mail.mailers.'.($sender['mailer'] ?? 'smtp').'.port'),
                    'username' => $setting?->username ?: config('mail.mailers.'.($sender['mailer'] ?? 'smtp').'.username'),
                    'scheme' => $setting?->scheme ?: '',
                    'active' => $setting ? $setting->active : ! in_array($category, $mail->disabledCategories(), true),
                    'has_password' => filled($setting?->password) || filled(config('mail.mailers.'.($sender['mailer'] ?? 'smtp').'.password')),
                    'password_updated_at' => $setting?->password_updated_at?->toIso8601String(),
                    'resolved' => $resolved,
                    'ready' => $this->senderReady($resolved['mailer'] ?? ($sender['mailer'] ?? null)),
                    'disabled' => in_array($category, $mail->disabledCategories(), true) || ($setting && ! $setting->active),
                ];
            })
            ->values()
            ->all();
    }


    private function preferences(): array
    {
        $raw = Setting::valueFor('mail_preferences', '{}');
        $stored = json_decode((string) $raw, true);

        return [
            'invoice_primary_category' => $stored['invoice_primary_category'] ?? app(TransactionalMail::class)->invoicePrimaryCategory(),
            'invoice_fallback_category' => $stored['invoice_fallback_category'] ?? app(TransactionalMail::class)->invoiceFallbackCategory(),
            'disabled_categories' => app(TransactionalMail::class)->disabledCategories(),
        ];
    }

    private function senderReady(?string $mailer): bool
    {
        if (! $mailer) {
            return false;
        }

        $config = config("mail.mailers.{$mailer}");

        if (! is_array($config)) {
            return false;
        }

        if (($config['transport'] ?? null) !== 'smtp') {
            return true;
        }

        return filled($config['host'] ?? null)
            && filled($config['port'] ?? null)
            && filled($config['username'] ?? null)
            && filled($config['password'] ?? null);
    }

    private function canManageSecrets(Request $request): bool
    {
        return (bool) $request->user()?->hasRole('super_admin');
    }

    private function authorizeSecrets(Request $request): void
    {
        abort_unless($this->canManageSecrets($request), 403);
    }

    private function authorizeSecretPasswordChange(Request $request): void
    {
        $this->authorizeSecrets($request);

        if (! config('airmius_mail.require_2fa_for_secret_changes', true)) {
            return;
        }

        abort_unless(
            filled($request->user()?->two_factor_secret) && filled($request->user()?->two_factor_confirmed_at),
            403,
            'Bitte aktiviere zuerst 2FA, bevor du Mail-Passwörter änderst.'
        );
    }

    private function safeSenderSnapshot(string $category, ?MailSenderSetting $setting): array
    {
        $defaults = config("airmius_mail.senders.{$category}", []);

        return [
            'category' => $category,
            'mailer' => $setting?->mailer ?: ($defaults['mailer'] ?? null),
            'from_address' => $setting?->from_address ?: ($defaults['address'] ?? null),
            'from_name' => $setting?->from_name ?: ($defaults['name'] ?? null),
            'host' => $setting?->host,
            'port' => $setting?->port,
            'username' => $setting?->username,
            'scheme' => $setting?->scheme,
            'active' => $setting?->active,
            'has_password' => filled($setting?->password),
            'password_updated_at' => $setting?->password_updated_at?->toIso8601String(),
        ];
    }

    private function auditSender(Request $request, string $category, string $action, ?array $before, ?array $after, array $extra = []): void
    {
        MailSenderAudit::create([
            'category' => $category,
            'action' => $action,
            'actor_id' => $request->user()?->id,
            'before' => $before,
            'after' => $after ? array_merge($after, $extra) : $extra,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);
    }

    private function notificationFor(MailDelivery $delivery): ?\Closure
    {
        if (str_starts_with((string) $delivery->mail_type, 'inactive_account.')) {
            $stage = str($delivery->mail_type)->after('inactive_account.')->toString();

            return fn (array $transport) => new InactiveAccountNotice(
                $stage,
                $delivery->context['scheduled_at'] ?? null,
                $transport['mailer'],
                $transport['address'],
                $transport['name'],
            );
        }

        $invoiceId = $delivery->context['invoice_id'] ?? null;
        $invoice = is_numeric($invoiceId) && ctype_digit((string) $invoiceId)
            ? MailInvoiceRecipient::find((int) $invoiceId, (int) $delivery->recipient_id)
            : null;

        if (! $invoice) {
            return null;
        }

        return match ($delivery->mail_type) {
            'invoice.created' => fn (array $transport) => new AdminInvoiceCreated(
                $invoice,
                $transport['mailer'],
                $transport['address'],
                $transport['name'],
            ),
            'invoice.status_updated' => fn (array $transport) => new AdminInvoiceStatusUpdated(
                $invoice,
                $delivery->context['old_status'] ?? null,
                $transport['mailer'],
                $transport['address'],
                $transport['name'],
            ),
            'club.invoice.created',
            'recurring_contribution.invoice.created' => fn (array $transport) => new ClubInvoiceCreated(
                $invoice->loadMissing('club'),
                $transport['mailer'],
                $transport['address'],
                $transport['name'],
            ),
            default => null,
        };
    }
}
