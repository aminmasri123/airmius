<?php

use App\Models\Club;
use App\Models\ClubSubscription;
use App\Models\Invoice;
use App\Models\SubscriptionPlan;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;

$state = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$root = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.'browser-qa';
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'seed-readability' || ! app()->environment('browser-qa')
    || $state !== $root
    || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $state.DIRECTORY_SEPARATOR.'airmius.sqlite'
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated readability fixture is required.');
}

$result = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $account = static function (string $role, string $name) use ($suffix) {
        $user = User::factory()->create([
            'name' => $name, 'email' => "qa-read-$role-$suffix@airmius.test", 'language' => 'de',
            'birth_date' => '1990-04-04', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole($role);

        return $user;
    };
    $owner = $account('club_admin', 'Vereinsleitung '.$suffix);
    $player = $account('player', 'Alexandra-Louise Testperson mit langem Doppelnamen '.$suffix);
    $data = ['email' => $player->email, 'name' => $player->name, 'suffix' => $suffix];
    foreach (['Nord', 'Süd'] as $label) {
        $club = Club::create([
            'name' => 'Leichtathletik und Laufsportgemeinschaft Bonn '.$suffix.' '.$label,
            'country' => 'DE', 'owner_id' => $owner->id, 'verification_status' => 'verified',
        ]);
        ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => SubscriptionPlan::where('slug', 'starter')->firstOrFail()->id, 'status' => 'active',
        ]);
        $club->users()->attach($player->id, ['membership_status' => 'active', 'role' => 'member']);
        $team = Team::create(['name' => 'Nachwuchsleistungszentrum Langstreckentraining '.$label,
            'club_id' => $club->id, 'sport_type' => 'leichtathletik']);
        $team->users()->attach($player->id, ['role' => TeamRoles::PLAYER]);
        $invoice = Invoice::create([
            'club_id' => $club->id, 'user_id' => $player->id,
            'title' => 'Jahresbeitrag für die Leichtathletik und das gemeinsame Langstreckentraining '.$label,
            'number' => 'LAUF-'.strtoupper($suffix).'-'.($label === 'Nord' ? '001' : '002'),
            'status' => 'open', 'amount' => $label === 'Nord' ? '73.46' : '41.62',
            'issued_at' => today(), 'due_date' => today()->addDays(10),
            'billing_period_start' => today()->startOfYear(), 'billing_period_end' => today()->endOfYear(),
        ]);
        $data[$label] = ['id' => $club->id, 'name' => $club->name, 'team' => $team->name,
            'invoiceId' => $invoice->id, 'title' => $invoice->title, 'number' => $invoice->number];
    }

    return $data;
});

echo 'BROWSER_QA_READABILITY='.json_encode($result, JSON_THROW_ON_ERROR)."\n";
