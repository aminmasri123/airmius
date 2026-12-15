<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Support\AdminRoleCatalog;
use App\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAccess($request);

        $catalog = new AdminRoleCatalog($request->user());
        $roles = Role::query()
            ->with('permissions:id,name,description')
            ->withCount('users')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => $catalog->role($role, $role->users_count));

        return Inertia::render('Auth/Dashboard/RolesPermissions/Index', [
            'roles' => $roles,
            'permissionGroups' => $catalog->permissionGroups(),
            'canCreatePermission' => $request->user()->hasRole('super_admin'),
        ]);
    }

    public function storeRole(Request $request)
    {
        $this->authorizeAccess($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('roles', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        app(\App\Services\UserRoleAssignmentService::class)->authorizePermissionSelection($request->user(), $data['permissions'] ?? []);

        DB::transaction(function () use ($data) {
            $role = Role::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($data['permissions'] ?? []);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Rolle erstellt.');
    }

    public function updateRole(Request $request, Role $role)
    {
        $this->authorizeAccess($request);
        $this->authorizeSystemRoleMutation($request, $role);

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        app(\App\Services\UserRoleAssignmentService::class)->authorizePermissionSelection($request->user(), $data['permissions'] ?? []);

        DB::transaction(function () use ($request, $role, $data) {
            $role->update(['description' => $data['description'] ?? null]);
            app(\App\Services\UserRoleAssignmentService::class)->changePermissions($role, $data['permissions'] ?? [], $request->user());
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Rolle aktualisiert.');
    }

    public function destroyRole(Request $request, Role $role)
    {
        $this->authorizeAccess($request);

        abort_if(in_array($role->name, Roles::PROTECTED_PLATFORM, true), 422, 'Systemrollen können nicht gelöscht werden.');
        abort_if($role->users()->exists(), 422, 'Rolle ist noch Nutzern zugewiesen.');

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Rolle gelöscht.');
    }

    public function storePermission(Request $request)
    {
        $this->authorizeAccess($request);
        abort_unless($request->user()->hasRole('super_admin'), 403, 'Nur Super-Admins können neue Berechtigungen erstellen.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('permissions', 'name')],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        Permission::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'guard_name' => 'web',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('success', 'Berechtigung erstellt.');
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless(
            $request->user()->can('user.manage') || $request->user()->can('users.assign_roles'),
            403
        );
    }

    private function authorizeSystemRoleMutation(Request $request, Role $role): void
    {
        if (! in_array($role->name, Roles::PROTECTED_PLATFORM, true)) {
            return;
        }

        abort_unless(
            $request->user()->hasRole('super_admin'),
            403,
            'Systemrollen dürfen nur von Super-Admins bearbeitet werden.'
        );
    }
}
