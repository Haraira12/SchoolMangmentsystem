<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\FeeStructure;
use App\Services\FeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Fee Structure. Reads need view_fees, writes manage_fees.
 * Branch comes from the session (CurrentBranch), never the request —
 * a crafted branch_id is ignored.
 */
class FeeStructureController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = [
            'search' => $request->query('search'),
            'class' => $request->query('class'),
            'fee_type' => $request->query('fee_type'),
            'frequency' => $request->query('frequency'),
            'status' => $request->query('status'),
            'session' => $request->query('session'),
        ];

        $q = FeeStructure::query()
            ->withCount(['allocations', 'voucherItems']);
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('fee_type', 'like', $s));
        }
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        if (! empty($filters['fee_type'])) {
            $q->where('fee_type', $filters['fee_type']);
        }
        if (! empty($filters['frequency'])) {
            $q->where('frequency', $filters['frequency']);
        }
        if (! empty($filters['status'])) {
            $q->where('is_active', $filters['status'] === 'active');
        }
        if (! empty($filters['session'])) {
            $q->where('session', $filters['session']);
        }

        $rows = $q->orderByRaw("CASE WHEN class = 'ALL' THEN 0 ELSE 1 END")
            ->orderByRaw('CAST(class AS INTEGER)')
            ->orderBy('fee_type')
            ->paginate(20)
            ->through(fn ($s) => $this->fees->structureRow($s));
        $rows->appends(array_filter($filters));

        return Inertia::render('Fees/Structure', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => array_merge(['ALL'], $this->fees->classOptions()),
                'fee_types' => FeeStructure::query()->distinct()->orderBy('fee_type')
                    ->pluck('fee_type')->values()->all(),
                'frequencies' => FeeStructure::FREQUENCIES,
                'sessions' => FeeStructure::query()->distinct()->orderByDesc('session')
                    ->pluck('session')->values()->all(),
            ],
            'can' => $this->fees->can(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $data = $this->validateStructure($request);
        $this->assertNotDuplicate($data);

        $structure = DB::transaction(fn () => FeeStructure::create(array_merge($data, [
            'branch_id' => $this->fees->branchId(),
        ])));

        AuditLog::record('fee_structure_created',
            "Fee structure '{$structure->display_name}' created — ".($structure->class === 'ALL' ? 'All Classes' : 'Class '.$structure->class)." {$structure->fee_type} Rs {$structure->amount} ({$structure->frequency}, {$structure->session})",
            $structure->branch_id, $structure, $data);

        return redirect()->back()->with('success', 'Fee structure created.');
    }

    public function update(Request $request, FeeStructure $feeStructure): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeStructure);
        $data = $this->validateStructure($request);
        $this->assertNotDuplicate($data, $feeStructure->id);

        $before = $feeStructure->only(['name', 'class', 'fee_type', 'amount', 'frequency', 'session', 'is_active']);
        DB::transaction(fn () => $feeStructure->update($data));

        AuditLog::record('fee_structure_updated',
            "Fee structure '{$feeStructure->display_name}' updated — Rs {$feeStructure->amount} ({$feeStructure->frequency})",
            $feeStructure->branch_id, $feeStructure, ['before' => $before, 'after' => $data]);

        return redirect()->back()->with('success', 'Fee structure updated.');
    }

    public function destroy(FeeStructure $feeStructure): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeStructure);

        $allocations = $feeStructure->allocations()->count();
        $items = $feeStructure->voucherItems()->count();
        if ($allocations > 0 || $items > 0) {
            throw ValidationException::withMessages([
                'structure' => "This fee structure is in use ({$allocations} allocation(s), {$items} voucher item(s)) and cannot be deleted — deactivate it instead.",
            ]);
        }

        $label = $feeStructure->display_name;
        DB::transaction(fn () => $feeStructure->delete());
        AuditLog::record('fee_structure_deleted',
            "Fee structure '{$label}' deleted", $this->fees->branchId(), $feeStructure);

        return redirect()->back()->with('success', 'Fee structure deleted.');
    }

    private function validateStructure(Request $request): array
    {
        $branchId = $this->fees->branchId();

        $data = $request->validate([
            'name' => 'nullable|string|max:120',
            'fee_type' => 'required|string|max:40',
            'class' => ['required', 'string', 'max:20'],
            'amount' => 'required|integer|min:0|max:10000000',
            'frequency' => ['required', Rule::in(FeeStructure::FREQUENCIES)],
            'session' => 'required|string|max:20',
            'is_active' => 'sometimes|boolean',
            'description' => 'nullable|string|max:255',
        ]);

        // Class must be ALL or a class that exists in this branch.
        if ($data['class'] !== 'ALL'
            && ! ClassSection::where('branch_id', $branchId)->where('class', $data['class'])->exists()) {
            throw ValidationException::withMessages([
                'class' => "Class {$data['class']} does not exist in this branch.",
            ]);
        }

        $data['is_active'] = $request->boolean('is_active', true);
        if (empty($data['name'])) {
            $data['name'] = null; // display name derived from fee_type
        }

        return $data;
    }

    private function assertNotDuplicate(array $data, ?int $ignoreId = null): void
    {
        $exists = FeeStructure::query()
            ->where('class', $data['class'])
            ->where('fee_type', $data['fee_type'])
            ->where('session', $data['session'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'fee_type' => "A '{$data['fee_type']}' fee structure already exists for "
                    .($data['class'] === 'ALL' ? 'all classes' : 'Class '.$data['class'])
                    ." in session {$data['session']}. Edit that one instead.",
            ]);
        }
    }
}
