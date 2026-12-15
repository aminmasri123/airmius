<?php

use App\Models\Club;
use App\Models\User;
use App\Models\UserRoleApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== 'seed-admin'
    || ! app()->environment('browser-qa') || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== realpath($state.'/airmius.sqlite')
    || ! Mail::getFacadeRoot() instanceof MailFake) {
    throw new RuntimeException('Expected an isolated admin fixture with simulated mail.');
}

$adminData = DB::transaction(function () {
    $id = bin2hex(random_bytes(5));
    $accounts = [];
    $codes = [];
    foreach ([
        'admin' => 'super_admin', 'review' => 'super_admin', 'nootp' => 'super_admin',
        'limited' => 'security_admin', 'delegate' => 'player', 'player' => 'player',
        'owner' => 'club_admin', 'target' => 'player', 'notice' => 'player',
        'approve' => 'coach', 'reject' => 'coach',
    ] as $label => $role) {
        $user = User::factory()->create([
            'first_name' => 'Alex', 'last_name' => $label.' '.$id, 'name' => 'Alex '.$label.' '.$id,
            'email' => 'qa-admin-'.$label.'-'.$id.'@airmius.test',
            'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
            'birth_date' => '1990-05-04', 'language' => 'de',
            'account_status' => 'active', 'profile_visibility' => 'private',
        ]);
        $user->assignRole($role);
        if (in_array($label, ['admin', 'review'], true)) {
            app(EnableTwoFactorAuthentication::class)($user);
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            $codes[$label] = $user->recoveryCodes();
        }
        if ($label === 'delegate') {
            $user->givePermissionTo(['users.assign_roles', 'users.view', 'users.edit']);
        }
        if ($label === 'notice') {
            $user->forceFill(['created_at' => now()->subMonths(17), 'last_login_at' => now()->subMonths(14),
                'last_seen_at' => now()->subMonths(14)])->save();
        }
        $accounts[$label] = $user->id;
    }

    $clubs = [];
    foreach (['status', 'verify', 'app', 'self'] as $name) {
        $owner = $accounts[$name === 'self' ? 'admin' : 'owner'];
        $club = Club::factory()->create([
            'name' => 'QA Verein '.$id.' '.$name, 'owner_id' => $owner, 'country' => 'DE',
            'sport_type' => 'Leichtathletik', 'city' => 'Bonn', 'verification_status' => 'pending_verification',
            'requested_official_club_number' => 'VR-'.$id.'-'.$name,
            'verification_requested_at' => $name === 'verify' ? now()->subYear() : now(),
        ]);
        $clubs[$name] = $club->id;
    }
    for ($i = 1; $i <= 27; $i++) {
        Club::factory()->create([
            'name' => 'QA Verein '.$id.' '.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'owner_id' => $accounts['owner'], 'city' => 'Bonn', 'verification_status' => 'pending_verification',
            'verification_requested_at' => now()->subDay(),
        ]);
    }

    $applications = [];
    foreach (['approve', 'reject'] as $name) {
        $applications[$name] = UserRoleApplication::create([
            'user_id' => $accounts[$name], 'type' => UserRoleApplication::TYPE_TRAINER,
            'status' => UserRoleApplication::STATUS_PENDING, 'requested_at' => now(),
            'role_activated' => true, 'message' => 'QA Training '.$name.' '.$id,
        ])->id;
    }

    return compact('id', 'accounts', 'codes', 'clubs', 'applications');
});

echo 'BROWSER_QA_ADMIN='.json_encode($adminData, JSON_THROW_ON_ERROR).PHP_EOL;
