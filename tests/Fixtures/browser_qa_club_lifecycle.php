<?php

use App\Models\Club;
use App\Models\ClubTask;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\User;
use App\Services\ClubInvoicePaymentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition', 'browser-qa-club-keys']);
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! Mail::getFacadeRoot() instanceof MailFake
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.(basename($stateDir) !== 'qa15-nutrition' ? 'airmius.sqlite' : 'lifecycle.sqlite')
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated club lifecycle fixture is required.');
}

if (($argv[1] ?? '') === 'process-club-exit') {
    $id = (string) ($argv[2] ?? '');
    if (! preg_match('/^[a-f0-9]{10}$/D', $id)) {
        throw new RuntimeException('Expected a synthetic club lifecycle reference.');
    }
    DB::transaction(function () use ($id) {
        $club = Club::where('name', 'QA24 A '.$id)->sole();
        $member = User::where('email', 'qa24-member-'.$id.'@airmius.test')->sole();
        $exit = DB::table('club_user')->where('club_id', $club->id)->where('user_id', $member->id)
            ->where('membership_status', 'active')->whereNull('membership_ended_at')->value('membership_ends_on');
        if (! $exit || ! $club->owner || $club->owner->email !== 'qa24-owner-'.$id.'@airmius.test') {
            throw new RuntimeException('Expected an approved synthetic request.');
        }
        // Scope the actual application command to one due request. Stop if anything else is due.
        foreach (['club_user' => 1, 'club_external_members' => 0] as $table => $count) {
            $due = DB::table($table)->where('membership_status', 'active')->whereNull('membership_ended_at')
                ->whereNotNull('membership_ends_on')->whereDate('membership_ends_on', '<=', $exit)->count();
            if ($due !== $count) {
                throw new RuntimeException('Another membership would be affected.');
            }
        }
        if (Artisan::call('airmius:process-membership-terminations', ['--date' => $exit]) !== 0
            || ! DB::table('club_user')->where('club_id', $club->id)->where('user_id', $member->id)->where('membership_status', 'former')->exists()) {
            throw new RuntimeException('Could not process the synthetic request.');
        }
    });
    echo 'BROWSER_QA_CLUB_EXIT=processed'.PHP_EOL;

    return;
}

if (($argv[1] ?? '') !== 'seed-club-lifecycle') {
    throw new RuntimeException('Expected an isolated seed command.');
}

$fixture = DB::transaction(function () {
    $id = bin2hex(random_bytes(5));
    $accounts = [];
    foreach (['admin' => 'super_admin', 'owner' => 'club_admin', 'member' => 'player', 'finance' => 'player', 'applicant' => 'player'] as $name => $role) {
        $login = 'qa24-'.$name.'-'.$id;
        $account = User::factory()->create([
            'email' => $login.'@airmius.test', 'name' => ucfirst($name).' '.$id, 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $account->assignRole($role);
        $accounts[$name] = ['id' => $account->id, 'login' => $login, 'name' => $account->name];
        if ($name === 'admin') {
            app(EnableTwoFactorAuthentication::class)($account);
            $account->forceFill(['two_factor_confirmed_at' => now()])->save();
            $accounts[$name]['recovery'] = $account->recoveryCodes()[0];
        }
    }
    $clubs = [];
    $owner = User::findOrFail($accounts['owner']['id']);
    $memberId = $accounts['member']['id'];
    foreach (['A', 'B', 'C'] as $key) {
        $club = Club::create([
            'name' => 'QA24 '.$key.' '.$id, 'country' => 'DE', 'city' => 'Bonn',
            'owner_id' => $owner->id, 'verification_status' => 'verified',
        ]);
        $club->users()->attach($memberId, ['role' => 'member', 'membership_status' => 'active']);
        if ($key === 'A') {
            $club->users()->attach($accounts['finance']['id'], ['role' => 'financial_controller', 'membership_status' => 'active']);
        }
        $team = Team::create(['name' => 'Staffel '.$key.' '.$id, 'club_id' => $club->id, 'sport_type' => 'fussball']);
        $team->users()->attach($memberId, ['role' => 'Player']);
        $event = Event::create([
            'club_id' => $club->id, 'team_id' => $team->id, 'user_id' => $owner->id,
            'title' => 'Training '.$key.' '.$id, 'type' => 'training', 'visibility' => 'private',
            'start_time' => today()->addDays(2)->setTime(15, 0), 'status' => 'scheduled',
        ]);
        $clubs[$key] = [
            'id' => $club->id, 'name' => $club->name, 'team' => $team->id, 'teamName' => $team->name,
            'event' => $event->id, 'training' => $event->title,
        ];
        if ($key === 'C') {
            ClubTask::create(['club_id' => $club->id, 'title' => 'Testtermin vorbereiten', 'created_by' => $owner->id]);

            continue;
        }
        $invoice = Invoice::create([
            'club_id' => $club->id, 'user_id' => $memberId, 'membership_user_id' => $memberId,
            'title' => 'Beitrag '.$key, 'number' => 'QA24-'.$key.'-'.$id, 'amount' => '12.00',
            'issued_at' => today(), 'due_date' => today(), 'status' => 'open', 'claim_status' => 'open',
        ]);
        app(ClubInvoicePaymentService::class)->record($invoice, ['method' => 'cash'], $owner);
        $clubs[$key]['bill'] = $invoice->number;
    }

    return $accounts + $clubs + ['id' => $id, 'exit' => today()->addDay()->toDateString()];
});
echo 'BROWSER_QA_CLUB_LIFECYCLE='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
