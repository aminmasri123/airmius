<?php

use App\Models\Club;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-guest-journeys' || ! app()->environment('browser-qa')
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== realpath($database)) {
    throw new RuntimeException('Expected an isolated browser QA instance.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(5));
    SubscriptionPlan::firstOrCreate(['slug' => 'qa-guest-public'], [
        'target_actor' => 'sportler', 'name' => 'QA Gasttarif', 'description' => 'Lokaler Testtarif',
        'features' => ['Speicher'], 'monthly_price_cents' => 950, 'yearly_price_cents' => 9500,
        'currency' => 'EUR', 'storage_gb' => 7, 'minimum_term_months' => 0, 'cancellation_notice_days' => 0,
        'is_active' => true, 'is_public' => true,
    ]);
    $owner = User::factory()->create(['email' => 'qa-owner-'.$id.'@airmius.test', 'birth_date' => '1985-01-01']);
    $club = Club::create([
        'owner_id' => $owner->id, 'name' => 'QA Laufgruppe '.$id, 'country' => 'DE', 'city' => 'Laufstadt'.$id,
        'street' => 'Internweg '.$id, 'sport_type' => 'fussball', 'verification_status' => 'verified', 'is_listed' => true,
    ]);
    $job = [
        'description' => 'QA Jugendtraining', 'type' => 'volunteer', 'location' => $club->city,
        'contact_email' => 'qa-internal-'.$id.'@airmius.test', 'is_published' => true, 'published_at' => now(),
    ];
    $visible = $club->jobs()->create([...$job, 'title' => 'QA Coach '.$id, 'audience' => 'public']);
    $members = $club->jobs()->create([...$job, 'title' => 'QA Intern '.$id, 'audience' => 'members']);
    $draft = $club->jobs()->create([
        ...$job, 'title' => 'QA Entwurf '.$id, 'audience' => 'public', 'is_published' => false, 'published_at' => null,
    ]);

    return ['id' => $id, 'job' => $visible->id, 'members' => $members->id, 'draft' => $draft->id];
});
echo 'BROWSER_QA_GUEST_JOURNEYS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
