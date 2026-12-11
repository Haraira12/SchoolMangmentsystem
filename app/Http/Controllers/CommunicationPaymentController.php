<?php

namespace App\Http\Controllers;

use App\Models\FeePayment;
use App\Services\CommunicationService;
use App\Services\FeeService;
use App\Services\Pdf\CommunicationPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 7 — Payment confirmations: active fee payments ready to share
 * with parents (native share sheet + receipt PDF).
 * Read: view_communication. Month filter = the voucher's fee month.
 */
class CommunicationPaymentController extends Controller
{
    public function __construct(
        private CommunicationService $communication,
        private FeeService $fees,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        Gate::authorize('view_communication');
        $filters = [
            'month' => $request->query('month'),
            'method' => $request->query('method'),
            'search' => $request->query('search'),
        ];
        $template = $this->communication->defaultTemplate('payment');

        $q = FeePayment::query()
            ->where('branch_id', $this->communication->branchId())
            ->active()
            ->with(['student', 'voucher']);
        if (! empty($filters['month'])) {
            $q->whereHas('voucher', fn ($v) => $v->where('month', $filters['month']));
        }
        if (! empty($filters['method'])) {
            $q->where('method', $filters['method']);
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('receipt_no', 'like', $s)
                ->orWhereHas('voucher', fn ($v) => $v->where('voucher_no', 'like', $s))
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', $s)
                    ->orWhere('admission_no', 'like', $s)
                    ->orWhere('guardian_phone', 'like', $s)));
        }

        $payments = $q->orderByDesc('paid_at')->orderByDesc('id')->paginate(20)
            ->through(fn (FeePayment $p) => [
                'id' => $p->id,
                'receipt_no' => $p->receipt_no,
                'amount' => (int) $p->amount,
                'method' => $p->method,
                'paid_at' => $p->paid_at?->format('Y-m-d'),
                'voucher_no' => $p->voucher?->voucher_no,
                'month_label' => $p->voucher ? $this->fees->monthLabel($p->voucher->month) : null,
                'remaining' => $p->voucher ? $p->voucher->remaining : 0,
                'message_text' => $this->communication->paymentMessage($p, $template),
                'student' => $this->communication->studentRow($p->student),
            ]);
        $payments->appends(array_filter($filters));

        $shares = $this->communication->shareSummary();
        $methods = FeePayment::query()
            ->where('branch_id', $this->communication->branchId())
            ->active()->distinct()->pluck('method')->all();

        return Inertia::render('Communication/Payments', [
            'payments' => $payments,
            'filters' => $filters,
            'options' => [
                'months' => $this->fees->monthOptions(),
                'methods' => array_values(array_unique(array_merge(FeePayment::METHODS, $methods))),
            ],
            'summary' => [
                'shares_today' => $shares['shares_today'],
                'shares_this_month' => $shares['shares_this_month'],
                'payments_this_month' => FeePayment::query()
                    ->where('branch_id', $this->communication->branchId())
                    ->active()
                    ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->count(),
            ],
            'template' => $this->communication->templateProp($template),
            'communicationSettings' => app(\App\Services\SettingsService::class)->communicationSettingsProp(),
            'notificationSettings' => app(\App\Services\SettingsService::class)->notificationSettingsProp(),
            'can' => $this->communication->can(),
        ]);
    }

    /** Real PDF file for the share sheet: {receipt_no}.pdf */
    public function pdf(FeePayment $feePayment, CommunicationPdf $pdf): Response
    {
        Gate::authorize('view_communication');
        $this->communication->assertInBranch($feePayment);

        return response($pdf->receiptPdf($feePayment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$feePayment->receipt_no.'.pdf"',
        ]);
    }
}
