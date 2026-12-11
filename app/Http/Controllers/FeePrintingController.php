<?php

namespace App\Http\Controllers;

use App\Models\FeeVoucher;
use App\Services\FeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Voucher Printing (list, single print, bulk print).
 * Read-only: view_fees. Cancelled vouchers are excluded from bulk
 * print unless explicitly requested via lifecycle_status=cancelled.
 */
class FeePrintingController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = $this->filters($request);

        $q = $this->filteredQuery($filters)->with(['student', 'items']);
        $rows = $q->orderByDesc('month')->orderBy('id')->paginate(20)
            ->through(fn ($v) => $this->fees->voucherRow($v));
        $rows->appends(array_filter($filters));

        $summaryBase = $this->filteredQuery(array_merge($filters, ['lifecycle_status' => null]));

        return Inertia::render('Fees/Printing', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
                'months' => $this->fees->monthOptions(),
            ],
            'summary' => [
                'total' => (clone $summaryBase)->count(),
                'draft_count' => (clone $summaryBase)->where('lifecycle_status', 'draft')->count(),
                'posted_count' => (clone $summaryBase)->where('lifecycle_status', 'posted')->count(),
                'cancelled_count' => (clone $summaryBase)->where('lifecycle_status', 'cancelled')->count(),
                'total_due' => (int) (clone $summaryBase)->where('lifecycle_status', '!=', 'cancelled')->sum('total_due'),
            ],
            'can' => $this->fees->can(),
        ]);
    }

    public function voucher(Request $request, FeeVoucher $feeVoucher): Response
    {
        Gate::authorize('view_fees');
        $this->fees->assertInBranch($feeVoucher);
        $feeVoucher->load(['student', 'items']);

        return Inertia::render('Fees/VoucherPrint', array_merge(
            $this->fees->printSchoolBranch(),
            [
                'vouchers' => [$this->fees->voucherDetail($feeVoucher)],
                'print' => $this->fees->printParams($request->only(['paper', 'copies']), false),
                'can' => $this->fees->can(),
            ]
        ));
    }

    public function bulk(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = $this->filters($request);

        $q = $this->filteredQuery($filters)->with(['student', 'items']);
        if (empty($filters['lifecycle_status'])) {
            $q->where('lifecycle_status', '!=', 'cancelled');
        }

        $vouchers = $q->orderByRaw('CAST((SELECT class FROM students WHERE students.id = fee_vouchers.student_id) AS INTEGER)')
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn ($v) => $this->fees->voucherDetail($v))
            ->all();

        return Inertia::render('Fees/VoucherPrint', array_merge(
            $this->fees->printSchoolBranch(),
            [
                'vouchers' => $vouchers,
                'print' => $this->fees->printParams($request->only(['paper', 'copies']), true),
                'can' => $this->fees->can(),
            ]
        ));
    }

    private function filters(Request $request): array
    {
        return [
            'month' => $request->query('month'),
            'class' => $request->query('class'),
            'section' => $request->query('section'),
            'search' => $request->query('search'),
            'lifecycle_status' => $request->query('lifecycle_status'),
        ];
    }

    private function filteredQuery(array $filters)
    {
        $q = FeeVoucher::query();
        if (! empty($filters['month'])) {
            $q->where('month', $filters['month']);
        }
        if (! empty($filters['lifecycle_status'])) {
            $q->where('lifecycle_status', $filters['lifecycle_status']);
        }
        if (! empty($filters['class'])) {
            $q->whereHas('student', fn ($s) => $s->where('class', $filters['class']));
        }
        if (! empty($filters['section'])) {
            $q->whereHas('student', fn ($s) => $s->where('section', $filters['section']));
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('voucher_no', 'like', $s)
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', $s)
                    ->orWhere('admission_no', 'like', $s)
                    ->orWhere('roll_no', 'like', $s)));
        }

        return $q;
    }
}
