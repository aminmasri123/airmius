<?php

use App\Models\UserRoleApplication;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ! in_array($argv[1] ?? null, ['seed-role-lists', 'seed-revoke-role-lists', 'seed-role-catalog'], true)) {
    throw new RuntimeException('An isolated role application test database is required.');
}

if ($argv[1] === 'seed-role-catalog') {
    $key = DB::transaction(function (): string {
        $key = bin2hex(random_bytes(5));
        $manager = User::factory()->create([
            'name' => 'Robin Rollen', 'email' => "qa-manager-$key@airmius.test", 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $allowed = \App\Models\Permission::findOrCreate("qa$key.read", 'web');
        $manager->givePermissionTo(\App\Models\Permission::findOrCreate('users.assign_roles', 'web'), $allowed);
        $custom = \App\Models\Role::findOrCreate("qa_enabled_$key", 'web');
        $viewer = User::factory()->create(['email' => "qa-linked-$key@airmius.test"]);
        $viewer->assignRole($custom);
        $locked = \App\Models\Role::findOrCreate("qa_locked_$key", 'web');
        foreach (range(1, 7) as $index) {
            $name = $index === 6 ? str_repeat('r', 175) : "right_$index";
            $locked->givePermissionTo(\App\Models\Permission::findOrCreate("qa$key.$name", 'web'));
        }
        $viewer->assignRole($locked);

        return $key;
    });
    echo 'QA_ROLE_CATALOG='.$key.PHP_EOL;

    return;
}

if ($argv[1] === 'seed-revoke-role-lists') {
    $key = $argv[2] ?? '';
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Invalid fixture key.');
    }
    $manager = User::where('email', "qa-review-$key@airmius.test")->sole();
    if (! $manager->hasDirectPermission('system.manage') || $manager->roles()->exists()) {
        throw new RuntimeException('Expected an isolated application reviewer.');
    }
    $applicant = User::where('email', "qa-$key-0@airmius.test")->sole();
    $sponsor = Sponsor::where('owner_user_id', $applicant->id)->sole();
    if ($applicant->hasRole('coach') || ! $applicant->hasRole('sponsor')
        || $sponsor->verification_status !== 'verified' || $sponsor->name !== "Marke $key 0") {
        throw new RuntimeException('The decisions did not produce the expected independent roles.');
    }
    foreach (['trainer' => 'rejected', 'sponsor' => 'approved'] as $type => $status) {
        $decision = $applicant->roleApplications()->where('type', $type)->sole();
        if ($decision->reviewed_by !== $manager->id || $decision->status !== $status || ! $decision->reviewed_at) {
            throw new RuntimeException('Unexpected decision or reviewer.');
        }
    }
    if (DB::table('notifications')->where('user_id', $applicant->id)->where('type', 'role.application_status_updated')->count() !== 2) {
        throw new RuntimeException('Expected one in-app record per decision.');
    }
    $manager->revokePermissionTo('system.manage');
    echo 'QA_REVIEW_REVOKED'.PHP_EOL;

    return;
}

$fixture = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $manager = User::factory()->create([
        'name' => 'Alex Prüfstelle', 'email' => "qa-review-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $manager->givePermissionTo('system.manage');
    $requested = now()->subDay();
    foreach (range(0, 150) as $n) {
        $user = User::factory()->create([
            'name' => "Müller $key $n", 'email' => "qa-$key-$n@airmius.test", 'birth_date' => '1990-01-01',
        ]);
        $user->assignRole('coach');
        $trainer = $user->roleApplications()->create([
            'type' => 'trainer', 'status' => 'pending', 'role_activated' => true, 'requested_at' => $requested,
            'application_data' => [
                'sports' => 'Laufen', 'specialties' => 'Marathon', 'experience' => "Laufgruppe $n",
                'certification' => "Lizenz $key $n",
            ],
        ]);
        $sponsor = $user->roleApplications()->create([
            'type' => 'sponsor', 'status' => 'pending', 'role_activated' => false, 'requested_at' => $requested,
            'application_data' => [
                'company_name' => "Marke $key $n", 'contact_email' => $user->email, 'country_code' => 'DE',
                'legal_accuracy' => true, 'data_privacy' => true, 'interests' => 'Laufsport', 'goals' => "Förderung $key $n",
            ],
        ]);
        $first ??= ['key' => $key, 'trainer' => $trainer->id, 'sponsor' => $sponsor->id];
    }
    $withdrawn = User::factory()->create(['name' => "Müller $key Archiv", 'email' => "qa-$key-archive@airmius.test"]);
    $archived = $withdrawn->roleApplications()->create([
        'type' => 'sponsor', 'status' => 'withdrawn', 'requested_at' => $requested, 'application_data' => [],
    ]);

    return $first + ['withdrawn' => $archived->id];
});

echo 'QA_ROLE_LISTS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
