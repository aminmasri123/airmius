<?php

use App\Models\Club;
use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa')
    || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite')
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('Expected an isolated trainer cockpit fixture.');
}

$fixture = DB::transaction(function (): array {
    $suffix = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['coach', 'athlete', 'backup', 'other', 'outsider'] as $label) {
        $user = User::factory()->create([
            'name' => 'QA '.$label.' '.$suffix, 'first_name' => 'QA', 'last_name' => $label.' '.$suffix,
            'email' => 'qa-'.$label.'-'.$suffix.'@airmius.test', 'birth_date' => '1990-01-01',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole(in_array($label, ['athlete', 'other'], true) ? 'player' : 'coach');
        $accounts[$label] = $user->only(['id', 'name', 'email']);
    }

    $teams = [];
    foreach (['A' => 'verein', 'B' => 'verein-b'] as $key => $login) {
        $owner = User::query()->where('email', $login.'@airmius.test')->firstOrFail();
        $club = Club::query()->create([
            'owner_id' => $owner->id, 'name' => 'QA Training '.$key.' '.$suffix, 'verification_status' => 'verified',
        ]);
        $rosters = $key === 'A'
            ? ['first' => ['coach', 'backup', 'athlete'], 'second' => ['coach', 'other']]
            : ['foreign' => ['outsider']];
        foreach ($rosters as $name => $labels) {
            $team = Team::query()->create([
                'club_id' => $club->id, 'name' => 'QA '.$name.' '.$suffix,
                'sport_type' => $name === 'first' ? 'fussball' : 'laufen',
            ]);
            foreach ($labels as $label) {
                $id = $accounts[$label]['id'];
                $club->users()->syncWithoutDetaching([$id => ['role' => 'member', 'membership_status' => 'active']]);
                $team->users()->attach($id, ['role' => in_array($label, ['athlete', 'other'], true)
                    ? TeamRoles::PLAYER : TeamRoles::COACH]);
            }
            $teams[$name] = $team->only(['id', 'club_id', 'name']);
        }
    }

    return [...$accounts, ...$teams];
});
echo 'BROWSER_QA_TRAINER_COCKPIT='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
