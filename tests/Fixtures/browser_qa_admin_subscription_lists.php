<?php

use App\Models\PaymentCheckout;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD') || ($argv[1] ?? null) !== 'seed-plans') {
    throw new RuntimeException('An isolated subscription test database is required.');
}

$fixture = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $admin = User::factory()->create([
        'email' => "qa-admin-admin-$suffix@airmius.test", 'language' => 'de', 'country' => 'DE',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $admin->assignRole('super_admin');
    app(EnableTwoFactorAuthentication::class)($admin);
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $plan = SubscriptionPlan::firstOrFail();
    foreach (range(0, 50) as $index) {
        $number = sprintf('%02d', $index);
        $customer = User::factory()->create([
            'name' => "Testgruppe $suffix $number", 'email' => "abo-$suffix-$number@airmius.test",
            'first_name' => 'Testgruppe', 'last_name' => "$suffix $number", 'language' => 'de',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $customer->subscriptions()->create([
            'subscription_plan_id' => $plan->id, 'status' => $index ? 'active' : 'past_due',
        ]);
        PaymentCheckout::create([
            'user_id' => $customer->id, 'subscription_plan_id' => $plan->id, 'provider' => 'bank_transfer',
            'billing_interval' => 'monthly', 'amount_cents' => 1000, 'currency' => 'EUR',
            'status' => 'awaiting_transfer', 'payment_reference' => "BANK-$suffix-$number",
        ]);
    }

    return ['suffix' => $suffix, 'admin' => $admin->email, 'codes' => $admin->recoveryCodes()];
});
file_put_contents(dirname($expected).'/admin-lists.json', json_encode($fixture, JSON_THROW_ON_ERROR), LOCK_EX);
