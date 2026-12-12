<?php

use App\Models\Club;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

if (! app()->environment('browser-qa')) {
    throw new RuntimeException('This fixture requires the isolated Browser QA database.');
}

$billingFixture = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['inhaber', 'mitglied', 'finanz'] as $name) {
        $accounts[$name] = User::factory()->create([
            'name' => 'QA '.$name.' '.$suffix,
            'email' => 'qa-beitrag-'.$name.'-'.$suffix.'@airmius.test',
            'language' => 'de',
            'birth_date' => '1990-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
    }
    $accounts['inhaber']->assignRole('club_admin');
    $accounts['mitglied']->assignRole('player');
    $club = Club::factory()->create([
        'name' => 'QA Beitragsverein '.$suffix,
        'owner_id' => $accounts['inhaber']->id,
        'verification_status' => 'verified',
        'sepa_account_holder' => 'QA Synthetisches Testkonto',
        'sepa_iban' => 'DE00000000000000000000',
    ]);
    foreach (['inhaber' => 'owner', 'mitglied' => 'member', 'finanz' => 'financial_controller'] as $account => $role) {
        $club->users()->syncWithoutDetaching([$accounts[$account]->id => ['role' => $role, 'membership_status' => 'active']]);
    }
    $plan = SubscriptionPlan::query()->firstOrCreate(['slug' => 'pro'], [
        'target_actor' => 'verein', 'name' => 'Club', 'monthly_price_cents' => 2990, 'yearly_price_cents' => 29900,
        'currency' => 'EUR', 'features' => [], 'is_active' => true,
    ]);
    $club->currentSubscription()->updateOrCreate([], [
        'subscription_plan_id' => $plan->id, 'status' => 'active', 'billing_interval' => 'monthly',
    ]);

    return [
        'club_id' => $club->id,
        'club_name' => $club->name,
        'member_id' => $accounts['mitglied']->id,
        'owner_email' => $accounts['inhaber']->email,
        'member_email' => $accounts['mitglied']->email,
        'finance_email' => $accounts['finanz']->email,
    ];
});

echo 'BROWSER_QA_BILLING='.json_encode($billingFixture, JSON_THROW_ON_ERROR)."\n";
