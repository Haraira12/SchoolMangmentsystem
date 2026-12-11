<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SettingsGuard;
use App\Models\Branch;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Step 9 — Users (manage_users: Super Admin + Branch Admin).
 *
 * Branch Admin sees/manages only their own branch's users, cannot
 * create or assign Super Admin, and cannot edit a Super Admin or
 * another branch's user. Nobody can change their own role/status or
 * deactivate themselves. Passwords are hashed and never audit-logged.
 */
class SettingsUserController extends Controller
{
    use SettingsGuard;

    public function index(): Response
    {
        Gate::authorize('manage_users');
        $manageAll = $this->manageAll();
        $me = auth()->user();

        $users = User::query()
            ->when(! $manageAll, fn ($q) => $q->where('branch_id', $me->branch_id))
            ->with(['roles:id,name', 'branch:id,name'])
            ->orderBy('name')->get()
            ->map(fn (User $u) => $this->row($u))->values()->all();

        $roles = Role::where('guard_name', 'web')
            ->when(! $manageAll, fn ($q) => $q->where('name', '!=', 'super_admin'))
            ->orderBy('id')->get()
            ->map(fn (Role $r) => [
                'name' => $r->name,
                'label' => ($r->getAttribute('label') ?: SettingsService::roleLabel($r->name)),
            ])->values()->all();

        $branches = Branch::query()
            ->when(! $manageAll, fn ($q) => $q->where('id', $me->branch_id))
            ->orderByDesc('is_parent')->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code])
            ->values()->all();

        return Inertia::render('Settings/Users', [
            'users' => $users,
            'roles' => $roles,
            'branches' => $branches,
            'can' => [
                'manage' => true,
                'manage_all' => $manageAll,
                'create_super_admin' => $manageAll,
            ],
            'current_user_id' => $me->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_users');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'photo' => $this->imageRules(),
        ]);

        $branchId = $this->resolveBranchForRole($data['role'], $data['branch_id'] ?? null);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'branch_id' => $branchId,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->assignRole($data['role']);
        if ($request->hasFile('photo')) {
            $user->update(['profile_photo_path' => $this->storeImage($request, 'photo', 'user-photos', null)]);
        }

        $this->audit('settings_user_created', 'User created: '.$user->name.' ('.$data['role'].')', $branchId, $user, [
            'email' => $user->email, 'role' => $data['role'], 'branch_id' => $branchId,
        ]);

        return redirect()->back()->with('success', 'User created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage_users');
        $this->assertAccessible($user);
        $me = auth()->user();
        $isSelf = (int) $user->id === (int) $me->id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'photo' => $this->imageRules(),
            'remove_photo' => ['sometimes', 'boolean'],
        ]);

        $currentRole = $user->getRoleNames()->first();
        if ($isSelf && ($data['role'] !== $currentRole
            || (int) ($data['branch_id'] ?? 0) !== (int) ($user->branch_id ?? 0))) {
            throw ValidationException::withMessages([
                'role' => 'You cannot change your own role or branch.',
            ]);
        }

        $branchId = $isSelf
            ? $user->branch_id
            : $this->resolveBranchForRole($data['role'], $data['branch_id'] ?? null);

        $attrs = ['name' => $data['name'], 'email' => $data['email'], 'branch_id' => $branchId];
        if ($request->hasFile('photo')) {
            $attrs['profile_photo_path'] = $this->storeImage($request, 'photo', 'user-photos', $user->profile_photo_path);
        } elseif ($request->boolean('remove_photo')) {
            $this->deleteImage($user->profile_photo_path);
            $attrs['profile_photo_path'] = null;
        }
        $user->update($attrs);
        if ($data['role'] !== $currentRole) {
            $user->syncRoles([$data['role']]);
        }

        $this->audit('settings_user_updated', 'User updated: '.$user->name.' ('.$data['role'].')', $branchId, $user, [
            'email' => $user->email, 'role' => $data['role'], 'branch_id' => $branchId,
        ]);

        return redirect()->back()->with('success', 'User saved.');
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage_users');
        $this->assertAccessible($user);

        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        $user->update(['password' => Hash::make($data['password'])]);

        // Never log the password itself.
        $this->audit('settings_user_password_reset', 'Password reset for '.$user->name, $user->branch_id, $user);

        return redirect()->back()->with('success', 'Password updated.');
    }

    public function status(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage_users');
        $this->assertAccessible($user);

        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        if ((int) $user->id === (int) auth()->id() && ! $data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'You cannot deactivate yourself.',
            ]);
        }

        $user->update(['is_active' => (bool) $data['is_active']]);

        $this->audit(
            $user->is_active ? 'settings_user_activated' : 'settings_user_deactivated',
            'User '.($user->is_active ? 'activated' : 'deactivated').': '.$user->name,
            $user->branch_id,
            $user,
        );

        return redirect()->back()->with('success', 'User '.($user->is_active ? 'activated.' : 'deactivated.'));
    }

    /** Private user photo (self, or manage_users within scope). */
    public function photo(Request $request, User $user): BinaryFileResponse
    {
        $me = $request->user();
        abort_unless($me, 403);
        if ((int) $me->id !== (int) $user->id) {
            abort_unless($me->can('manage_users'), 403);
            $this->assertAccessible($user);
        }
        abort_if(! $user->profile_photo_path
            || ! Storage::disk('local')->exists($user->profile_photo_path), 404);

        return response()->file(Storage::disk('local')->path($user->profile_photo_path), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function row(User $u): array
    {
        $role = $u->roles->first()?->name;

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $role,
            'role_label' => $role ? SettingsService::roleLabel($role) : null,
            'branch_id' => $u->branch_id,
            'branch_name' => $u->branch?->name,
            'is_active' => (bool) ($u->is_active ?? true),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
            'photo_url' => $u->profile_photo_path ? route('administration.users.photo', $u) : null,
            'initials' => $u->initials(),
            'is_self' => (int) $u->id === (int) auth()->id(),
        ];
    }

    /**
     * Branch for a role assignment, enforcing: only Super Admin may
     * create/assign super_admin (branch null); Branch Admin only own
     * branch; everyone else needs a branch.
     */
    private function resolveBranchForRole(string $role, ?int $branchId): ?int
    {
        if ($role === 'super_admin') {
            abort_unless($this->manageAll(), 403, 'Only Super Admin can create a Super Admin.');

            return null;
        }
        if (! $this->manageAll()) {
            $own = (int) auth()->user()->branch_id;
            if ($branchId && (int) $branchId !== $own) {
                throw ValidationException::withMessages([
                    'branch_id' => 'You can only manage users in your own branch.',
                ]);
            }

            return $own;
        }
        if (! $branchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Please select a branch for this user.',
            ]);
        }

        return (int) $branchId;
    }

    /** Branch Admin: only own-branch, non-Super-Admin users (else 404). */
    private function assertAccessible(User $user): void
    {
        if ($this->manageAll()) {
            return;
        }
        abort_if(
            $user->branch_id === null
                || (int) $user->branch_id !== (int) auth()->user()->branch_id
                || $user->hasRole('super_admin'),
            404,
        );
    }
}
