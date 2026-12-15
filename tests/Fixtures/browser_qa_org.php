<?php

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\ClubSubscription;
use App\Models\SubscriptionPlan;
use App\Models\Team;
use App\Models\User;
use App\Services\ClubAccessHandoverService;
use App\Support\ClubPermissions;
use Illuminate\Support\Facades\DB;

$stateDir = realpath((string) getenv('AIRMIUS_BROWSER_QA_DIR'));
$allowed = array_map(fn ($dir) => dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'tmp'.DIRECTORY_SEPARATOR.$dir, ['browser-qa', 'qa15-nutrition']);
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== 'seed-org' || ! app()->environment('browser-qa')
    || ! in_array($stateDir, $allowed, true) || DB::connection()->getDriverName() !== 'sqlite'
    || realpath(DB::connection()->getDatabaseName()) !== $stateDir.DIRECTORY_SEPARATOR.'airmius.sqlite'
    || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')) {
    throw new RuntimeException('An isolated organization fixture is required.');
}

$fixture = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(5));
    $users = [];
    $accounts = [];
    foreach (['owner', 'deputy', 'member', 'departing', 'foreign'] as $label) {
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
            'subscription_plan_id' => SubscriptionPlan::where('slug', 'starter')->firstOrFail()->id, 'status' => 'active',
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
        foreach (['member', 'deputy', 'departing'] as $key) {
            $club->users()->attach($users[$key]->id, [
                'role' => 'member', 'roles' => ['member'], 'membership_status' => 'active',
            ]);
        }
        $club->users()->updateExistingPivot($users['deputy']->id, ['permission_overrides' => [
            ClubPermissions::MEMBERS_VIEW => true, ClubPermissions::MEMBERS_ROLES => true,
            ClubPermissions::MEMBERS_MANAGE => true, ClubPermissions::METADATA_EDIT => true,
            ClubPermissions::POLICY_DOCUMENTS_VIEW => true, ClubPermissions::POLICY_DOCUMENTS_DOWNLOAD => true,
            ClubPermissions::MEMBERS_EDIT => true, ClubPermissions::CLUB_LEGAL_EDIT => true,
        ]]);
        $duplicate = $club->externalMembers()->create([
            'created_by' => $users['owner']->id, 'name' => 'Zweite Akte', 'email' => $users['member']->email,
            'role' => 'member', 'membership_status' => 'active', 'member_number' => 'EXT-007',
            'athlete_license_number' => 'TEST-007', 'membership_notes' => 'Externe Notiz',
        ]);
        \App\Models\ClubMemberTimelineEntry::create([
            'club_id' => $club->id, 'subject_type' => 'external_member', 'subject_id' => $duplicate->id,
            'created_by' => $users['owner']->id, 'type' => 'note', 'title' => 'Erster Kontakt', 'occurred_on' => today(),
        ]);
        $clubs[$label]['duplicateId'] = $duplicate->id;
        $due = today()->addDays(7)->toDateString();
        $club->users()->updateExistingPivot($users['departing']->id, ['membership_ends_on' => $due]);
        $role = ClubRoleDefinition::create([
            'club_id' => $club->id, 'key' => 'qa_handover', 'name' => 'Übergaberecht',
            'permissions' => [ClubPermissions::MEMBERS_VIEW], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $club->id, 'user_id' => $users['departing']->id, 'club_role_definition_id' => $role->id,
            'scope_type' => 'club', 'scope_key' => 'club', 'assigned_by' => $users['owner']->id,
        ]);
        $clubs[$label]['reviewId'] = app(ClubAccessHandoverService::class)->ensure($club, $users['departing'], $due)->id;
    }

    return $accounts + $clubs;
});
echo 'BROWSER_QA_ORG='.json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
