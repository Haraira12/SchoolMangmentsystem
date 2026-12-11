<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $settings = app(SettingsService::class);
        $branch = $request->user()
            ? $this->branchModel($request)
            : $settings->defaultBranch();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'initials' => $request->user()->initials(),
                    'photo_url' => $request->user()->profilePhotoUrl(),
                    'roles' => $request->user()->getRoleNames()->values(),
                    'branch_id' => $request->user()->branch_id,
                ] : null,
                // Permission names for menu gating (server is the source of
                // truth — routes enforce the same permissions).
                'permissions' => $request->user()
                    ? $request->user()->getAllPermissions()->pluck('name')->values()
                    : [],
            ],
            // Step 9: branch settings branding (name/session/currency
            // preserved for existing pages; logo/contact/locale added).
            // Guests get the parent branch branding for the login page.
            'school' => $settings->schoolProp($branch),
            // Step 9 shared settings (camelCase) — authenticated only.
            'printSettings' => $request->user() ? $settings->printSettingsProp($branch) : null,
            'communicationSettings' => $request->user() ? $settings->communicationSettingsProp($branch) : null,
            'notificationSettings' => $request->user() ? $settings->notificationSettingsProp($branch) : null,
            // Current branch (session) — Super Admin may switch; branch
            // users are locked to their own branch (enforced server-side).
            'currentBranch' => $request->user() ? $this->currentBranch($request) : null,
            'branches' => $request->user() && $request->user()->hasRole('super_admin')
                ? Branch::where('is_active', true)->orderBy('is_parent', 'desc')->orderBy('name')->get(['id', 'name', 'code'])
                : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    protected function branchModel(Request $request): ?Branch
    {
        $branchId = \App\Support\CurrentBranch::id()
            ?? $request->user()?->branch_id
            ?? $request->session()->get('branch_id');

        return $branchId ? Branch::find($branchId) : app(SettingsService::class)->defaultBranch();
    }

    protected function currentBranch(Request $request): ?array
    {
        // Resolved by SetCurrentBranch (runs before this middleware).
        $branchId = \App\Support\CurrentBranch::id()
            ?? $request->user()?->branch_id
            ?? $request->session()->get('branch_id')
            ?? Branch::where('is_parent', true)->value('id')
            ?? Branch::orderBy('id')->value('id');

        if (! $branchId) {
            return null;
        }

        $branch = Branch::find($branchId);

        return $branch ? [
            'id' => $branch->id,
            'name' => $branch->name,
            'code' => $branch->code,
            'session' => $branch->session,
            'is_parent' => $branch->is_parent,
        ] : null;
    }
}
