<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SettingsGuard;
use App\Models\Branch;
use App\Models\MessageTemplate;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 9 — Branch Management.
 *
 * Super Admin (no home branch): all branches, create, activate /
 * deactivate. Branch Admin: sees and edits ONLY their own branch,
 * cannot create or deactivate branches. A new branch copies the
 * current branch's operational/print/fee settings + default subjects
 * + message templates, keeps its own identity from the form, and
 * starts with empty operational data.
 */
class SettingsBranchController extends Controller
{
    use SettingsGuard;

    public function index(): Response
    {
        Gate::authorize('view_settings');
        $manageAll = $this->manageAll();
        $current = $this->branch();

        $branches = Branch::query()
            ->when(! $manageAll, fn ($q) => $q->where('id', $current->id))
            ->withCount([
                'students as students_count' => fn ($q) => $q->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->admitted(),
                'staff as staff_count' => fn ($q) => $q->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)->active(),
                'users as users_count',
            ])
            ->orderByDesc('is_parent')->orderBy('name')
            ->get()
            ->map(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'address' => $b->address,
                'phone' => $b->phone,
                'email' => $b->email,
                'session' => $b->session,
                'timezone' => $b->timezone,
                'date_format' => $b->date_format,
                'currency' => $b->currency,
                'language' => $b->language,
                'is_parent' => (bool) $b->is_parent,
                'is_active' => (bool) $b->is_active,
                'students_count' => (int) $b->students_count,
                'staff_count' => (int) $b->staff_count,
                'users_count' => (int) $b->users_count,
            ])->values()->all();

        return Inertia::render('Settings/Branches', [
            'branches' => $branches,
            'can' => [
                'manage' => $this->canManage(),
                'create' => $manageAll && $this->canManage(),
                'manage_all' => $manageAll,
            ],
            'current_branch_id' => $current->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        abort_unless($this->manageAll(), 403, 'Only Super Admin can create branches.');

        $data = $this->validateBranch($request);
        $source = $this->branch();
        $sourceSetting = $this->settings()->forBranch($source);

        $branch = DB::transaction(function () use ($data, $source, $sourceSetting) {
            $branch = Branch::create(array_merge($data, [
                'is_parent' => false,
                'is_active' => true,
            ]));

            // Settings copy (own identity) + default subjects.
            $setting = $this->settings()->seedForNewBranch($branch, $sourceSetting);

            // Message templates are settings, not operational data:
            // copy them and remap the selected template ids.
            $idMap = [];
            foreach (MessageTemplate::withoutBranchScope()->where('branch_id', $source->id)->get() as $t) {
                $copy = MessageTemplate::withoutBranchScope()->create([
                    'branch_id' => $branch->id,
                    'name' => $t->name,
                    'type' => $t->type,
                    'body' => $t->body,
                    'is_default' => $t->is_default,
                ]);
                $idMap[$t->id] = $copy->id;
            }
            $setting->update([
                'voucher_template_id' => $idMap[$sourceSetting?->voucher_template_id] ?? null,
                'payment_template_id' => $idMap[$sourceSetting?->payment_template_id] ?? null,
                'reminder_template_id' => $idMap[$sourceSetting?->reminder_template_id] ?? null,
            ]);

            return $branch;
        });

        $this->audit('settings_branch_created', 'Branch created: '.$branch->name.' ('.$branch->code.')', $branch->id, $branch);

        return redirect()->back()->with('success', 'Branch created.');
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $this->assertAccessible($branch);

        $data = $this->validateBranch($request, $branch);
        $branch->update($data);

        // Sync identity fields into the branch's settings row.
        $this->settings()->forBranch($branch)?->update(collect($data)->only([
            'address', 'phone', 'email', 'session',
            'timezone', 'date_format', 'currency', 'language',
        ])->all());

        $this->audit('settings_branch_updated', 'Branch updated: '.$branch->name.' ('.$branch->code.')', $branch->id, $branch);

        return redirect()->back()->with('success', 'Branch saved.');
    }

    public function status(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('manage_settings');
        abort_unless($this->manageAll(), 403, 'Only Super Admin can activate or deactivate branches.');

        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        if (! $data['is_active'] && $branch->is_parent) {
            return redirect()->back()->withErrors([
                'is_active' => 'The parent (Main) branch cannot be deactivated.',
            ]);
        }

        $branch->update(['is_active' => (bool) $data['is_active']]);

        // If the deactivated branch was the session branch, fall back
        // to the parent branch so the selector never points nowhere.
        if (! $branch->is_active && (int) $request->session()->get('branch_id') === (int) $branch->id) {
            $parent = Branch::where('is_parent', true)->first();
            if ($parent) {
                $request->session()->put('branch_id', $parent->id);
            }
        }

        $this->audit(
            $branch->is_active ? 'settings_branch_activated' : 'settings_branch_deactivated',
            'Branch '.($branch->is_active ? 'activated' : 'deactivated').': '.$branch->name,
            $branch->id,
            $branch,
        );

        return redirect()->back()->with('success', 'Branch '.($branch->is_active ? 'activated.' : 'deactivated.'));
    }

    /** Branch Admin may only touch their own branch (others 404). */
    private function assertAccessible(Branch $branch): void
    {
        if (! $this->manageAll()) {
            abort_if((int) auth()->user()->branch_id !== (int) $branch->id, 404);
        }
    }

    private function validateBranch(Request $request, ?Branch $branch = null): array
    {
        // Normalise the code before uniqueness is checked.
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/',
                Rule::unique('branches', 'code')->ignore($branch?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'session' => ['required', 'string', 'max:20'],
            'timezone' => ['required', Rule::in(SettingsService::TIMEZONES)],
            'date_format' => ['required', Rule::in(SettingsService::DATE_FORMATS)],
            'currency' => ['required', Rule::in(SettingsService::CURRENCIES)],
            'language' => ['required', Rule::in(array_keys(SettingsService::LANGUAGES))],
        ]);
    }
}
