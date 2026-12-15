<?php

namespace App\Services\Subscriptions;

use App\Models\PaymentCheckout;
use App\Models\Club;
use App\Models\SubscriptionPlan;
use App\Notifications\SubscriptionInvoicePaid;
use App\Services\UserSubscriptionActivationService;
use App\Support\AppNotification;
use App\Support\SupportedLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

final class SubscriptionCheckoutActivationService
{
    public function __construct(private readonly UserSubscriptionActivationService $userSubscriptionActivator) {}

    /** Called inside the transaction that creates the checkout. */
    public static function guardClubPlanChange(?Club $club, SubscriptionPlan $plan): void
    {
        if (! $club) {
            return;
        }
        $locked = Club::query()->lockForUpdate()->findOrFail($club->id);
        $current = $locked->subscriptionPlan();
        $pending = PaymentCheckout::where('club_id', $locked->id)->whereIn('status', ['pending', 'awaiting_transfer']);
        $switchingToShop = $plan->slug === 'verein-komplett';
        if (! $switchingToShop) {
            $pending->whereHas('plan', fn ($q) => $q->where('slug', 'verein-komplett'));
        }
        if ($pending->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['checkout' => 'Für diesen Verein ist bereits ein Tarifabschluss offen.']);
        }
        if (($switchingToShop || $current?->slug === 'verein-komplett') && $current?->monthly_price_cents > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['checkout' => 'Der Verein hat bereits einen laufenden kostenpflichtigen Tarif. Ein neuer Abschluss ist nach Ablauf möglich.']);
        }
    }

    /** @return array{checkout: PaymentCheckout, subscription: Model|null, activated: bool} */
    public function activate(PaymentCheckout $checkout, ?int $confirmedBy = null, ?int $invoiceId = null): array
    {
        $result = DB::transaction(function () use ($checkout, $confirmedBy, $invoiceId): array {
            $locked = PaymentCheckout::query()
                ->with(['coupon', 'club', 'user', 'plan'])
                ->whereKey($checkout->id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice = $locked->invoice()->lockForUpdate()->first();
            $locked->setRelation('invoice', $invoice);
            if (! in_array($locked->status, ['pending', 'awaiting_transfer'], true)
                || ($invoice && ! in_array($invoice->status, ['open', 'awaiting_transfer', 'overdue'], true))) {
                abort_if($confirmedBy !== null, 422, __('subscription.validation.payment_not_open'));
                return ['checkout' => $locked, 'subscription' => null, 'activated' => false];
            }

            if ($confirmedBy !== null) {
                abort_if($invoiceId !== null && $invoice?->id !== $invoiceId, 422, __('subscription.validation.payment_not_open'));
                $locked->payload = array_merge($locked->payload ?? [], [
                    'marked_paid_by' => $confirmedBy, 'marked_paid_at' => now()->toISOString(),
                ]);
            }
            $locked->coupon?->increment('redeemed_count');
            $periodEndsAt = $locked->billing_interval === 'yearly'
                ? now()->addYear()
                : now()->addMonth();

            if ($locked->club_id) {
                $subscription = $locked->club->currentSubscription()->updateOrCreate(
                    ['club_id' => $locked->club_id],
                    $this->subscriptionValues($locked, $periodEndsAt),
                );
            } else {
                $subscription = $locked->user->subscriptions()->updateOrCreate(
                    ['subscription_plan_id' => $locked->subscription_plan_id],
                    $this->subscriptionValues($locked, $periodEndsAt),
                );
                $this->userSubscriptionActivator->retireOtherUserSubscriptions($subscription->fresh('plan'));
            }

            $locked->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
            $locked->invoice?->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_method' => $locked->provider,
                'payment_reference' => $locked->payment_reference ?: $locked->provider_checkout_id,
                'subscription_type' => $locked->club_id ? 'club' : 'user',
                'subscription_id' => $subscription->id,
                'meta' => array_merge($locked->invoice->meta ?? [], [
                    ...($confirmedBy === null ? [] : ['manually_marked_paid_by' => $confirmedBy, 'manually_marked_paid_at' => now()->toISOString()]),
                    'provider_checkout_id' => $locked->provider_checkout_id,
                    'provider_subscription_id' => $locked->provider_subscription_id,
                    'provider_customer_id' => $locked->provider_customer_id,
                ]),
            ])->save();

            return ['checkout' => $locked->fresh(['user', 'club', 'invoice', 'plan']), 'subscription' => $subscription, 'activated' => true];
        });

        if ($result['activated']) {
            $this->notifyPaid($result['checkout']);
        }

        return $result;
    }

    private function subscriptionValues(PaymentCheckout $checkout, mixed $periodEndsAt): array
    {
        return [
            'subscription_plan_id' => $checkout->subscription_plan_id,
            'status' => 'active',
            'payment_provider' => $checkout->provider,
            'billing_interval' => $checkout->billing_interval,
            'provider_subscription_id' => $checkout->provider_subscription_id,
            'provider_customer_id' => $checkout->provider_customer_id,
            'trial_ends_at' => null,
            'current_period_ends_at' => $periodEndsAt,
            'next_invoice_at' => $periodEndsAt,
            'grace_period_ends_at' => null,
            'access_restricted_at' => null,
            'cancel_at_period_end' => false,
            'cancels_at' => null,
            'cancelled_at' => null,
        ];
    }

    private function notifyPaid(PaymentCheckout $checkout): void
    {
        $invoiceName = $checkout->invoice?->number ?: AppNotification::translatedReplacement(
            'subscription.invoice.fallback_name',
            'Subscription invoice',
        );

        AppNotification::sendLocalized(
            $checkout->user,
            'subscription.invoice.paid',
            'subscription.notifications.paid_title',
            'subscription.notifications.paid_body',
            ['invoice' => $invoiceName],
            ['subscription_invoice_id' => $checkout->invoice?->id],
            ['dedupe_key' => 'subscription-invoice:'.$checkout->invoice?->id.':paid'],
        );

        if (! $checkout->invoice || $checkout->invoice->payment_confirmation_email_sent_at || ! $checkout->user?->email) {
            return;
        }

        try {
            $locale = SupportedLocale::normalize($checkout->user->language) ?? SupportedLocale::DEFAULT;
            $checkout->user->notify((new SubscriptionInvoicePaid($checkout->invoice))->locale($locale));
            $checkout->invoice->forceFill(['payment_confirmation_email_sent_at' => now()])->save();
        } catch (Throwable) {
            // Delivery must not roll back an already confirmed payment.
        }
    }
}
