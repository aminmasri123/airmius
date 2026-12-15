<?php

use App\Models\Club;
use App\Models\Invoice;
use App\Models\OperatingContract;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Spatie\Permission\Models\Permission;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ($argv[1] ?? null) !== 'seed-admin-assignments') {
    throw new RuntimeException('An isolated assignment database is required.');
}

if (isset($argv[2])) {
    $key = $argv[2];
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Missing synthetic assignment key.');
    }
    $manager = User::where('email', "qa-assign-$key@airmius.test")->sole();
    $payer = User::where('email', "qa-payer-$key@airmius.test")->sole();
    $invoice = Invoice::where('number', "QA-$key-001")->sole();
    $payment = Payment::where('invoice_id', $invoice->id)->sole();
    $contract = OperatingContract::where('name', "QA Vertrag $key")->sole();
    if ($payment->user_id !== $payer->id || $payment->club_id !== $invoice->club_id
        || $payment->status !== 'pending' || $payment->paid_at !== null || $payment->notes !== "Prüfung 🧾 $key"
        || $invoice->status !== 'overdue' || $contract->owner_user_id !== $payer->id
        || $contract->payment_method !== null || $contract->currency !== 'CHF'
        || $contract->cancellation_period_days !== 0 || ! $manager->can('finance.edit')) {
        throw new RuntimeException('Unexpected local assignment or payment state.');
    }
    $manager->revokePermissionTo('finance.edit');
    $manager->revokePermissionTo('billing.manage');
    echo 'QA_ASSIGNMENTS_VERIFIED'.PHP_EOL;
    return;
}

$sample = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $manager = User::factory()->create([
        'name' => 'QA Verwaltung', 'email' => "qa-assign-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    foreach (['finance.edit', 'finance.view', 'billing.manage'] as $name) {
        $manager->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }
    $payer = User::factory()->create(['name' => "Zürich $key", 'email' => "qa-payer-$key@airmius.test"]);
    $club = Club::factory()->create(['owner_id' => $manager->id, 'name' => "Zielverein $key"]);
    for ($i = 1; $i <= 251; $i++) {
        $n = sprintf('%03d', $i);
        if ($i < 251) {
            User::factory()->create(['name' => "Person $key $n", 'email' => "qa-user-$key-$n@airmius.test"]);
            Club::factory()->create(['owner_id' => $manager->id, 'name' => "Club $key $n"]);
        }
        $invoice = Invoice::create([
            'number' => "QA-$key-$n", 'title' => 'Beitrag', 'club_id' => $club->id,
            'user_id' => $payer->id, 'amount' => 12, 'source' => 'custom',
            'status' => 'overdue', 'due_date' => today()->subWeek(),
        ]);
        if ($i === 1) {
            $invoiceId = $invoice->id;
        }
    }
    $contract = OperatingContract::create([
        'name' => "QA Vertrag $key", 'category' => 'software', 'status' => 'active', 'currency' => 'CHF',
        'amount' => 0, 'billing_interval' => 'monthly', 'payment_method' => null, 'cancellation_period_days' => 0,
    ]);

    return ['key' => $key, 'payer' => $payer->id, 'club' => $club->id, 'contract' => $contract->id, 'invoice' => $invoiceId];
});
echo 'QA_ASSIGNMENTS='.json_encode($sample, JSON_THROW_ON_ERROR).PHP_EOL;
