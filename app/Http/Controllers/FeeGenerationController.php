<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FeeVoucher;
use App\Models\FeeVoucherItem;
use App\Models\Student;
use App\Models\StudentFeeAllocation;
use App\Services\FeeService;
use App\Services\NumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Voucher Generation. Preview first, then DRAFT vouchers are
 * created transactionally (duplicate-safe: an existing voucher of any
 * lifecycle for student+month is skipped, never regenerated).
 * Only monthly-frequency structures go on a monthly voucher.
 */
class FeeGenerationController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = $this->filters($request);
        $preview = $this->buildPreview($filters);

        $recent = FeeVoucher::with(['student', 'items'])
            ->orderByDesc('id')->limit(10)->get()
            ->map(fn ($v) => $this->fees->voucherRow($v))->all();

        return Inertia::render('Fees/Generation', [
            'filters' => $filters,
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
                'months' => $this->fees->monthOptions(),
            ],
            'preview' => $preview,
            'recent_vouchers' => $recent,
            'can' => $this->fees->can(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $filters = $this->filters($request);
        $month = $filters['month'];
        $branchId = $this->fees->branchId();

        [$generated, $skipped, $noAllocation] = DB::transaction(function () use ($filters, $month, $branchId) {
            $plan = $this->plan($filters, lock: true);
            $generated = 0;
            $skipped = 0;
            $noAllocation = 0;
            $sequence = null;

            foreach ($plan as $row) {
                if ($row['status'] === 'exists') {
                    $skipped++;
                    continue;
                }
                if ($row['status'] === 'no_allocation') {
                    $noAllocation++;
                    continue;
                }

                // Recheck under lock — a concurrent generation may have
                // created this voucher after the preview was built.
                $exists = FeeVoucher::withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('student_id', $row['student']->id)
                    ->where('month', $month)
                    ->lockForUpdate()
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $sequence ??= NumberGenerator::voucherSequenceStart($branchId, $month);
                $amounts = $row['amounts'];

                $voucher = FeeVoucher::create([
                    'branch_id' => $branchId,
                    'student_id' => $row['student']->id,
                    'student_fee_allocation_id' => $row['allocation']->id,
                    'voucher_no' => NumberGenerator::formatVoucherNo($branchId, $month, $sequence++),
                    'month' => $month,
                    'fee_amount' => $amounts['fee_amount'],
                    'discount' => $amounts['discount'],
                    'late_fee' => $amounts['late_fee'],
                    'total_due' => $amounts['total_due'],
                    'paid_amount' => 0,
                    'status' => 'unpaid',
                    'lifecycle_status' => 'draft',
                    'due_date' => $this->fees->dueDateFor($month)->toDateString(),
                    'posted_at' => null,
                ]);

                foreach ($amounts['items'] as $structure) {
                    FeeVoucherItem::create([
                        'branch_id' => $branchId,
                        'fee_voucher_id' => $voucher->id,
                        'fee_structure_id' => $structure->id,
                        'head_name' => $structure->display_name,
                        'fee_type' => $structure->fee_type,
                        'frequency' => $structure->frequency,
                        'amount' => (int) $structure->amount,
                    ]);
                }
                $generated++;
            }

            AuditLog::record('fee_vouchers_generated',
                "Generated {$generated} draft voucher(s) for {$this->fees->monthLabel($month)}"
                .($filters['class'] ? ' — Class '.$filters['class'] : '')
                .($filters['section'] ? '-'.$filters['section'] : '')
                ."; skipped {$skipped} existing; {$noAllocation} without allocation",
                $branchId, null,
                ['month' => $month, 'class' => $filters['class'], 'section' => $filters['section'],
                    'generated' => $generated, 'skipped' => $skipped, 'no_allocation' => $noAllocation]);

            return [$generated, $skipped, $noAllocation];
        });

        return redirect()->back()->with('success',
            "Generated {$generated} draft voucher(s); skipped {$skipped} existing; {$noAllocation} without allocation.");
    }

    // ---- helpers ----

    private function filters(Request $request): array
    {
        $month = (string) ($request->input('month') ?: now()->addMonth()->format('Y-m'));
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw ValidationException::withMessages(['month' => 'Month must be in YYYY-MM format.']);
        }

        return [
            'month' => $month,
            'class' => $request->input('class') ?: null,
            'section' => $request->input('section') ?: null,
        ];
    }

    /**
     * Generation plan for the filtered admitted students:
     * each row = student + allocation + amounts + status
     * (eligible | exists | no_allocation). An allocation with no
     * monthly structures counts as no_allocation for monthly vouchers.
     */
    private function plan(array $filters, bool $lock = false): Collection
    {
        $month = $filters['month'];
        $session = $this->fees->session();

        $students = Student::admitted()
            ->when($filters['class'], fn ($q) => $q->where('class', $filters['class']))
            ->when($filters['section'], fn ($q) => $q->where('section', $filters['section']))
            ->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->orderByRaw('CAST(roll_no AS INTEGER)')->orderBy('roll_no')->orderBy('id')
            ->get();

        $allocations = StudentFeeAllocation::active()
            ->where('session', $session)
            ->whereIn('student_id', $students->pluck('id'))
            ->with('structures')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('student_id');

        $existing = FeeVoucher::where('month', $month)
            ->whereIn('student_id', $students->pluck('id'))
            ->pluck('student_id')
            ->flip();

        return $students->map(function ($student) use ($allocations, $existing, $month) {
            $allocation = $allocations->get($student->id);
            $amounts = $allocation ? $this->fees->monthlyAmounts($allocation, $month) : null;

            $status = 'eligible';
            if ($existing->has($student->id)) {
                $status = 'exists';
            } elseif (! $allocation || $amounts['items']->isEmpty()) {
                $status = 'no_allocation';
                $amounts = ['fee_amount' => 0, 'discount' => 0, 'late_fee' => 0, 'total_due' => 0, 'items' => collect()];
            }

            return [
                'student' => $student,
                'allocation' => $allocation,
                'amounts' => $amounts,
                'status' => $status,
            ];
        });
    }

    private function buildPreview(array $filters): array
    {
        $plan = $this->plan($filters);
        $eligible = $plan->where('status', 'eligible');

        return [
            'month' => $filters['month'],
            'month_label' => $this->fees->monthLabel($filters['month']),
            'eligible_count' => $eligible->count(),
            'already_exists_count' => $plan->where('status', 'exists')->count(),
            'no_allocation_count' => $plan->where('status', 'no_allocation')->count(),
            'total_amount' => (int) $eligible->sum(fn ($r) => $r['amounts']['fee_amount']),
            'total_discount' => (int) $eligible->sum(fn ($r) => $r['amounts']['discount']),
            'total_late_fee' => (int) $eligible->sum(fn ($r) => $r['amounts']['late_fee']),
            'total_due' => (int) $eligible->sum(fn ($r) => $r['amounts']['total_due']),
            'students' => $plan
                ->sortBy(fn ($r) => ['eligible' => 0, 'exists' => 1, 'no_allocation' => 2][$r['status']] ?? 3)
                ->take(50)->map(fn ($r) => [
                'id' => $r['student']->id,
                'name' => $r['student']->name,
                'admission_no' => $r['student']->admission_no,
                'roll_no' => $r['student']->roll_no,
                'class' => $r['student']->class,
                'section' => $r['student']->section,
                'fee_amount' => (int) $r['amounts']['fee_amount'],
                'discount' => (int) $r['amounts']['discount'],
                'late_fee' => (int) $r['amounts']['late_fee'],
                'total_due' => (int) $r['amounts']['total_due'],
                'status' => $r['status'],
            ])->values()->all(),
        ];
    }
}
