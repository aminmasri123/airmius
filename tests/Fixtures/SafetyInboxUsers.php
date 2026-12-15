<?php

namespace Tests\Fixtures;

use App\Models\Club;
use App\Models\ClubRoleAssignment;
use App\Models\ClubRoleDefinition;
use App\Models\User;
use App\Support\ClubPermissions;
use Spatie\Permission\Models\Permission;

final class SafetyInboxUsers
{
    public static function make(?string $password = null): array
    {
        $key = bin2hex(random_bytes(5));
        $account = static fn (string $role) => User::factory()->create([
            'name' => "QA $role $key", 'email' => "qa-safety-$role-$key@airmius.test",
            'language' => 'de', 'birth_date' => '1990-01-01',
            ...($password === null ? [] : ['password' => $password]),
        ]);
        $owner = $account('owner');
        $club = Club::factory()->create(['owner_id' => $owner->id, 'name' => "QA Nord $key"]);
        $other = Club::factory()->create(['owner_id' => $owner->id, 'name' => "QA Süd $key"]);
        $member = $account('member');
        $club->users()->attach($member->id, ['role' => 'member', 'roles' => ['member'], 'membership_status' => 'active']);
        Permission::findOrCreate('support.safety', 'web');
        $view = [ClubPermissions::SUPPORT_VIEW];
        $edit = [...$view, ClubPermissions::SUPPORT_EDIT];
        $full = [...$edit, ClubPermissions::SUPPORT_ASSIGN, ClubPermissions::SUPPORT_RESOLVE];
        $accounts = [];
        foreach (['lead' => $full, 'staff' => $edit, 'reader' => $view, 'normal' => $full, 'other' => $full] as $name => $permissions) {
            $target = $name === 'other' ? $other : $club;
            $operator = $accounts[$name] = $account($name);
            $target->users()->attach($operator->id, [
                'role' => 'financial_controller', 'roles' => ['financial_controller'], 'membership_status' => 'active',
            ]);
            $definition = ClubRoleDefinition::create([
                'club_id' => $target->id, 'key' => "qa_{$name}_$key", 'name' => "QA $name",
                'permissions' => $permissions, 'is_active' => true,
            ]);
            ClubRoleAssignment::create([
                'club_id' => $target->id, 'club_role_definition_id' => $definition->id, 'user_id' => $operator->id,
                'scope_type' => 'club', 'scope_key' => 'club', 'assigned_by' => $owner->id,
            ]);
            if ($name !== 'normal') {
                $operator->givePermissionTo('support.safety');
            }
        }

        return ['club' => $club, 'foreign' => $other, 'member' => $member, 'key' => $key, ...$accounts];
    }
}
