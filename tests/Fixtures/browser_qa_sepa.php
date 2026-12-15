<?php

use App\Models\Club;
use App\Models\ClubYearPeriod;
use App\Models\Invoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ClubInvoicePaymentService;
use App\Services\ClubSepaBatchService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Only included after the CLI fixture has verified its isolated SQLite database.
$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $person = function (string $name, string $role) use ($suffix) {
        $user = User::factory()->create([
            'email' => "qa-{$name}-{$suffix}@airmius.test", 'name' => "QA {$name} {$suffix}",
            'birth_date' => '1985-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole($role);

        return $user;
    };
    $owner = $person('leitung', 'club_admin');
    $reviewer = $person('kasse', 'club_admin');
    $member = $person('mitglied', 'player');
    $club = Club::create([
        'name' => "QA SEPA {$suffix}", 'owner_id' => $owner->id, 'verification_status' => 'verified',
        'sepa_creditor_id' => 'DE98ZZZ09999999999', 'sepa_iban' => 'DE02120300000000202051',
    ]);
    $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
    $club->users()->attach($reviewer->id, [
        'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
    ]);
    $club->users()->attach($member->id, [
        'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
        'sepa_iban' => 'DE12500105170648489890', 'sepa_mandate_reference' => 'TEST-'.$suffix,
        'sepa_mandate_signed_on' => today()->subDays(60)->toDateString(), 'sepa_mandate_active' => true,
    ]);
    $plan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], ['name' => 'Pro', 'target_actor' => 'verein', 'is_active' => true]);
    $club->currentSubscription()->updateOrCreate([], ['subscription_plan_id' => $plan->id, 'status' => 'active']);
    $invoice = fn ($key, $due) => Invoice::create([
        'club_id' => $club->id, 'user_id' => $member->id, 'number' => "QA-{$key}-{$suffix}",
        'title' => 'Beitrag '.$key, 'amount' => 100, 'status' => 'open', 'due_date' => $due,
    ]);
    $today = today();
    ClubYearPeriod::firstOrCreate(['club_id' => $club->id, 'type' => 'business'], [
        'name' => 'QA Jahr', 'starts_on' => $today->copy()->startOfYear(), 'ends_on' => $today->copy()->endOfYear(),
    ]);
    $previous = $today->copy()->subDays(3)->toDateString();
    $next = $today->copy()->addDays(18)->toDateString();
    // Historical member with an outstanding invoice. The normal exit flow blocks outstanding debt.
    $former = $person('ausgetreten', 'player');
    $club->users()->attach($former->id, ['role' => 'member', 'membership_status' => 'active']);
    $own = Invoice::create([
        'club_id' => $club->id, 'user_id' => $former->id, 'number' => "QA-AUSTRITT-{$suffix}",
        'title' => 'Beitrag vor Austritt', 'amount' => 36, 'status' => 'open', 'due_date' => $next,
    ]);
    $club->users()->updateExistingPivot($former->id, [
        'membership_status' => 'ended', 'membership_ends_on' => $previous, 'membership_ended_at' => $previous,
    ]);
    $future = $invoice('NEU', $next);
    // Put the requested invoice beyond the management screen's 60 newest rows.
    foreach (range(1, 60) as $index) {
        $invoice('SPAETER-'.$index, $today->copy()->addDays(35)->toDateString());
    }
    $history = Carbon::withTestNow($today->copy()->subDays(22)->setTime(12, 0), function () use ($previous, $invoice, $club, $owner, $reviewer) {
        $old = $invoice('ALT', $previous);
        app(ClubInvoicePaymentService::class)->record($old, ['amount' => 20, 'method' => 'cash'], $owner);
        $service = app(ClubSepaBatchService::class);
        $batch = $service->create($club, $owner, [
            'invoice_ids' => [$old->id], 'collection_date' => $previous, 'notice_days' => 14,
        ]);
        $service->approve($batch, $reviewer, true);
        $service->recordNotice($batch, $reviewer, [
            'sent_on' => today()->toDateString(), 'channel' => 'letter', 'reference' => 'QA Brief',
        ]);
        $service->export($batch, $reviewer);

        return ['id' => $batch->id, 'reference' => $batch->reference, 'invoice' => $old->number, 'invoiceId' => $old->id];
    });

    return [
        'former' => $former->email, 'formerBill' => $own->number,
        'owner' => $owner->email, 'reviewer' => $reviewer->email, 'member' => $member->email,
        'club' => $club->id, 'history' => $history, 'next' => $next, 'previous' => $previous,
        'today' => $today->toDateString(), 'invoice' => $future->number, 'invoiceId' => $future->id,
    ];
});
echo 'BROWSER_QA_SEPA='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
