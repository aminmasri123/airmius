<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionInvoice;
use App\Services\AirmiusLegalProfile;
use App\Services\AirmiusPdfDocument;
use App\Services\Subscriptions\SubscriptionCheckoutActivationService;
use Illuminate\Support\Facades\DB;
use App\Support\AppNotification;
use App\Support\AdminListPages;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SubscriptionInvoiceController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('subscriptions.manage') || $request->user()->can('billing.manage'), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:open,awaiting_transfer,overdue,paid,cancelled'],
        ]);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? '';

        return Inertia::render('Auth/Dashboard/Admin/SubscriptionInvoices/Index', [
            'filters' => compact('search', 'status'),
            'invoices' => AdminListPages::paginate(SubscriptionInvoice::query()
                ->with(['user:id,name,email', 'club:id,name', 'plan:id,name', 'checkout:id,status,provider_checkout_id,payment_reference'])
                ->adminSearch($search, $status)
                ->latest('id'), 'page', 50)
                ->appends(array_filter(compact('search', 'status'), fn ($value) => $value !== ''))
                ->through(fn (SubscriptionInvoice $invoice) => $this->resource($invoice)),
            'summary' => [
                'open' => SubscriptionInvoice::query()->whereIn('status', ['open', 'awaiting_transfer'])->count(),
                'paid' => SubscriptionInvoice::query()->where('status', 'paid')->count(),
                'overdue' => SubscriptionInvoice::query()->where('status', 'overdue')->count(),
                'revenue_cents' => SubscriptionInvoice::query()->where('status', 'paid')->sum('amount_cents'),
            ],
        ]);
    }

    public function download(Request $request, SubscriptionInvoice $subscriptionInvoice)
    {
        $canManage = $request->user()?->can('subscriptions.manage') || $request->user()?->can('billing.manage');
        abort_unless($canManage || $subscriptionInvoice->user_id === $request->user()?->id, 403);

        $pdf = $this->buildBrandedPdf($subscriptionInvoice->load(['user', 'club', 'plan']), app(AirmiusLegalProfile::class));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.$subscriptionInvoice->number.'.pdf"',
        ]);
    }

    public function markPaid(Request $request, SubscriptionInvoice $subscriptionInvoice)
    {
        abort_unless($request->user()->can('subscriptions.manage') || $request->user()->can('billing.manage'), 403);

        if ($subscriptionInvoice->payment_checkout_id) {
            app(SubscriptionCheckoutActivationService::class)->activate(
                $subscriptionInvoice->checkout()->firstOrFail(),
                $request->user()->id,
                $subscriptionInvoice->id,
            );

            return back()->with('success', __('subscription.responses.bank_transfer_paid'));
        }

        $invoice = DB::transaction(function () use ($request, $subscriptionInvoice) {
            $invoice = SubscriptionInvoice::query()->lockForUpdate()->findOrFail($subscriptionInvoice->id);
            abort_unless(in_array($invoice->status, ['open', 'awaiting_transfer', 'overdue'], true)
                && ! $invoice->payment_checkout_id, 422, __('subscription.validation.payment_not_open'));

            if ($invoice->subscription_id) {
                $query = match ($invoice->subscription_type) {
                    'club' => \App\Models\ClubSubscription::query()->where('club_id', $invoice->club_id),
                    'user' => \App\Models\UserSubscription::query()->where('user_id', $invoice->user_id),
                    default => null,
                };
                $subscription = $query?->where('subscription_plan_id', $invoice->subscription_plan_id)
                    ->lockForUpdate()->find($invoice->subscription_id);
                abort_unless($subscription && in_array($subscription->status, ['active', 'past_due', 'restricted', 'cancels_at_period_end'], true),
                    422, __('subscription.validation.payment_not_open'));

                $changes = [
                    'grace_period_ends_at' => null, 'access_restricted_at' => null,
                    'payment_issue_email_sent_at' => null,
                ];
                if (! $subscription->cancel_at_period_end && $subscription->status !== 'cancels_at_period_end') {
                    $changes['status'] = 'active';
                    if ($invoice->billing_period_end && (! $subscription->current_period_ends_at
                        || $invoice->billing_period_end->gt($subscription->current_period_ends_at))) {
                        $changes['current_period_ends_at'] = $invoice->billing_period_end;
                        $changes['next_invoice_at'] = $invoice->billing_period_end;
                    }
                }
                $subscription->forceFill($changes)->save();
            }

            $invoice->forceFill([
                'status' => 'paid', 'paid_at' => now(),
                'meta' => array_merge($invoice->meta ?? [], [
                    'manually_marked_paid_at' => now()->toIso8601String(),
                    'manually_marked_paid_by' => $request->user()->id,
                ]),
            ])->save();

            return $invoice;
        });

        if ($invoice->user_id) {
            AppNotification::sendLocalized(
                $invoice->user_id,
                'subscription.invoice.paid',
                'subscription.notifications.paid_title',
                'subscription.notifications.paid_body',
                ['invoice' => $invoice->number],
                [
                'subscription_invoice_id' => $invoice->id,
                ],
            );
        }

        return back()->with('success', 'Rechnung wurde als bezahlt markiert und das Abo wurde aktiviert.');
    }

    private function resource(SubscriptionInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'title' => $invoice->title,
            'amount' => number_format($invoice->amount_cents / 100, 2, ',', '.').' '.$invoice->currency,
            'amount_cents' => $invoice->amount_cents,
            'currency' => $invoice->currency,
            'status' => $invoice->status,
            'payment_method' => $invoice->payment_method,
            'payment_reference' => $invoice->payment_reference,
            'issued_at' => $invoice->issued_at?->toDateString(),
            'due_at' => $invoice->due_at?->toDateString(),
            'paid_at' => $invoice->paid_at?->toDateString(),
            'checkout_id' => $invoice->payment_checkout_id,
            'checkout_status' => $invoice->checkout?->status,
            'provider_checkout_id' => $invoice->checkout?->provider_checkout_id,
            'user' => $invoice->user,
            'club' => $invoice->club,
            'plan' => $invoice->plan,
        ];
    }

    private function buildBrandedPdf(SubscriptionInvoice $invoice, AirmiusLegalProfile $legalProfile): string
    {
        $pdf = new AirmiusPdfDocument();
        $profile = $legalProfile->data();
        $bank = $legalProfile->bank();
        $recipient = $invoice->recipient_snapshot ?? [];
        $recipientName = ($recipient['club_name'] ?? null) ?: ($invoice->club?->name
            ?: ($recipient['name'] ?? $invoice->user?->name ?? $invoice->user?->email ?? '-'));
        $recipientEmail = $recipient['email'] ?? $invoice->user?->email ?? '';
        $amount = $pdf->money($invoice->amount_cents, $invoice->currency);
        $period = ($invoice->billing_period_start?->format('d.m.Y') ?? '-').' - '.($invoice->billing_period_end?->format('d.m.Y') ?? '-');
        $issuedAt = $invoice->issued_at?->format('d.m.Y') ?? now()->format('d.m.Y');
        $dueAt = $invoice->due_at?->format('d.m.Y') ?? '-';
        $paidAt = $invoice->paid_at?->format('d.m.Y') ?? '-';
        $statusLabel = $this->statusLabel($invoice->status);
        $paymentMethod = $this->paymentMethodLabel($invoice->payment_method);

        $pdf->header(
            'RECHNUNG',
            $invoice->number,
            'Sport. Vereine. Wachstum.',
            $profile['brand_name'] ?? null,
            'Rechnungsnummer',
            'invoice'
        );

        // Meta cards
        $pdf->card(48, 632, 150, 54, 'Datum', $issuedAt);
        $pdf->card(222, 632, 150, 54, 'Fällig bis', $dueAt);
        $pdf->card(396, 632, 150, 54, 'Betrag', $amount, true);

        // Recipient and payment summary
        $pdf->sectionTitle('Leistungsempfänger', 48, 585);
        $pdf->text($recipientName, 48, 562, 13, true);
        if ($recipientEmail !== '') {
            $pdf->text($recipientEmail, 48, 544, 10, false, AirmiusPdfDocument::SLATE);
        }
        if ($invoice->club) {
            $pdf->text('Verein: '.$invoice->club->name, 48, 528, 10, false, AirmiusPdfDocument::SLATE);
        }
        $pdf->issuerBlock($profile, 48, 497);

        $pdf->sectionTitle('Status', 396, 585);
        $pdf->statusPill($statusLabel, $invoice->status, 396, 552);
        $pdf->labelValue('Zahlungsart', $paymentMethod, 396, 528);
        $pdf->labelValue('Bezahlt am', $paidAt, 396, 504);

        // Line item table
        $pdf->sectionTitle('Leistung', 48, 382);
        $pdf->invoiceTableHeader(48, 339, 498);
        $pdf->text($invoice->title ?: 'Airmius Abo', 64, 315, 11, true);
        $pdf->text($invoice->description ?: ($invoice->plan?->name ?: '-'), 64, 298, 9, false, AirmiusPdfDocument::SLATE, 250);
        $pdf->text($period, 330, 315, 9, false, AirmiusPdfDocument::SLATE);
        $pdf->text($amount, 487, 315, 11, true);
        $pdf->strokeColor(...AirmiusPdfDocument::BORDER)->line(48, 279, 546, 279);

        // Totals
        $pdf->text('Zwischensumme', 365, 244, 10, false, AirmiusPdfDocument::SLATE);
        $pdf->text($amount, 488, 244, 10);
        $pdf->text('Gesamtbetrag', 365, 216, 14, true);
        $pdf->text($amount, 474, 216, 14, true, AirmiusPdfDocument::BLUE);

        // Payment details
        $pdf->sectionTitle('Zahlungsinformationen', 48, 244);
        $pdf->labelValue('Verwendungszweck', $invoice->payment_reference ?: $invoice->number, 48, 216, 190);
        $pdf->labelValue('Kontoinhaber', $bank['holder'], 48, 192, 190);
        $pdf->labelValue('Bank', $bank['bank_name'], 48, 168, 190);
        $pdf->labelValue('IBAN', $bank['iban'], 48, 144, 190);
        $pdf->labelValue('BIC', $bank['bic'], 48, 120, 190);

        if (filled($profile['small_business_notice'])) {
            $pdf->text($profile['small_business_notice'], 48, 104, 8, false, AirmiusPdfDocument::SLATE, 95);
        }
        if (filled($profile['invoice_note'])) {
            $pdf->text($profile['invoice_note'], 48, 92, 8, false, AirmiusPdfDocument::SLATE, 95);
        }

        return $pdf->legalFooter($profile)->render();
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'paid' => 'Bezahlt',
            'open' => 'Offen',
            'awaiting_transfer' => 'Wartet auf Überweisung',
            'overdue' => 'Überfällig',
            'cancelled' => 'Storniert',
            default => $status ?: '-',
        };
    }

    private function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'bank_transfer' => 'Überweisung',
            default => $method ?: '-',
        };
    }

}
