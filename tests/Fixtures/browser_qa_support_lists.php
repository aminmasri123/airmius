<?php

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\Permission;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\ClubPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

$expected = realpath(getenv('AIRMIUS_BROWSER_QA_DIR').'/airmius.sqlite');
if (PHP_SAPI !== 'cli' || ! app()->environment('browser-qa') || ! $expected
    || getenv('AIRMIUS_BROWSER_QA_SUITE') !== 'support-lists'
    || DB::connection()->getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $expected
    || ! Mail::getFacadeRoot() instanceof MailFake || ! getenv('AIRMIUS_BROWSER_QA_PASSWORD')
    || ! in_array($argv[1] ?? null, ['seed-support-lists', 'seed-revoke-support-lists', 'seed-support-clubs', 'seed-revoke-support-clubs'], true)) {
    throw new RuntimeException('An isolated support test database is required.');
}

if ($argv[1] === 'seed-revoke-support-clubs') {
    $key = $argv[2] ?? '';
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Missing synthetic club key.');
    }
    $manager = User::where('email', "qa-clubs-$key@airmius.test")->sole();
    $manager->revokePermissionTo('support.tickets');
    echo 'QA_CLUB_SCOPE_CHANGED'.PHP_EOL;
    return;
}

if ($argv[1] === 'seed-support-clubs') {
    $fixture = DB::transaction(function (): array {
        $key = bin2hex(random_bytes(5));
        $manager = User::factory()->create([
            'name' => 'Robin Vereine', 'email' => "qa-clubs-$key@airmius.test", 'language' => 'de',
            'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
        ]);
        $manager->givePermissionTo(Permission::findOrCreate('support.tickets', 'web'));

        // Reuse only this suite's immutable synthetic directory, with a fresh operator per run.
        $owner = User::where('email', 'qa-support-directory@airmius.test')->first();
        if (! $owner) {
            $owner = User::factory()->create(['email' => 'qa-support-directory@airmius.test']);
            SupportTicket::withoutEvents(function () use ($owner) {
                foreach (range(1, 104) as $index) {
                    $name = $index === 104 ? 'QA Schutzfall' : sprintf('QA Büro %03d', $index);
                    $club = Club::factory()->create(['owner_id' => $owner->id, 'name' => $name]);
                    foreach (range(1, $index === 103 ? 26 : 1) as $n) {
                        SupportTicket::create([
                            'user_id' => $owner->id, 'club_id' => $club->id, 'name' => 'QA', 'email' => $owner->email,
                            'subject' => "$name Ticket $n", 'message' => "$name Testverlauf $n",
                            'category' => $index === 104 ? 'safety' : 'technical', 'is_confidential' => $index === 104,
                            'status' => 'closed', 'priority' => 'normal', 'resolved_at' => now(),
                        ]);
                    }
                }
            });
        }
        $clubs = Club::where('owner_id', $owner->id)->orderBy('id')->get(['id', 'name']);
        if ($clubs->count() !== 104 || $clubs[102]->name !== 'QA Büro 103') {
            throw new RuntimeException('Unexpected synthetic support directory.');
        }
        $first = $clubs->first();
        $first->users()->attach($manager->id, [
            'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
        ]);
        $role = ClubRoleDefinition::firstOrCreate(['club_id' => $first->id, 'key' => 'qa_support_directory'], [
            'name' => 'QA Leserecht', 'permissions' => [ClubPermissions::SUPPORT_VIEW], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $first->id, 'club_role_definition_id' => $role->id,
            'user_id' => $manager->id, 'scope_type' => 'club', 'scope_key' => 'club', 'assigned_by' => $owner->id,
        ]);

        return [
            'key' => $key, 'directory' => true, 'club' => $clubs[102]->id, 'hiddenClub' => $clubs[103]->id,
            'ids' => $clubs->take(103)->pluck('id'),
            'oldest' => SupportTicket::where('club_id', $clubs[102]->id)->min('id'),
        ];
    });
    echo 'QA_SUPPORT_CLUBS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
    return;
}

if ($argv[1] === 'seed-revoke-support-lists') {
    $key = $argv[2] ?? '';
    if (! preg_match('/^[a-f0-9]{10}$/D', $key)) {
        throw new RuntimeException('Missing synthetic support key.');
    }
    DB::transaction(function () use ($key): void {
        $manager = User::where('email', "qa-support-$key@airmius.test")->sole();
        $roles = ClubRoleDefinition::whereIn('key', ["qa_edit_$key", "qa_view_$key"])
            ->whereIn('id', ClubRoleAssignment::where('user_id', $manager->id)->select('club_role_definition_id'))->get();
        if ($roles->count() !== 2
            || SupportTicket::whereIn('subject', ["Rückfrage $key 0", "Rückfrage $key 1"])->where('status', 'in_progress')->count() !== 2
            || ! SupportTicket::where('subject', "Lesefall $key")->where('priority', 'normal')->exists()) {
            throw new RuntimeException('Unexpected operator or workflow state.');
        }
        foreach ($roles as $role) {
            $role->update(['is_active' => false]);
        }
    });
    echo 'QA_SUPPORT_REVOKED'.PHP_EOL;
    return;
}

$fixture = DB::transaction(function (): array {
    $key = bin2hex(random_bytes(5));
    $manager = User::factory()->create([
        'name' => 'Robin Support', 'email' => "qa-support-$key@airmius.test", 'language' => 'de',
        'birth_date' => '1990-01-01', 'password' => getenv('AIRMIUS_BROWSER_QA_PASSWORD'),
    ]);
    $owner = User::factory()->create(['email' => "qa-request-$key@airmius.test"]);
    $clubs = [];
    foreach (['edit' => ClubPermissions::SUPPORT_EDIT, 'view' => ClubPermissions::SUPPORT_VIEW, 'other' => null] as $name => $permission) {
        $club = $clubs[$name] = Club::factory()->create(['owner_id' => $owner->id, 'name' => "QA $name $key"]);
        if (! $permission) {
            continue;
        }
        $club->users()->attach($manager->id, [
            'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
        ]);
        $role = ClubRoleDefinition::create([
            'club_id' => $club->id, 'key' => "qa_{$name}_$key", 'name' => "QA $name",
            'permissions' => [$permission], 'is_active' => true,
        ]);
        ClubRoleAssignment::create([
            'club_id' => $club->id, 'club_role_definition_id' => $role->id,
            'user_id' => $manager->id, 'scope_type' => 'club', 'scope_key' => 'club', 'assigned_by' => $owner->id,
        ]);
    }

    return SupportTicket::withoutEvents(function () use ($key, $owner, $clubs): array {
        $ticket = fn (string $subject, array $fields = []) => SupportTicket::create([
            'user_id' => $owner->id, 'club_id' => $clubs['edit']->id, 'name' => 'QA', 'email' => $owner->email,
            'subject' => $subject, 'message' => "Gespräch $subject", 'category' => 'technical',
            'status' => 'open', 'priority' => 'normal', 'due_at' => now()->subDay(),
            ...$fields,
        ])->id;
        $matches = [];
        foreach (range(0, 101) as $index) {
            $matches[] = $ticket("Rückfrage $key $index");
        }
        $ticket("Rückfrage $key niedrig", ['priority' => 'low']);
        $ticket("Rückfrage $key Mitglied", ['category' => 'membership']);
        $ticket("Rückfrage $key neu", ['due_at' => now()->addDay()]);
        $ticket("Rückfrage $key erledigt", ['status' => 'closed']);
        $ticket("Anderer Betreff $key");

        return [
            'key' => $key, 'club' => $clubs['edit']->id, 'oldest' => $matches[0], 'second' => $matches[1],
            'readOnly' => $ticket("Lesefall $key", ['club_id' => $clubs['view']->id]),
            'hidden' => $ticket("Fremder Verein $key", ['club_id' => $clubs['other']->id]),
            'confidential' => $ticket("Vertraulich $key", ['category' => 'safety', 'is_confidential' => true]),
        ];
    });
});

echo 'QA_SUPPORT_LISTS='.json_encode($fixture, JSON_THROW_ON_ERROR).PHP_EOL;
