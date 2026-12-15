<?php

use App\Models\Club;
use App\Models\ClubFinanceEntry;
use App\Models\ClubYearPeriod;
use App\Models\ClubMoneyAccount;
use App\Models\Invoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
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
        'name' => "QA Finanzen {$suffix}", 'owner_id' => $owner->id, 'verification_status' => 'verified',
    ]);
    $club->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
    $club->users()->attach($reviewer->id, [
        'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
    ]);
    $club->users()->attach($member->id, [
        'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
    ]);
    $plan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], ['name' => 'Pro', 'target_actor' => 'verein', 'is_active' => true]);
    $club->currentSubscription()->updateOrCreate([], ['subscription_plan_id' => $plan->id, 'status' => 'active']);

    $year = today()->year;
    $periods = [];
    foreach ([$year - 1, $year] as $y) {
        $periods[$y] = ClubYearPeriod::firstOrCreate([
            'club_id' => $club->id, 'type' => 'business', 'starts_on' => "{$y}-01-01",
        ], ['name' => "QA Jahr {$y}", 'ends_on' => "{$y}-12-31"]);
    }

    $previous = $year - 1;
    foreach ([
        ["{$previous}-01-01", 'income', 25.10], ["{$previous}-12-31", 'income', 0.20],
        ["{$previous}-12-31", 'expense', 11.10], ["{$year}-01-01", 'income', 50.03],
    ] as [$date, $type, $amount]) {
        ClubFinanceEntry::create([
            'club_id' => $club->id, 'user_id' => $owner->id, 'type' => $type, 'account' => 'bank',
            'title' => 'QA '.$date, 'amount' => $amount, 'booked_on' => $date,
        ]);
    }

    $delegated = $person('mitgliederverwaltung', 'club_admin');
    $club->users()->attach($delegated->id, [
        'role' => 'manager', 'roles' => ['manager'], 'membership_status' => 'active',
        'permission_overrides' => ['members.manage' => true, 'finance.view' => false, 'finance.manage' => false],
    ]);
    $basic = Club::create(['owner_id' => $owner->id, 'name' => "QA Basis {$suffix}", 'verification_status' => 'verified']);
    $basic->users()->syncWithoutDetaching([$owner->id => ['role' => 'owner', 'membership_status' => 'active']]);
    $starter = SubscriptionPlan::firstOrCreate(['slug' => 'starter'], ['name' => 'Starter', 'target_actor' => 'verein', 'is_active' => true]);
    $basic->currentSubscription()->updateOrCreate([], ['subscription_plan_id' => $starter->id, 'status' => 'active']);

    $cash = ClubMoneyAccount::create(['club_id' => $club->id, 'name' => 'Vereinskasse Test', 'type' => 'cash', 'is_active' => true]);
    $invoice = Invoice::create([
        'club_id' => $club->id, 'user_id' => $member->id, 'number' => 'QA-Beitrag-'.$suffix,
        'title' => 'Beitrag Test', 'amount' => 28.39, 'status' => 'open', 'due_date' => today()->toDateString(),
    ]);

    return [
        'delegated' => $delegated->email, 'basic' => $basic->id,
        'cash' => $cash->id, 'invoice' => $invoice->id,
        'owner' => $owner->email, 'reviewer' => $reviewer->email, 'member' => $member->email,
        'memberId' => $member->id, 'memberName' => $member->name, 'club' => $club->id,
        'old' => $periods[$previous]->id, 'current' => $periods[$year]->id, 'year' => $year,
        'oldName' => $periods[$previous]->name, 'currentName' => $periods[$year]->name,
    ];
});
echo 'BROWSER_QA_FUNDS='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
