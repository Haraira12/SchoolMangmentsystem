<?php

namespace App\Http\Controllers;

use App\Models\FeeVoucher;
use App\Services\CommunicationService;
use App\Services\FeeService;
use App\Services\Pdf\CommunicationPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 7 — Voucher notifications: posted vouchers ready to share
 * with parents (native share sheet + PDF). Read: view_communication.
 */
class CommunicationVoucherController extends Controller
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
            'class' => $request->query('class'),
            'section' => $request->query('section'),
            'status' => $request->query('status'),
            'search' => $request->query('search'),
        ];
        $template = $this->communication->defaultTemplate('voucher');

        $q = FeeVoucher::query()
            ->where('branch_id', $this->communication->branchId())
            ->posted()
            ->with('student');
        if (! empty($filters['month'])) {
            $q->where('month', $filters['month']);
        }
        if (in_array($filters['status'], ['unpaid', 'partial', 'paid'], true)) {
            $q->where('status', $filters['status']);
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
                    ->orWhere('guardian_phone', 'like', $s)));
        }

        $vouchers = $q->orderByDesc('month')->orderByDesc('id')->paginate(20)
            ->through(fn (FeeVoucher $v) => [
                'id' => $v->id,
                'voucher_no' => $v->voucher_no,
                'month' => $v->month,
                'month_label' => $this->fees->monthLabel($v->month),
                'due_date' => $v->due_date?->format('Y-m-d'),
                'total_due' => (int) $v->total_due,
                'paid_amount' => (int) $v->paid_amount,
                'remaining' => $v->remaining,
                'status' => $v->status,
                'message_text' => $this->communication->voucherMessage($v, $template),
                'student' => $this->communication->studentRow($v->student),
            ]);
        $vouchers->appends(array_filter($filters));

        $shares = $this->communication->shareSummary();

        return Inertia::render('Communication/Vouchers', [
            'vouchers' => $vouchers,
            'filters' => $filters,
            'options' => [
                'months' => $this->fees->monthOptions(),
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
            ],
            'summary' => [
                'shares_today' => $shares['shares_today'],
                'shares_this_month' => $shares['shares_this_month'],
                'posted_vouchers' => FeeVoucher::query()
                    ->where('branch_id', $this->communication->branchId())
                    ->posted()->count(),
            ],
            'template' => $this->communication->templateProp($template),
            'communicationSettings' => app(\App\Services\SettingsService::class)->communicationSettingsProp(),
            'notificationSettings' => app(\App\Services\SettingsService::class)->notificationSettingsProp(),
            'can' => $this->communication->can(),
        ]);
    }

    /** Real PDF file for the share sheet: {voucher_no}.pdf */
    public function pdf(FeeVoucher $feeVoucher, CommunicationPdf $pdf): Response
    {
        Gate::authorize('view_communication');
        $this->communication->assertInBranch($feeVoucher);

        return response($pdf->voucherPdf($feeVoucher), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$feeVoucher->voucher_no.'.pdf"',
        ]);
    }
}
