<?php

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\ClubSubscription;
use App\Models\SubscriptionPlan;
use App\Models\Notification;
use App\Models\Team;
use App\Models\User;
use App\Services\WorkAutomationJobService;
use App\Support\ClubPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'seed-operations' || ! app()->environment('browser-qa')
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.(basename($stateDir) === 'browser-qa' ? 'airmius.sqlite' : 'operations.sqlite')
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated operations fixture is required.');
}

$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $users = [];
    $accounts = [];
    foreach (['owner', 'deputy', 'member', 'alternate', 'foreign'] as $label) {
        $login = 'qa-org-'.$label.'-'.$suffix;
        $user = User::factory()->create([
            'email' => $login.'@airmius.test', 'name' => ucfirst($label).' '.$suffix, 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $user->assignRole($label === 'owner' ? 'club_admin' : 'player');
        $users[$label] = $user;
        $accounts[$label] = ['id' => $user->id, 'name' => $user->name, 'login' => $login];
    }
    $clubs = [];
    foreach (['A', 'B'] as $label) {
        $club = Club::create([
            'name' => 'Verein '.$label.' '.$suffix, 'country' => 'DE', 'tax_number' => 'TEST-'.$label,
            'owner_id' => $users['owner']->id, 'verification_status' => 'verified',
        ]);
        ClubSubscription::updateOrCreate(['club_id' => $club->id], [
            'subscription_plan_id' => SubscriptionPlan::where('slug', $label === 'A' ? 'starter' : 'pro')->firstOrFail()->id, 'status' => 'active',
        ]);
        $club->users()->syncWithoutDetaching([$users['owner']->id => ['role' => 'owner', 'membership_status' => 'active']]);
        $teams = [];
        foreach (['Nord', 'Süd'] as $area) {
            $team = Team::create(['name' => $area.' '.$label.' '.$suffix, 'club_id' => $club->id, 'sport_type' => 'fussball']);
            $teams[] = ['id' => $team->id, 'name' => $team->name];
        }
        $clubs[$label] = ['id' => $club->id, 'name' => $club->name, 'teams' => $teams];
        if ($label === 'B') {
            $club->users()->attach($users['foreign']->id, ['role' => 'member', 'membership_status' => 'active']);
            continue;
        }
        foreach (['member', 'deputy', 'alternate'] as $key) {
            $club->users()->attach($users[$key]->id, [
                'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            ]);
        }
        $club->users()->updateExistingPivot($users['deputy']->id, ['permission_overrides' => [
            ClubPermissions::INVENTORY_MANAGE => true, ClubPermissions::INVENTORY_VIEW => true,
            ClubPermissions::INVENTORY_EDIT => true, ClubPermissions::INVENTORY_APPROVE => true,
            ClubPermissions::FINANCE_VIEW => true, ClubPermissions::FINANCE_APPROVE => true,
            ClubPermissions::MEMBERS_VIEW => true, ClubPermissions::MEMBERS_ROLES => true,
            ClubPermissions::MEMBERS_MANAGE => true, ClubPermissions::METADATA_EDIT => true,
            ClubPermissions::POLICY_DOCUMENTS_VIEW => true, ClubPermissions::POLICY_DOCUMENTS_DOWNLOAD => true,
            ClubPermissions::MEMBERS_EDIT => true, ClubPermissions::CLUB_LEGAL_EDIT => true,
        ]]);
        $club->users()->updateExistingPivot($users['member']->id, [
            'permission_overrides' => [ClubPermissions::INVENTORY_VIEW => true, ClubPermissions::GOVERNANCE_VIEW => true],
        ]);
        $role = ClubRoleDefinition::create([
            'club_id' => $club->id, 'name' => 'Dienst', 'key' => 'operations_helper',
            'permissions' => [ClubPermissions::INVENTORY_VIEW], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $club->id, 'user_id' => $users['member']->id, 'club_role_definition_id' => $role->id,
            'scope_type' => 'club', 'scope_key' => 'club', 'assigned_by' => $users['owner']->id,
        ]);
        $clubs[$label]['roleId'] = $role->id;
    }

    // Simulate a partial local delivery here, never in the HTTP workers.
    Queue::fake();
    $service = app(WorkAutomationJobService::class);
    $job = $service->enqueue(
        Club::findOrFail($clubs['A']['id']), 'reminder', 'ops-'.$suffix, $users['owner'],
        null, [ClubPermissions::MEMBERS_MANAGE], ['title' => 'Übergabedienst'],
    );
    $writes = 0;
    Event::listen('eloquent.creating: '.Notification::class, function (Notification $notice) use (&$writes) {
        if ($notice->type === 'club.work_automation.reminder' && ++$writes === 2) {
            throw new RuntimeException('Simulated second local delivery failure.');
        }
    });
    if ($service->run($job->id)->status !== 'failed' || $writes !== 2) {
        throw new RuntimeException('Expected exactly one successful local delivery.');
    }
    $clubs['A']['failedJob'] = $job->id;

    return $accounts + $clubs;
});
echo 'BROWSER_QA_OPERATIONS='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
