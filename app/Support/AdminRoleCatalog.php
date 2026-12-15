<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\UserRoleAssignmentService;
use Illuminate\Support\Collection;

final class AdminRoleCatalog
{
    private readonly bool $superAdmin;
    private readonly ?array $grantable;
    private readonly bool $canAssignRoles;

    public function __construct(User $actor)
    {
        $this->superAdmin = $actor->hasRole('super_admin');
        $this->canAssignRoles = $actor->can('users.assign_roles') || $actor->can('user.manage');
        $this->grantable = $actor->hasAnyRole(Roles::FULL_ACCESS)
            ? null
            : array_fill_keys($actor->getAllPermissions()->pluck('name')->all(), true);
    }

    private function canSelect(string $name): bool
    {
        return $this->superAdmin || (! in_array($name, UserRoleAssignmentService::RESTRICTED_PERMISSIONS, true)
            && ($this->grantable === null || isset($this->grantable[$name])));
    }

    public function permissionGroups(): Collection
    {
        return Permission::query()->orderBy('name')->get(['id', 'name', 'description'])
            ->groupBy(fn (Permission $permission) => str($permission->name)->before('.')->toString())
            ->map(fn ($items, string $group) => [
                'group' => $group,
                'items' => $items->values()->map(fn (Permission $permission) => [
                    ...$permission->only(['id', 'name', 'description']),
                    'selectable' => $this->canSelect($permission->name),
                ]),
            ])->values();
    }

    public function canAssign(Role $role): bool
    {
        return $this->canAssignRoles && $role->guard_name === 'web'
            && ($this->superAdmin || ! in_array($role->name, Roles::PROTECTED_PLATFORM, true))
            && ($this->grantable === null || $role->permissions->every(fn ($permission) => isset($this->grantable[$permission->name])));
    }

    public function role(Role $role, int $usersCount): array
    {
        $isSystem = in_array($role->name, Roles::PROTECTED_PLATFORM, true);
        $permissions = $role->permissionSummaries();
        // These are display hints. Mutations still recheck the current user, role and permissions.
        $canEdit = ! $isSystem || $this->superAdmin;
        foreach ($permissions as $permission) {
            $canEdit = $canEdit && $this->canSelect($permission['name']);
        }

        return [
            'id' => $role->id,
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => $permissions,
            'users_count' => $usersCount,
            'is_system' => $isSystem,
            'can_edit' => $canEdit,
            'can_assign' => $this->canAssign($role),
            'can_delete' => ! $isSystem && $usersCount === 0,
        ];
    }
}
