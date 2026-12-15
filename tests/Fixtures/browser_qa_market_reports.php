<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\AdminMarketReportSamples;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ($argv[1] ?? null) !== 'seed-market-reports') {
    throw new RuntimeException('An isolated marketplace report database is required.');
}

if (isset($argv[2])) {
    $key = $argv[2];
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Missing synthetic report key.');
    }
    User::where('email', "qa-reports-$key@airmius.test")->sole()->revokePermissionTo('subscriptions.manage');
    echo 'QA_REPORTS_REVOKED'.PHP_EOL;
    return;
}

$sample = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $manager = User::factory()->create([
        'name' => 'QA Berichte', 'email' => "qa-reports-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $manager->givePermissionTo(Permission::findOrCreate('subscriptions.manage', 'web'));

    if (getenv('AIRMIUS_BROWSER_QA_SUITE') === 'commerce-catalog') {
        return \Tests\Fixtures\AdminCommerceCatalogSamples::create($key);
    }

    if (getenv('AIRMIUS_BROWSER_QA_SUITE') === 'commerce-reports') {
        if (! \App\Models\CommerceOrder::where('tax_country', 'DE')->exists()) {
            foreach ([['EUR', 'completed'], ['eur', 'completed'], ['USD', 'completed'], ['USD', 'pending']] as [$currency, $status]) {
                \App\Models\CommerceOrder::create([
                    'type' => 'marketplace_product', 'provider' => 'bank_transfer', 'status' => $status,
                    'tax_country' => 'DE', 'currency' => $currency,
                    'net_cents' => 1005, 'tax_cents' => 191, 'amount_cents' => 1196,
                ]);
            }
        }

        return ['key' => $key];
    }

    return AdminMarketReportSamples::create($key);
});
echo 'QA_MARKET_REPORTS='.json_encode($sample, JSON_THROW_ON_ERROR).PHP_EOL;
