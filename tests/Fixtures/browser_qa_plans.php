<?php

use App\Models\Club;
use App\Models\Invoice;
use App\Models\OutfitSubscriptionPlan;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\UserSubscription;
use App\Models\Setting;
use App\Models\SubscriptionCoupon;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD') || ($argv[1] ?? null) !== 'seed-plans') {
    throw new RuntimeException('An isolated subscription test database is required.');
}

$plans = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    foreach (['billing_iban' => 'DE00000000000000000000', 'billing_bank_account_holder' => 'QA Test',
        'billing_bank_name' => 'QA Nicht überweisen', 'billing_bic' => 'TESTDE00'] as $key => $value) {
        Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
    }
    $accounts = [];
    foreach (['buyer' => 'player', 'other' => 'player', 'grace' => 'player',
        'reviewer' => 'super_admin', 'manager' => 'club_admin'] as $name => $role) {
        $accounts[$name] = User::factory()->create([
            'email' => "plans-$name-$suffix@airmius.test", 'name' => "QA $name $suffix", 'language' => 'de',
            'first_name' => 'QA', 'last_name' => $name, 'country' => 'DE', 'birth_date' => '1990-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$name]->assignRole($role);
    }
    $admin = $accounts['reviewer'];
    app(EnableTwoFactorAuthentication::class)($admin);
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $club = Club::factory()->create(['owner_id' => $accounts['manager']->id, 'country' => 'DE', 'name' => 'Sportclub '.$suffix]);
    $second = Club::factory()->create(['owner_id' => $accounts['manager']->id, 'country' => 'DE', 'name' => 'Zweitverein '.$suffix]);
    $club->users()->attach($accounts['buyer']->id, ['role' => 'member', 'membership_status' => 'active']);
    $fee = Invoice::create([
        'club_id' => $club->id, 'user_id' => $accounts['buyer']->id,
        'number' => 'CLUB-'.$suffix, 'title' => 'Jahresbeitrag '.$suffix, 'amount' => '36.00',
        'status' => 'open', 'issued_at' => today(), 'due_date' => today()->addDays(15),
        'billing_period_start' => today()->startOfYear(), 'billing_period_end' => today()->endOfYear(),
    ]);
    $plans = [];
    foreach (['personal' => ['sportler', 'QA Aktiv', 950, null],
        'start' => ['verein', 'QA Vereinsstart', 1200, 1],
        'upgrade' => ['verein', 'QA Vereinsplus', 2500, 2]] as $key => [$target, $name, $price, $teams]) {
        $plans[$key] = SubscriptionPlan::firstOrCreate(['slug' => 'qa-plans-'.$key], [
            'target_actor' => $target, 'name' => $name, 'description' => 'Lokaler Testtarif',
            'features' => ['Speicher'], 'monthly_price_cents' => $price, 'yearly_price_cents' => 10 * $price,
            'currency' => 'EUR', 'team_limit' => $teams, 'storage_gb' => 7, 'member_limit' => 200,
            'minimum_term_months' => 0, 'cancellation_notice_days' => 0, 'is_active' => true, 'is_public' => true,
        ]);
    }
    $club->currentSubscription()->updateOrCreate(['club_id' => $club->id], [
        'subscription_plan_id' => $plans['start']->id, 'status' => 'active', 'current_period_ends_at' => now()->addMonth(),
    ]);
    $outfit = OutfitSubscriptionPlan::firstOrCreate(['slug' => 'qa-plans-running'], [
        'name' => 'QA Laufbox', 'description' => 'Monatliche Laufkleidung', 'monthly_price_cents' => 2990,
        'sponsor_discount_cents' => 500, 'currency' => 'EUR', 'sizes' => ['S', 'M', 'L'], 'sports' => ['Laufen'],
        'items_per_box' => 3, 'branding_type' => 'none', 'minimum_term_months' => 0,
        'pause_allowed_after_months' => 0, 'cancellation_notice_days' => 0, 'is_public' => true, 'is_active' => true,
    ]);
    $coupon = SubscriptionCoupon::create([
        'code' => 'ABO'.strtoupper($suffix), 'name' => 'QA Rabatt '.$suffix, 'scope' => 'subscription',
        'type' => 'fixed', 'value_cents' => 150, 'max_redemptions' => 1, 'is_active' => true,
    ]);
    $overdue = UserSubscription::create([
        'user_id' => $accounts['grace']->id, 'subscription_plan_id' => $plans['personal']->id,
        'payment_provider' => 'bank_transfer', 'billing_interval' => 'monthly', 'status' => 'past_due',
        'current_period_ends_at' => now()->subDay(), 'grace_period_ends_at' => now()->addDays(5),
    ]);
    $late = SubscriptionInvoice::create([
        'user_id' => $accounts['grace']->id, 'subscription_plan_id' => $plans['personal']->id,
        'subscription_type' => 'user', 'subscription_id' => $overdue->id, 'number' => 'LATE-'.$suffix,
        'title' => 'QA Verlängerung '.$suffix, 'status' => 'open', 'amount_cents' => 950, 'currency' => 'EUR',
        'billing_period_start' => today()->subDay(), 'billing_period_end' => today()->addMonth(),
        'issued_at' => now()->subWeek(), 'due_at' => now()->subDay(), 'payment_method' => 'bank_transfer',
    ]);
    return [
        ...array_map(fn (User $u) => $u->email, $accounts), 'suffix' => $suffix,
        'recovery_code' => $admin->recoveryCodes()[0], 'buyerId' => $accounts['buyer']->id,
        'teamToken' => $accounts['manager']->createToken('qa-plans', ['*'], now()->addMinutes(10))->plainTextToken,
        'plans' => array_map(fn (SubscriptionPlan $p) => $p->only('id', 'name'), $plans),
        'outfit' => $outfit->only('id', 'name'), 'coupon' => $coupon->code,
        'club' => $club->only('id', 'name'), 'second' => $second->only('id', 'name'),
        'fee' => $fee->only('id', 'number'), 'late' => $late->only('id', 'number'),
    ];
});
echo 'BROWSER_QA_PLANS='.json_encode($plans, JSON_THROW_ON_ERROR)."\n";
