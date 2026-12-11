<?php

namespace Database\Seeders;

use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles + permissions.
 *
 * Fresh seed: system roles get their default matrix below.
 * Re-run: existing roles keep their (possibly customised) matrix —
 * the seeder never syncs over an admin's changes. The only exception
 * is a permission that did not exist before this run (e.g.
 * manage_users in Step 9): it is granted to the roles whose default
 * matrix includes it, exactly once. Super Admin always holds every
 * permission (locked).
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = SettingsService::allPermissionNames();

        $newPermissions = [];
        foreach ($permissions as $name) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($permission->wasRecentlyCreated) {
                $newPermissions[] = $name;
            }
        }

        $roles = [
            // Super Admin: everything (locked — full access to all modules,
            // all branches, settings, roles and users).
            'super_admin' => $permissions,
            // Branch Admin: everything except managing roles.
            'branch_admin' => array_diff($permissions, ['manage_roles']),
            'principal' => [
                'view_dashboard', 'view_students', 'manage_students', 'admit_students',
                'view_staff', 'mark_attendance', 'view_classes', 'manage_classes',
                'view_fees', 'view_reports', 'view_communication',
            ],
            // Teacher: no communication permission at all (Step 7 lock —
            // bulk parent messaging impossible, enforced server-side).
            'teacher' => ['view_dashboard', 'view_students', 'view_classes'],
            // Accountant + Front Desk run parent communication (Step 7):
            // view pages/PDFs and share + manage templates.
            'accountant' => ['view_dashboard', 'view_fees', 'manage_fees', 'view_reports', 'view_students', 'view_communication', 'manage_communication'],
            'front_desk' => ['view_dashboard', 'view_students', 'manage_students', 'view_communication', 'manage_communication', 'view_staff', 'mark_attendance'],
        ];

        foreach ($roles as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            if (Schema::hasColumn('roles', 'label') && ! $role->getAttribute('label')) {
                $role->forceFill(['label' => SettingsService::roleLabel($roleName)])->save();
            }

            if ($roleName === 'super_admin') {
                // Locked: always every permission.
                $role->syncPermissions($permissions);
            } elseif ($role->wasRecentlyCreated) {
                $role->syncPermissions($perms);
            } else {
                // Existing role: preserve customisations. Only grant
                // permissions introduced by this very run.
                $grant = array_values(array_intersect($perms, $newPermissions));
                if ($grant !== []) {
                    $role->givePermissionTo($grant);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
