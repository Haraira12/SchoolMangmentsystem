<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SettingsGuard;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Step 9 — Roles & Permissions (manage_roles only; in practice
 * Super Admin). Super Admin is locked: it always holds every
 * permission and cannot be reduced, renamed or deleted. System
 * roles cannot be renamed/deleted; a role with users cannot be
 * deleted. Changes apply immediately (permission cache flushed).
 */
class SettingsRoleController extends Controller
{
    use SettingsGuard;

    public function index(): Response
    {
        Gate::authorize('manage_roles');

        $roles = Role::where('guard_name', 'web')
            ->withCount('users')->with('permissions:id,name')
            ->orderBy('id')->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => $this->label($role),
                'is_system' => in_array($role->name, SettingsService::SYSTEM_ROLES, true),
                'users_count' => (int) $role->users_count,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ])->values()->all();

        $groups = collect(SettingsService::PERMISSION_GROUPS)->map(fn ($group) => [
            'key' => $group['key'],
            'label' => $group['label'],
            'permissions' => collect($group['permissions'])
                ->map(fn ($label, $name) => ['name' => $name, 'label' => $label])
                ->values()->all(),
        ])->values()->all();

        return Inertia::render('Settings/Roles', [
            'roles' => $roles,
            'permission_groups' => $groups,
            'can' => ['manage' => true],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_roles');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'label' => ['nullable', 'string', 'max:80'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(SettingsService::allPermissionNames())],
        ]);

        $name = $this->normalize($data['name']);
        if ($name === '' || Role::where('name', $name)->where('guard_name', 'web')->exists()) {
            throw ValidationException::withMessages([
                'name' => 'A role with this name already exists.',
            ]);
        }

        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $this->setLabel($role, $data['label'] ?? null);
        $role->syncPermissions($data['permissions'] ?? []);
        $this->flushCache();

        $this->audit('settings_role_created', 'Role created: '.$this->label($role), null, null, [
            'role' => $name, 'permissions' => $data['permissions'] ?? [],
        ]);

        return redirect()->back()->with('success', 'Role created.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        Gate::authorize('manage_roles');

        if ($role->name === 'super_admin') {
            throw ValidationException::withMessages([
                'permissions' => 'Super Admin is locked and always has every permission.',
            ]);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'label' => ['sometimes', 'nullable', 'string', 'max:80'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(SettingsService::allPermissionNames())],
        ]);

        $isSystem = in_array($role->name, SettingsService::SYSTEM_ROLES, true);
        $before = $role->permissions()->pluck('name')->all();

        if (! empty($data['name'])) {
            $newName = $this->normalize($data['name']);
            if ($newName !== $role->name) {
                if ($isSystem) {
                    throw ValidationException::withMessages([
                        'name' => 'System roles cannot be renamed.',
                    ]);
                }
                if ($newName === '' || Role::where('name', $newName)
                    ->where('guard_name', 'web')->where('id', '!=', $role->id)->exists()) {
                    throw ValidationException::withMessages([
                        'name' => 'A role with this name already exists.',
                    ]);
                }
                $role->update(['name' => $newName]);
            }
        }
        if (array_key_exists('label', $data)) {
            $this->setLabel($role, $data['label']);
        }
        if (array_key_exists('permissions', $data)) {
            $role->syncPermissions($data['permissions'] ?? []);
        }
        $this->flushCache();

        $this->audit('settings_role_updated', 'Role updated: '.$this->label($role), null, null, [
            'role' => $role->name,
            'permissions_before' => $before,
            'permissions_after' => $role->fresh()->permissions()->pluck('name')->all(),
        ]);

        return redirect()->back()->with('success', 'Role saved.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        Gate::authorize('manage_roles');

        if ($role->name === 'super_admin'
            || in_array($role->name, SettingsService::SYSTEM_ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => 'System roles cannot be deleted.',
            ]);
        }
        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'This role has users assigned. Reassign them before deleting it.',
            ]);
        }

        $name = $role->name;
        $role->delete();
        $this->flushCache();

        $this->audit('settings_role_deleted', 'Role deleted: '.$name, null, null, ['role' => $name]);

        return redirect()->back()->with('success', 'Role deleted.');
    }

    private function normalize(string $name): string
    {
        return Str::slug(trim($name), '_');
    }

    private function label(Role $role): string
    {
        $label = Schema::hasColumn('roles', 'label') ? $role->getAttribute('label') : null;

        return $label ?: SettingsService::roleLabel($role->name);
    }

    private function setLabel(Role $role, ?string $label): void
    {
        if ($label && Schema::hasColumn('roles', 'label')) {
            $role->forceFill(['label' => $label])->save();
        }
    }

    private function flushCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
