<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Services\FeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 6 — Voucher Posting + voucher detail.
 * Draft -> posted makes a voucher official dues. Posted vouchers can
 * never be edited/deleted — only cancelled with a reason, and only
 * when no active payment exists. Drafts can be edited (due date),
 * deleted, or cancelled with a reason.
 */
class FeePostingController extends Controller
{
    public function __construct(private FeeService $fees) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view_fees');
        $filters = [
            'month' => $request->query('month'),
            'class' => $request->query('class'),
            'section' => $request->query('section'),
            'search' => $request->query('search'),
            'lifecycle_status' => $request->query('lifecycle_status'),
        ];

        $base = FeeVoucher::query();
        if (! empty($filters['month'])) {
            $base->where('month', $filters['month']);
        }
        if (! empty($filters['class'])) {
            $base->whereHas('student', fn ($s) => $s->where('class', $filters['class']));
        }
        if (! empty($filters['section'])) {
            $base->whereHas('student', fn ($s) => $s->where('section', $filters['section']));
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $base->where(fn ($w) => $w->where('voucher_no', 'like', $s)
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', $s)
                    ->orWhere('admission_no', 'like', $s)
                    ->orWhere('roll_no', 'like', $s)));
        }

        $summary = [
            'draft_count' => (clone $base)->where('lifecycle_status', 'draft')->count(),
            'posted_count' => (clone $base)->where('lifecycle_status', 'posted')->count(),
            'cancelled_count' => (clone $base)->where('lifecycle_status', 'cancelled')->count(),
            'draft_amount' => (int) (clone $base)->where('lifecycle_status', 'draft')->sum('total_due'),
            'posted_amount' => (int) (clone $base)->where('lifecycle_status', 'posted')->sum('total_due'),
        ];

        $q = (clone $base)->with(['student', 'items']);
        if (! empty($filters['lifecycle_status'])) {
            $q->where('lifecycle_status', $filters['lifecycle_status']);
        }
        $rows = $q->orderByDesc('month')->orderBy('id')->paginate(20)
            ->through(fn ($v) => $this->fees->voucherRow($v));
        $rows->appends(array_filter($filters));

        return Inertia::render('Fees/Posting', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
                'months' => $this->fees->monthOptions(),
            ],
            'summary' => $summary,
            'can' => $this->fees->can(),
        ]);
    }

    public function post(FeeVoucher $feeVoucher): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeVoucher);

        DB::transaction(function () use ($feeVoucher) {
            $voucher = FeeVoucher::where('id', $feeVoucher->id)->lockForUpdate()->firstOrFail();
            if ($voucher->isPosted()) {
                throw ValidationException::withMessages([
                    'voucher' => "Voucher {$voucher->voucher_no} is already posted.",
                ]);
            }
            if ($voucher->isCancelled()) {
                throw ValidationException::withMessages([
                    'voucher' => "Voucher {$voucher->voucher_no} is cancelled and cannot be posted.",
                ]);
            }
            $voucher->update(['lifecycle_status' => 'posted', 'posted_at' => now()]);
            AuditLog::record('fee_voucher_posted',
                "Voucher {$voucher->voucher_no} posted — Rs {$voucher->total_due} ({$voucher->month})",
                $voucher->branch_id, $voucher);
        });

        return redirect()->back()->with('success', "Voucher {$feeVoucher->voucher_no} posted.");
    }

    public function bulkPost(Request $request): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|distinct',
        ]);

        $posted = DB::transaction(function () use ($data) {
            // Branch scope: ids from another branch simply do not resolve.
            $vouchers = FeeVoucher::whereIn('id', $data['ids'])
                ->where('lifecycle_status', 'draft')
                ->lockForUpdate()
                ->get();

            foreach ($vouchers as $voucher) {
                $voucher->update(['lifecycle_status' => 'posted', 'posted_at' => now()]);
                AuditLog::record('fee_voucher_posted',
                    "Voucher {$voucher->voucher_no} posted (bulk) — Rs {$voucher->total_due} ({$voucher->month})",
                    $voucher->branch_id, $voucher);
            }

            AuditLog::record('fee_vouchers_posted_bulk',
                'Bulk posting: '.$vouchers->count().' draft voucher(s) posted',
                $this->fees->branchId(), null,
                ['ids' => $vouchers->pluck('id')->all(), 'count' => $vouchers->count()]);

            return $vouchers->count();
        });

        return redirect()->back()->with('success', "{$posted} voucher(s) posted.");
    }

    /** Cancel with a required reason (draft or posted without payments). */
    public function cancel(Request $request, FeeVoucher $feeVoucher): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeVoucher);
        $data = $request->validate(['reason' => 'required|string|max:1000']);

        DB::transaction(function () use ($feeVoucher, $data) {
            $voucher = FeeVoucher::where('id', $feeVoucher->id)->lockForUpdate()->firstOrFail();
            if ($voucher->isCancelled()) {
                throw ValidationException::withMessages([
                    'voucher' => "Voucher {$voucher->voucher_no} is already cancelled.",
                ]);
            }
            $activePaid = (int) $voucher->payments()->where('status', 'active')->sum('amount');
            if ($activePaid > 0 || (int) $voucher->paid_amount > 0) {
                throw ValidationException::withMessages([
                    'voucher' => "Voucher {$voucher->voucher_no} has payments (Rs {$activePaid}) and cannot be cancelled. Cancel the payment(s) first.",
                ]);
            }
            $voucher->update([
                'lifecycle_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancel_reason' => $data['reason'],
            ]);
            AuditLog::record('fee_voucher_cancelled',
                "Voucher {$voucher->voucher_no} cancelled — {$data['reason']}",
                $voucher->branch_id, $voucher, ['reason' => $data['reason']]);
        });

        return redirect()->back()->with('success', "Voucher {$feeVoucher->voucher_no} cancelled.");
    }

    /** Edit due date — draft only. Posted/cancelled are locked. */
    public function update(Request $request, FeeVoucher $feeVoucher): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeVoucher);
        $data = $request->validate(['due_date' => 'required|date']);

        DB::transaction(function () use ($feeVoucher, $data) {
            $voucher = FeeVoucher::where('id', $feeVoucher->id)->lockForUpdate()->firstOrFail();
            if (! $voucher->isDraft()) {
                throw ValidationException::withMessages([
                    'voucher' => "Only a draft voucher can be edited. Voucher {$voucher->voucher_no} is {$voucher->lifecycle_status}.",
                ]);
            }
            $before = $voucher->due_date?->format('Y-m-d');
            $voucher->update(['due_date' => $data['due_date']]);
            AuditLog::record('fee_voucher_updated',
                "Draft voucher {$voucher->voucher_no} due date changed {$before} → {$data['due_date']}",
                $voucher->branch_id, $voucher,
                ['due_date' => ['before' => $before, 'after' => $data['due_date']]]);
        });

        return redirect()->back()->with('success', 'Voucher updated.');
    }

    /** Delete — draft only. */
    public function destroy(FeeVoucher $feeVoucher): RedirectResponse
    {
        Gate::authorize('manage_fees');
        $this->fees->assertInBranch($feeVoucher);

        DB::transaction(function () use ($feeVoucher) {
            $voucher = FeeVoucher::where('id', $feeVoucher->id)->lockForUpdate()->firstOrFail();
            if (! $voucher->isDraft()) {
                throw ValidationException::withMessages([
                    'voucher' => "Only a draft voucher can be deleted. Voucher {$voucher->voucher_no} is {$voucher->lifecycle_status} — cancel it with a reason instead.",
                ]);
            }
            $label = $voucher->voucher_no;
            $branchId = $voucher->branch_id;
            $voucher->items()->delete();
            $voucher->delete();
            AuditLog::record('fee_voucher_deleted',
                "Draft voucher {$label} deleted", $branchId, $voucher);
        });

        return redirect()->back()->with('success', 'Draft voucher deleted.');
    }

    /** Voucher detail: items, payments (incl. cancelled) and audit history. */
    public function show(FeeVoucher $feeVoucher): Response
    {
        Gate::authorize('view_fees');
        $this->fees->assertInBranch($feeVoucher);
        $feeVoucher->load(['student', 'items']);

        $payments = FeePayment::with('collectedBy:id,name')
            ->where('fee_voucher_id', $feeVoucher->id)
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->get();

        $history = AuditLog::with('user:id,name')
            ->where(function ($q) use ($feeVoucher, $payments) {
                $q->where(fn ($w) => $w->where('model_type', FeeVoucher::class)
                    ->where('model_id', $feeVoucher->id));
                if ($payments->isNotEmpty()) {
                    $q->orWhere(fn ($w) => $w->where('model_type', FeePayment::class)
                        ->whereIn('model_id', $payments->pluck('id')));
                }
            })
            ->orderByDesc('created_at')->limit(50)->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'description' => $a->description,
                'user' => $a->user?->name,
                'changes' => $a->changes,
                'time' => $a->created_at->format('d M Y, h:i A'),
            ])->all();

        return Inertia::render('Fees/VoucherShow', [
            'voucher' => $this->fees->voucherDetail($feeVoucher),
            'payments' => $payments->map(fn ($p) => $this->fees->paymentRow($p))->all(),
            'history' => $history,
            'can' => $this->fees->can(),
        ]);
    }
}
