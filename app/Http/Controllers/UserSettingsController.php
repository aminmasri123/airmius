<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Sport;
use App\Models\SubscriptionInvoice;
use App\Models\UserRoleApplication;
use App\Services\PrivacyCenterService;
use App\Services\UpdateUserSettings;
use App\Services\Training\AthleteSportProfileService;
use App\Support\BillingOverview;
use App\Support\AppFooterNavigation;
use App\Support\NavigationModules;
use App\Support\NotificationRouting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserSettingsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(
        Request $request,
        AthleteSportProfileService $sportProfiles,
        PrivacyCenterService $privacyCenter,
    ) {
        $user = $request->user();
        $activeTab = $this->activeSettingsTab($request);

        return Inertia::render('Auth/Dashboard/Settings/Index', [
            'activeSettingsTab' => $activeTab,
            'profileAddress' => $user->only([
                'country',
                'street',
                'house_number',
                'postal_code',
                'city',
                'state',
            ]),
            'privacySettings' => $user->only([
                'default_post_visibility',
                'profile_visibility',
                'direct_message_privacy',
                'friend_request_privacy',
                'ads_personalization_consent',
                'ads_measurement_consent',
                'product_analytics_consent',
            ]),
            'notificationPreferences' => [
                'channels' => NotificationRouting::preferencesFor($user),
                'quiet_time' => $user->notification_quiet_time ?: 'late',
            ],
            'navigationModules' => NavigationModules::payload($user),
            'appFooterNavigation' => AppFooterNavigation::payload($user->app_footer_navigation),
            'eventDefaults' => [
                'radius_km' => $user->event_radius_km,
                'sport_ids' => $user->event_default_sport_ids ?? [],
                'filters' => $user->event_default_filters ?? [],
            ],
            'sports' => $this->forTabs($activeTab, ['address', 'roles', 'sport-profile'], fn () => Sport::query()
                ->where('is_active', true)
                ->with(['skills' => fn ($query) => $query
                    ->select('id', 'sport_id', 'key', 'name')
                    ->orderBy('sort_order')
                    ->orderBy('name')])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category'])),
            'sportProfiles' => $this->forTabs(
                $activeTab,
                ['sport-profile'],
                fn () => $sportProfiles->settingsPayload($user),
            ),
            'billingHistory' => $this->forTabs(
                $activeTab,
                ['billing'],
                fn () => $this->billingHistory($user, $request->query('invoice')),
            ),
            'currentUserSubscriptions' => $this->forTabs($activeTab, ['billing'], fn () => $user
                ->subscriptions()
                ->with('plan:id,name,target_actor')
                ->latest('id')
                ->get()
                ->map(fn ($subscription) => [
                    'id' => $subscription->id,
                    'status' => $subscription->status,
                    'payment_provider' => $subscription->payment_provider,
                    'provider_customer_id' => $subscription->provider_customer_id,
                    'trial_ends_at' => $subscription->trial_ends_at?->toDateString(),
                    'current_period_ends_at' => $subscription->current_period_ends_at?->toDateString(),
                    'cancel_at_period_end' => $subscription->cancel_at_period_end,
                    'cancels_at' => $subscription->cancels_at?->toDateString(),
                    'plan' => $subscription->plan,
                ])),
            'privacyProviders' => $this->forTabs(
                $activeTab,
                ['privacy'],
                fn () => $privacyCenter->connectedProviders($user),
            ),
            'socialAccounts' => $this->forTabs($activeTab, ['integrations'], fn () => $user
                ->socialAccounts()
                ->latest('id')
                ->get(['id', 'provider', 'email', 'name', 'avatar_url', 'created_at'])),
            'sportIntegrations' => $this->forTabs($activeTab, ['integrations'], fn () => [
                'providers' => SportIntegrationController::localizedProviders(),
                'accounts' => $user
                    ->connectedSportAccounts()
                    ->latest('id')
                    ->get(['id', 'provider', 'display_name', 'status', 'last_synced_at', 'sync_summary', 'created_at'])
                    ->map(fn ($account) => [
                        ...$account->toArray(),
                        'sync_summary' => $account->publicSyncSummary(),
                    ]),
                'activities' => $user
                    ->connectedSportActivities()
                    ->latest('started_at')
                    ->limit(20)
                    ->get(['id', 'provider', 'activity_type', 'title', 'started_at', 'duration_seconds', 'distance_meters', 'calories', 'metrics', 'image_path'])
                    ->map(fn ($activity) => [
                        ...$activity->toArray(),
                        'image_url' => $activity->image_path ? Storage::disk('public')->url($activity->image_path) : null,
                    ]),
            ]),
            'userRoles' => $this->forTabs($activeTab, ['roles'], fn () => $user
                ->roles()
                ->withCount('permissions')
                ->orderBy('name')
                ->get(['id', 'name', 'description'])
                ->map(fn ($role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description,
                    'permissions_count' => $role->permissions_count,
                ])),
            'roleApplications' => $this->forTabs($activeTab, ['roles'], fn () => $user
                ->roleApplications()
                ->latest('requested_at')
                ->get()
                ->map(fn (UserRoleApplication $application) => [
                    'id' => $application->id,
                    'type' => $application->type,
                    'status' => $application->status,
                    'message' => $application->message,
                    'application_data' => $application->application_data ?? [],
                    'review_notes' => $application->review_notes,
                    'role_activated' => (bool) $application->role_activated,
                    'requested_at' => $application->requested_at?->toJSON(),
                    'reviewed_at' => $application->reviewed_at?->toJSON(),
                ])),
            'activities' => $this->forTabs($activeTab, ['activities'], fn () => Activity::query()
                ->where('user_id', $user->id)
                ->with([
                    'club:id,name',
                    'team:id,name',
                ])
                ->latest('id')
                ->limit(50)
                ->get(['id', 'user_id', 'club_id', 'team_id', 'type', 'data', 'created_at'])),
        ]);
    }

    public function trainerApplication(Request $request)
    {
        $application = $request->user()->roleApplications()
            ->where('type', 'trainer')
            ->latest('requested_at')
            ->first();

        return Inertia::render('Auth/Dashboard/RoleApplications/Trainer', [
            'sports' => Sport::query()
                ->where('is_active', true)
                ->with(['skills' => fn ($query) => $query
                    ->select('id', 'sport_id', 'key', 'name')
                    ->orderBy('sort_order')
                    ->orderBy('name')])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'category']),
            'application' => $application ? [
                'id' => $application->id,
                'status' => $application->status,
                'message' => $application->message,
                'application_data' => $application->application_data ?? [],
                'review_notes' => $application->review_notes,
            ] : null,
        ]);
    }

    private function activeSettingsTab(Request $request): string
    {
        $tab = (string) $request->query('tab', 'profile');

        return in_array($tab, [
            'profile',
            'address',
            'billing',
            'roles',
            'areas',
            'activities',
            'integrations',
            'design',
            'language',
            'notifications',
            'privacy',
            'sport-profile',
            'security',
        ], true) ? $tab : 'profile';
    }

    private function forTabs(string $activeTab, array $tabs, callable $resolver): mixed
    {
        if (request()->headers->has('X-Inertia-Partial-Data')) {
            return Inertia::optional($resolver);
        }

        return in_array($activeTab, $tabs, true)
            ? $resolver()
            : Inertia::optional($resolver);
    }

    private function billingHistory($user, mixed $target): array
    {
        $owned = Invoice::query()
            ->ownedBy($user)
            ->with('club:id,name,sepa_account_holder,sepa_iban,sepa_bic');
        $clubInvoices = (clone $owned)->latest('id')->limit(30)->get();
        $payments = Payment::query()
            ->where('user_id', $user->id)
            ->with(['club:id,name', 'invoice:id,number,title'])
            ->latest('id')
            ->limit(30)
            ->get();
        $subscriptions = SubscriptionInvoice::query()
            ->where('user_id', $user->id)
            ->with(['club:id,name', 'plan:id,name', 'checkout:id,status,provider']);
        $subscriptionInvoices = (clone $subscriptions)->latest('id')->limit(30)->get();
        // Keep the summary independent of opening a notification for an older invoice.
        $summary = BillingOverview::memberBillingSummary($clubInvoices, $subscriptionInvoices, $payments);
        $focus = null;
        if (is_string($target) && preg_match('/^(club_invoice|subscription_invoice)-([1-9][0-9]{0,18})$/D', $target, $match)
            && (string) (int) $match[2] === $match[2]) {
            $club = $match[1] === 'club_invoice';
            $rows = $club ? $clubInvoices : $subscriptionInvoices;
            $invoice = $rows->find((int) $match[2]);
            if (! $invoice) {
                $invoice = ($club ? $owned : $subscriptions)->find((int) $match[2]);
                if ($invoice) {
                    $rows->prepend($invoice);
                }
            }
            if ($invoice) {
                $focus = $target;
            }
        }

        return [
            'summary' => $summary,
            'focus' => $focus,
            'target_unavailable' => $target !== null && $focus === null,
            'airmius_bank' => [
                'bank_account_holder' => Setting::valueFor('billing_bank_account_holder', 'Airmius'),
                'bank_name' => Setting::valueFor('billing_bank_name', ''),
                'iban' => Setting::valueFor('billing_iban', ''),
                'bic' => Setting::valueFor('billing_bic', ''),
            ],
            'invoices' => $clubInvoices
                ->map(fn (Invoice $invoice) => $this->memberInvoicePayload($invoice))
                ->values(),
            'payments' => $payments,
            'subscription_invoices' => $subscriptionInvoices,
        ];
    }

    private function memberInvoicePayload(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'download_url' => route('auth.billing.invoices.download', ['kind' => 'club_invoice', 'invoice' => $invoice->id]),
            'club_id' => $invoice->club_id,
            'user_id' => $invoice->user_id,
            'number' => $invoice->number,
            'title' => $invoice->title,
            'description' => $invoice->description,
            'amount' => $invoice->amount,
            ...$invoice->balancePayload(),
            'status' => $invoice->status,
            'status_label' => $invoice->statusLabel(),
            'source' => $invoice->source,
            'billing_period_start' => $invoice->billing_period_start?->toDateString(),
            'billing_period_end' => $invoice->billing_period_end?->toDateString(),
            'due_date' => $invoice->due_date?->toJSON(),
            'issued_at' => $invoice->issued_at?->toJSON(),
            'paid_at' => $invoice->paid_at?->toJSON(),
            'club' => $invoice->club ? [
                'id' => $invoice->club->id,
                'name' => $invoice->club->name,
                'sepa_account_holder' => $invoice->club->sepa_account_holder,
                'sepa_iban' => $invoice->club->sepa_iban,
                'sepa_bic' => $invoice->club->sepa_bic,
            ] : null,
            'created_at' => $invoice->created_at?->toJSON(),
            'updated_at' => $invoice->updated_at?->toJSON(),
        ];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, UpdateUserSettings $settings)
    {
        $data = $request->validate([
            'theme' => ['nullable', 'in:air,dark,system,womanly,champion,sprint,arena,pulse,trail,bazaar,vital'],
            'country' => ['sometimes', 'required', 'string', 'size:2'],
            'street' => ['nullable', 'string', 'max:255'],
            'house_number' => ['nullable', 'string', 'max:40'],
            'postal_code' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'event_radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'event_default_sport_ids' => ['nullable', 'array'],
            'event_default_sport_ids.*' => ['integer', 'exists:sports,id'],
            'default_post_visibility' => ['sometimes', 'required', Rule::in(\App\Models\Post::VISIBILITIES)],
            'profile_visibility' => ['nullable', 'in:public,private,friends'],
            'direct_message_privacy' => ['nullable', 'in:everyone,friends'],
            'friend_request_privacy' => ['nullable', 'in:everyone,friends'],
            'notification_channels' => ['nullable', 'array'],
            'notification_channels.*' => ['boolean'],
            'notification_quiet_time' => ['nullable', Rule::in(['none', 'late', 'early', 'weekend'])],
            'ads_personalization_consent' => ['boolean'],
            'ads_measurement_consent' => ['boolean'],
            'product_analytics_consent' => ['boolean'],
            'enabled_navigation_modules' => ['nullable', 'array'],
            'enabled_navigation_modules.*' => ['string', Rule::in(NavigationModules::keys())],
            'app_footer_navigation' => ['nullable', 'array', 'min:3', 'max:5'],
            'app_footer_navigation.*' => ['string', 'distinct', Rule::in(AppFooterNavigation::keys())],
        ]);

        $settings->apply($request->user(), $data);

        return back()->with('success', __('notification_settings.responses.settings_saved'));
    }

    public function updateSportProfile(Request $request, Sport $sport, AthleteSportProfileService $sportProfiles)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'wants_to_learn', 'coach', 'interested'])],
            'experience_level' => ['required', Rule::in(['beginner', 'intermediate', 'advanced', 'expert', 'elite'])],
            'visibility' => ['required', Rule::in(['private', 'trainer', 'public'])],
            'metrics' => ['nullable', 'array'],
            'metric_visibility' => ['nullable', 'array'],
            'unknown_metrics' => ['nullable', 'array'],
        ]);

        $sportProfiles->updateProfile($request->user(), $sport, $data);

        return back();
    }

    public function destroySportProfile(Request $request, Sport $sport)
    {
        $request->user()
            ->sportProfiles()
            ->where('sport_id', $sport->id)
            ->delete();

        return back();
    }

    public function cancelOpenPayment(Request $request, SubscriptionInvoice $subscriptionInvoice)
    {
        abort_unless($subscriptionInvoice->user_id === $request->user()->id, 403);

        $checkout = $subscriptionInvoice->checkout;
        $isOpenInvoice = in_array($subscriptionInvoice->status, ['open', 'awaiting_transfer', 'overdue'], true);
        $isOpenCheckout = $checkout && in_array($checkout->status, ['pending', 'awaiting_transfer'], true);

        if (! $isOpenInvoice || ! $isOpenCheckout) {
            return back()->with('error', 'Nur offene Airmius-Zahlungen können abgebrochen werden.');
        }

        DB::transaction(function () use ($subscriptionInvoice, $checkout) {
            $checkout->forceFill([
                'status' => 'cancelled',
                'payload' => array_merge($checkout->payload ?? [], [
                    'cancelled_by_user_at' => now()->toIso8601String(),
                ]),
            ])->save();

            $subscriptionInvoice->forceFill([
                'status' => 'cancelled',
                'meta' => array_merge($subscriptionInvoice->meta ?? [], [
                    'cancelled_by_user_at' => now()->toIso8601String(),
                ]),
            ])->save();
        });

        return back()->with('success', 'Offene Zahlung wurde abgebrochen.');
    }

    public function destroyOpenPayment(Request $request, SubscriptionInvoice $subscriptionInvoice)
    {
        abort_unless($subscriptionInvoice->user_id === $request->user()->id, 403);

        $checkout = $subscriptionInvoice->checkout;
        $isUnpaidInvoice = ! in_array($subscriptionInvoice->status, ['paid'], true) && ! $subscriptionInvoice->paid_at;
        $isDisposableCheckout = ! $checkout || in_array($checkout->status, ['pending', 'awaiting_transfer', 'cancelled'], true);

        if (! $isUnpaidInvoice || ! $isDisposableCheckout) {
            return back()->with('error', 'Bezahlte oder bereits aktivierte Zahlungen können nicht gelöscht werden.');
        }

        DB::transaction(function () use ($subscriptionInvoice, $checkout) {
            $subscriptionInvoice->delete();
            $checkout?->delete();
        });

        return back()->with('success', 'Offene Zahlung wurde gelöscht.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
