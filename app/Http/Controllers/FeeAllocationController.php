<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeAllocation;
use App\Services\FeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Student Fee Allocation (individual + bulk).
 * Reads view_fees, writes manage_fees. Students/structures are always
 * resolved inside the current branch; crafted branch_id is ignored.
 */
class FeeAllocationController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = [
            'search' => $request->query('search'),
            'class' => $request->query('class'),
            'section' => $request->query('section'),
            'allocation_status' => $request->query('allocation_status'),
        ];
        $session = $this->fees->session();

        $q = Student::admitted()->with([
            'feeAllocations' => fn ($a) => $a->where('session', $session)->with('structures'),
        ]);
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('admission_no', 'like', $s)
                ->orWhere('roll_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s));
        }
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        if (! empty($filters['section'])) {
            $q->where('section', $filters['section']);
        }
        if ($filters['allocation_status'] === 'allocated') {
            $q->whereHas('feeAllocations', fn ($a) => $a->where('session', $session)->where('is_active', true));
        } elseif ($filters['allocation_status'] === 'unallocated') {
            $q->whereDoesntHave('feeAllocations', fn ($a) => $a->where('session', $session)->where('is_active', true));
        }

        $rows = $q->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->orderByRaw('CAST(roll_no AS INTEGER)')->orderBy('roll_no')->orderBy('id')
            ->paginate(20)
            ->through(fn ($st) => $this->serializeRow($st));
        $rows->appends(array_filter($filters));

        $totalStudents = Student::admitted()->count();
        $allocated = Student::admitted()
            ->whereHas('feeAllocations', fn ($a) => $a->where('session', $session)->where('is_active', true))
            ->count();

        return Inertia::render('Fees/Allocation', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
                'class_sections' => $this->fees->classSections(),
                'structures' => FeeStructure::active()->orderByRaw("CASE WHEN class = 'ALL' THEN 0 ELSE 1 END")
                    ->orderByRaw('CAST(class AS INTEGER)')->orderBy('fee_type')->get()
                    ->map(fn ($s) => $this->fees->structureOption($s))->all(),
                'defaults' => array_merge(
                    app(\App\Services\SettingsService::class)->feeDefaults($this->fees->branchId()),
                    ['session' => $session],
                ),
            ],
            'summary' => [
                'allocated' => $allocated,
                'unallocated' => $totalStudents - $allocated,
                'total_students' => $totalStudents,
            ],
            'can' => $this->fees->can(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $data = $this->validateAllocation($request, true);

        $students = $this->resolveStudents($data);
        $structures = $this->resolveStructures($data['structure_ids']);

        // Structures must apply to every target student's class.
        $this->assertStructuresApplicable($structures, $students, $data);

        $branchId = $this->fees->branchId();
        $session = $this->fees->session();
        $count = 0;

        DB::transaction(function () use ($students, $structures, $data, $branchId, $session, &$count) {
            foreach ($students as $student) {
                $allocation = StudentFeeAllocation::withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('student_id', $student->id)
                    ->where('session', $session)
                    ->lockForUpdate()
                    ->first();

                $attrs = [
                    'discount_type' => $data['discount_type'],
                    'discount_value' => $data['discount_type'] === 'none' ? 0 : (int) $data['discount_value'],
                    'late_fee_amount' => (int) $data['late_fee_amount'],
                    'late_fee_grace_days' => (int) $data['late_fee_grace_days'],
                    'is_active' => (bool) $data['is_active'],
                ];

                if ($allocation) {
                    $allocation->update($attrs);
                } else {
                    $allocation = StudentFeeAllocation::create(array_merge($attrs, [
                        'branch_id' => $branchId,
                        'student_id' => $student->id,
                        'session' => $session,
                    ]));
                }
                $allocation->structures()->sync($structures->pluck('id')->all());
                $count++;

                AuditLog::record('fee_allocation_saved',
                    "Fee allocation saved for {$student->name} ({$student->admission_no}) — "
                    .$structures->count().' structure(s), discount '
                    .($attrs['discount_type'] === 'none' ? 'none' : $attrs['discount_type'].' '.$attrs['discount_value']),
                    $branchId, $allocation, $attrs + ['structure_ids' => $structures->pluck('id')->all()]);
            }
        });

        return redirect()->back()->with('success', "Fee allocation saved for {$count} student(s).");
    }

    public function update(Request $request, StudentFeeAllocation $allocation): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($allocation);
        $data = $this->validateAllocation($request, false);
        $structures = $this->resolveStructures($data['structure_ids']);
        $student = Student::findOrFail($allocation->student_id);
        $this->assertStructuresApplicable($structures, collect([$student]), $data);

        DB::transaction(function () use ($allocation, $structures, $data, $student) {
            $locked = StudentFeeAllocation::where('id', $allocation->id)->lockForUpdate()->firstOrFail();
            $locked->update([
                'discount_type' => $data['discount_type'],
                'discount_value' => $data['discount_type'] === 'none' ? 0 : (int) $data['discount_value'],
                'late_fee_amount' => (int) $data['late_fee_amount'],
                'late_fee_grace_days' => (int) $data['late_fee_grace_days'],
                'is_active' => (bool) $data['is_active'],
            ]);
            $locked->structures()->sync($structures->pluck('id')->all());

            AuditLog::record('fee_allocation_updated',
                "Fee allocation updated for {$student->name} ({$student->admission_no})",
                $locked->branch_id, $locked,
                ['structure_ids' => $structures->pluck('id')->all()]);
        });

        return redirect()->back()->with('success', 'Fee allocation updated.');
    }

    /** Deactivate (history preserved) instead of deleting. */
    public function destroy(StudentFeeAllocation $allocation): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($allocation);
        $student = Student::find($allocation->student_id);

        DB::transaction(function () use ($allocation, $student) {
            $locked = StudentFeeAllocation::where('id', $allocation->id)->lockForUpdate()->firstOrFail();
            $locked->update(['is_active' => false]);
            AuditLog::record('fee_allocation_deactivated',
                'Fee allocation deactivated for '.($student?->name ?? 'student #'.$allocation->student_id),
                $locked->branch_id, $locked);
        });

        return redirect()->back()->with('success', 'Fee allocation deactivated.');
    }

    // ---- helpers ----

    private function serializeRow(Student $student): array
    {
        $allocation = $student->feeAllocations->first();
        $allocationRow = null;

        if ($allocation) {
            $monthly = $allocation->structures->where('frequency', 'monthly');
            $monthlyTotal = (int) $monthly->sum('amount');
            $discountPreview = $this->fees->discountFor(
                $monthlyTotal, $allocation->discount_type, (int) $allocation->discount_value
            );
            $allocationRow = [
                'id' => $allocation->id,
                'structure_ids' => $allocation->structures->pluck('id')->values()->all(),
                'structures' => $allocation->structures
                    ->map(fn ($s) => $this->fees->structureOption($s))->values()->all(),
                // Serialized as the frontend enum (percentage); stored
                // canonically as 'percent'. Both are accepted on input.
                'discount_type' => $allocation->discount_type === 'percent'
                    ? 'percentage' : $allocation->discount_type,
                'discount_value' => (int) $allocation->discount_value,
                'late_fee_amount' => (int) $allocation->late_fee_amount,
                'late_fee_grace_days' => (int) $allocation->late_fee_grace_days,
                'is_active' => (bool) $allocation->is_active,
                'monthly_total' => $monthlyTotal,
                'discount_preview' => $discountPreview,
                'total_preview' => $monthlyTotal - $discountPreview,
            ];
        }

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'admission_no' => $student->admission_no,
                'roll_no' => $student->roll_no,
                'class' => $student->class,
                'section' => $student->section,
                'guardian_phone' => $student->guardian_phone,
            ],
            'allocation' => $allocationRow,
        ];
    }

    private function validateAllocation(Request $request, bool $withMode): array
    {
        // Accept UI aliases, store the canonical contract values.
        if ($request->input('discount_type') === 'percentage') {
            $request->merge(['discount_type' => 'percent']);
        }
        if ($request->input('mode') === 'selected') {
            $request->merge(['mode' => 'bulk']);
        }

        $rules = [
            'structure_ids' => 'required|array|min:1',
            'structure_ids.*' => 'integer|distinct',
            'discount_type' => ['required', Rule::in(StudentFeeAllocation::DISCOUNT_TYPES)],
            'discount_value' => 'nullable|integer|min:0|max:10000000',
            'late_fee_amount' => 'required|integer|min:0|max:1000000',
            'late_fee_grace_days' => 'required|integer|min:0|max:365',
            'is_active' => 'sometimes|boolean',
        ];
        if ($withMode) {
            $rules += [
                'mode' => ['required', Rule::in(['individual', 'bulk'])],
                'student_id' => 'nullable|integer',
                'student_ids' => 'nullable|array',
                'student_ids.*' => 'integer|distinct',
                'class' => 'nullable|string|max:20',
                'section' => 'nullable|string|max:10',
            ];
        }

        $data = $request->validate($rules);

        if ($data['discount_type'] === 'percent' && (int) ($data['discount_value'] ?? 0) > 100) {
            throw ValidationException::withMessages([
                'discount_value' => 'Percent discount cannot be more than 100%.',
            ]);
        }
        if ($data['discount_type'] !== 'none' && (int) ($data['discount_value'] ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'discount_value' => 'Discount value is required for a percent/fixed discount.',
            ]);
        }
        $data['discount_value'] = (int) ($data['discount_value'] ?? 0);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    /** @return Collection<int, Student> branch-scoped admitted students */
    private function resolveStudents(array $data): Collection
    {
        if ($data['mode'] === 'individual') {
            if (empty($data['student_id'])) {
                throw ValidationException::withMessages(['student_id' => 'Select a student.']);
            }

            return collect([Student::admitted()->findOrFail($data['student_id'])]);
        }

        // Bulk: explicit ids win; otherwise everyone admitted in class(/section).
        if (! empty($data['student_ids'])) {
            $students = Student::admitted()->whereIn('id', $data['student_ids'])->get();
            if ($students->count() !== count($data['student_ids'])) {
                throw ValidationException::withMessages([
                    'student_ids' => 'One or more selected students are not admitted students of this branch.',
                ]);
            }

            return $students;
        }

        if (empty($data['class'])) {
            throw ValidationException::withMessages([
                'class' => 'Select a class (or specific students) for bulk allocation.',
            ]);
        }

        $students = Student::admitted()->where('class', $data['class'])
            ->when(! empty($data['section']), fn ($q) => $q->where('section', $data['section']))
            ->get();
        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'class' => 'No admitted students found for the selected class/section.',
            ]);
        }

        return $students;
    }

    /** @return Collection<int, FeeStructure> active, branch-scoped */
    private function resolveStructures(array $ids): Collection
    {
        $structures = FeeStructure::active()->whereIn('id', $ids)->get();
        if ($structures->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'structure_ids' => 'One or more selected fee structures are inactive or belong to another branch.',
            ]);
        }

        return $structures;
    }

    private function assertStructuresApplicable(Collection $structures, Collection $students, array $data): void
    {
        // For bulk-by-class, the class filter is the applicability class;
        // otherwise every student's own class must match (ALL always fits).
        $classes = ! empty($data['class']) && ($data['mode'] ?? null) === 'bulk' && empty($data['student_ids'])
            ? collect([(string) $data['class']])
            : $students->pluck('class')->map(fn ($c) => (string) $c)->unique();

        foreach ($structures as $structure) {
            foreach ($classes as $class) {
                if ($structure->class !== 'ALL' && (string) $structure->class !== $class) {
                    throw ValidationException::withMessages([
                        'structure_ids' => "Fee structure '{$structure->display_name}' is for "
                            .($structure->class === 'ALL' ? 'all classes' : 'Class '.$structure->class)
                            .", not Class {$class}.",
                    ]);
                }
            }
        }
    }
}
