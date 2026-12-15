<?php

use App\Models\Club;
use App\Models\Setting;
use App\Models\Sponsor;
use App\Models\SponsorMembership;
use App\Models\SponsorPartnership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated sponsor test database is required.');
}

$sponsoring = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    Setting::query()->firstOrCreate(['key' => 'billing_iban'], ['value' => 'DE00000000000000000000']);
    $accounts = [];
    foreach (['brand' => 'sponsor', 'other' => 'sponsor', 'club' => 'club_admin', 'reviewer' => 'super_admin', 'newcomer' => 'sponsor', 'viewer' => 'player'] as $name => $role) {
        $accounts[$name] = User::factory()->create([
            'email' => "qa-$name-$suffix@airmius.test", 'name' => "QA $name $suffix", 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $accounts[$name]->assignRole($role);
    }
    $reviewer = $accounts['reviewer'];
    app(EnableTwoFactorAuthentication::class)($reviewer);
    $reviewer->forceFill(['two_factor_confirmed_at' => now()])->save();
    $club = Club::factory()->create([
        'owner_id' => $accounts['club']->id, 'name' => 'QA Verein '.$suffix, 'verification_status' => 'verified',
    ]);
    $club->users()->syncWithoutDetaching([$accounts['club']->id => ['membership_status' => 'active', 'role' => 'owner']]);
    $ids = [];
    foreach (['brand', 'other'] as $name) {
        $owner = $accounts[$name];
        $sponsor = Sponsor::create([
            'owner_user_id' => $owner->id, 'name' => "QA $name $suffix", 'scope' => 'platform',
            'verification_status' => 'verified', 'verified_by' => $reviewer->id, 'verified_at' => now(),
            'country_code' => 'DE', 'email' => $owner->email,
        ]);
        SponsorMembership::create([
            'sponsor_id' => $sponsor->id, 'user_id' => $owner->id, 'email' => $owner->email,
            'role' => SponsorMembership::ROLE_OWNER, 'status' => SponsorMembership::STATUS_ACTIVE, 'accepted_at' => now(),
        ]);
        $partnership = SponsorPartnership::create([
            'sponsor_id' => $sponsor->id, 'club_id' => $club->id, 'created_by' => $owner->id,
            'status' => SponsorPartnership::STATUS_ACTIVE, 'starts_at' => today()->subDays(3),
            'ends_at' => today()->addDays(100), 'contract_version' => '1.2',
            'individual_offer_terms' => "QA Vereinbarung $name $suffix",
            'budget_cents' => $name === 'brand' ? 25400 : 36500,
        ]);
        $ids[$name.'Profile'] = $sponsor->only('id', 'name') + [
            'partnership' => $partnership->id, 'terms' => $partnership->individual_offer_terms,
            'start' => $partnership->starts_at->toDateString(), 'end' => $partnership->ends_at->toDateString(),
        ];
    }

    return [
        ...array_map(fn (User $u) => $u->email, $accounts), ...$ids, 'suffix' => $suffix,
        'clubInfo' => $club->only('id', 'name', 'owner_id'), 'recovery_code' => $reviewer->recoveryCodes()[0],
    ];
});
echo 'BROWSER_QA_SPONSOR='.json_encode($sponsoring, JSON_THROW_ON_ERROR)."\n";
