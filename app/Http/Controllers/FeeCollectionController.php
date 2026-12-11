<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\Student;
use App\Services\FeeService;
use App\Services\NumberGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Fee Collection & Receipts.
 * Only POSTED vouchers can be collected against. The server assesses
 * the late fee (once), rejects overpayment, generates the receipt
 * number and recomputes paid_amount/status from active payments.
 * Cancelled payments stay in history but never count.
 */
class FeeCollectionController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = [
            'search' => $request->query('search'),
            'student' => $request->query('student'),
            'voucher' => $request->query('voucher'),
        ];

        // Explicit student id: branch-scoped, cross-branch 404s.
        $selected = null;
        if (! empty($filters['student'])) {
            $selected = Student::admitted()->findOrFail((int) $filters['student']);
        } elseif (! empty($filters['voucher'])) {
            $voucher = FeeVoucher::where('voucher_no', $filters['voucher'])->first()
                ?? (is_numeric($filters['voucher']) ? FeeVoucher::find((int) $filters['voucher']) : null);
            $selected = $voucher?->student;
        }

        $searchResults = ['students' => [], 'vouchers' => []];
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $searchResults['students'] = Student::admitted()
                ->where(fn ($w) => $w->where('name', 'like', $s)
                    ->orWhere('admission_no', 'like', $s)
                    ->orWhere('roll_no', 'like', $s)
                    ->orWhere('guardian_phone', 'like', $s))
                ->orderBy('name')->limit(10)->get()
                ->map(fn ($st) => $this->fees->studentSummary($st))->all();

            $searchResults['vouchers'] = FeeVoucher::with(['student', 'items'])
                ->where('voucher_no', 'like', $s)
                ->orderByDesc('id')->limit(10)->get()
                ->map(fn ($v) => $this->fees->voucherRow($v))->all();
        }

        $vouchers = [];
        $payments = [];
        if ($selected) {
            $vouchers = FeeVoucher::with(['student', 'items'])
                ->where('student_id', $selected->id)
                ->where('lifecycle_status', 'posted')
                ->orderByDesc('month')->orderByDesc('id')->get()
                ->map(function ($v) {
                    $row = $this->fees->voucherDetail($v);
                    $row['outstanding'] = $v->remaining > 0;

                    return $row;
                })->all();

            $payments = FeePayment::with(['collectedBy:id,name', 'voucher:id,voucher_no'])
                ->where('student_id', $selected->id)
                ->orderByDesc('paid_at')->orderByDesc('id')->limit(30)->get()
                ->map(fn ($p) => $this->fees->paymentRow($p))->all();
        }

        $recentPayments = FeePayment::with(['student', 'voucher:id,voucher_no', 'collectedBy:id,name'])
            ->orderByDesc('paid_at')->orderByDesc('id')->limit(15)->get()
            ->map(fn ($p) => $this->fees->paymentRow($p))->all();

        $month = now()->format('Y-m');
        $monthVouchers = FeeVoucher::posted()->where('month', $month);
        $monthDue = (int) (clone $monthVouchers)->sum('total_due');
        $monthCollected = (int) (clone $monthVouchers)->sum('paid_amount');

        return Inertia::render('Fees/Collection', [
            'filters' => $filters,
            'summary' => [
                'today_collected' => (int) FeePayment::active()
                    ->whereDate('paid_at', now()->toDateString())->sum('amount'),
                'today_count' => FeePayment::active()
                    ->whereDate('paid_at', now()->toDateString())->count(),
                'month' => $month,
                'month_label' => $this->fees->monthLabel($month),
                'month_collected' => $monthCollected,
                'month_pending' => $monthDue - $monthCollected,
                'month_due' => $monthDue,
            ],
            'search_results' => $searchResults,
            'selected_student' => $selected ? $this->fees->studentSummary($selected) : null,
            'vouchers' => $vouchers,
            'payments' => $payments,
            'recent_payments' => $recentPayments,
            'options' => ['methods' => FeePayment::METHODS],
            'can' => $this->fees->can(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $data = $request->validate([
            'fee_voucher_id' => 'required|integer',
            'amount' => 'required|integer|min:1|max:10000000',
            'method' => ['required', Rule::in(FeePayment::METHODS)],
            'paid_at' => 'nullable|date',
        ]);
        $branchId = $this->fees->branchId();

        $payment = DB::transaction(function () use ($data, $branchId) {
            // Branch scope: a cross-branch voucher id 404s here.
            $voucher = FeeVoucher::where('id', $data['fee_voucher_id'])
                ->lockForUpdate()->firstOrFail();

            if (! $voucher->isPosted()) {
                throw ValidationException::withMessages([
                    'fee_voucher_id' => "Fee can only be collected against a posted voucher. Voucher {$voucher->voucher_no} is {$voucher->lifecycle_status}.",
                ]);
            }

            // Late fee first (once), then the overpayment check uses the
            // updated remaining balance.
            $lateFee = $this->fees->assessLateFee($voucher);
            if ($lateFee > 0) {
                AuditLog::record('fee_late_fee_assessed',
                    "Late fee Rs {$lateFee} assessed on voucher {$voucher->voucher_no} (due {$voucher->due_date?->format('d M Y')})",
                    $branchId, $voucher, ['late_fee' => $lateFee, 'total_due' => $voucher->total_due]);
            }

            $voucher->recalculatePaid();
            if ((int) $data['amount'] > $voucher->remaining) {
                throw ValidationException::withMessages([
                    'amount' => "Amount Rs {$data['amount']} is more than the remaining balance Rs {$voucher->remaining} on voucher {$voucher->voucher_no}.",
                ]);
            }

            $payment = FeePayment::create([
                'branch_id' => $branchId,
                'fee_voucher_id' => $voucher->id,
                'student_id' => $voucher->student_id,
                'receipt_no' => NumberGenerator::nextReceiptNo($branchId),
                'amount' => (int) $data['amount'],
                'method' => $data['method'],
                'paid_at' => $data['paid_at'] ?? now(),
                'collected_by' => auth()->id(),
                'status' => 'active',
            ]);

            $voucher->recalculatePaid();

            AuditLog::record('fee_collected',
                "Fee collected — Rs {$payment->amount} ({$payment->method}) against voucher {$voucher->voucher_no}, receipt {$payment->receipt_no}, remaining Rs {$voucher->remaining}",
                $branchId, $payment,
                ['voucher_id' => $voucher->id, 'amount' => $payment->amount,
                    'method' => $payment->method, 'remaining' => $voucher->remaining]);

            return $payment;
        });

        return redirect()->route('fees.collection.receipt', $payment)
            ->with('success', "Fee collected — receipt {$payment->receipt_no}.");
    }

    public function receipt(Request $request, FeePayment $feePayment): Response
    {
        Gate::authorize('view_fees');
        $this->fees->assertInBranch($feePayment);
        $feePayment->load(['student', 'collectedBy:id,name', 'voucher.student', 'voucher.items']);
        $voucher = $feePayment->voucher;

        return Inertia::render('Fees/ReceiptPrint', array_merge(
            $this->fees->printSchoolBranch(),
            [
                'payment' => $this->fees->paymentRow($feePayment),
                'voucher' => $voucher ? $this->fees->voucherDetail($voucher) : null,
                'student' => $this->fees->studentSummary($feePayment->student),
                'balance_after' => $voucher?->remaining,
                'print' => $this->fees->printParams($request->only(['paper', 'copies']), false),
                'can' => $this->fees->can(),
            ]
        ));
    }

    /** Cancel a payment with a required reason; voucher totals restore. */
    public function cancelPayment(Request $request, FeePayment $feePayment): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feePayment);
        $data = $request->validate(['reason' => 'required|string|max:1000']);

        DB::transaction(function () use ($feePayment, $data) {
            $payment = FeePayment::where('id', $feePayment->id)->lockForUpdate()->firstOrFail();
            if (! $payment->isActive()) {
                throw ValidationException::withMessages([
                    'payment' => "Receipt {$payment->receipt_no} is already cancelled.",
                ]);
            }
            $voucher = FeeVoucher::withoutBranchScope()
                ->where('id', $payment->fee_voucher_id)->lockForUpdate()->first();

            $payment->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancel_reason' => $data['reason'],
            ]);

            if ($voucher) {
                $voucher->recalculatePaid();
            }

            AuditLog::record('fee_payment_cancelled',
                "Payment cancelled — receipt {$payment->receipt_no} Rs {$payment->amount} — {$data['reason']}",
                $payment->branch_id, $payment, ['reason' => $data['reason']]);
        });

        return redirect()->back()->with('success', "Receipt {$feePayment->receipt_no} cancelled.");
    }
}
