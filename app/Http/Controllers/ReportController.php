<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Pdf\ReportPdf;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 8 — Reports. Every report needs view_reports; finance reports
 * (collection, defaulters, class fee summary) additionally need
 * view_fees, so teacher/front_desk get 403 everywhere here and a
 * hypothetical view_reports-only role still cannot see money.
 * Exports re-run the same filtered query (all rows, not one page)
 * and are audit-logged.
 */
class ReportController extends Controller
{
    private const DESCRIPTIONS = [
        'collection' => 'Payments received by date, class and method.',
        'defaulters' => 'Posted vouchers with a remaining balance.',
        'class-fee-summary' => 'Due, collected and pending by class and section.',
        'staff-attendance' => 'Daily and monthly staff attendance.',
        'student-strength' => 'Admitted students by class, section and gender.',
        'inquiry-admission' => 'Inquiry to registration to admission funnel.',
        'messages' => 'WhatsApp share history by type and user.',
    ];

    private const COMPONENTS = [
        'collection' => 'Reports/Collection',
        'defaulters' => 'Reports/Defaulters',
        'class-fee-summary' => 'Reports/ClassFeeSummary',
        'staff-attendance' => 'Reports/StaffAttendance',
        'student-strength' => 'Reports/StudentStrength',
        'inquiry-admission' => 'Reports/InquiryAdmission',
        'messages' => 'Reports/Messages',
    ];

    private const ROUTES = [
        'collection' => 'reports.collection',
        'defaulters' => 'reports.defaulters',
        'class-fee-summary' => 'reports.class-fee-summary',
        'staff-attendance' => 'reports.staff-attendance',
        'student-strength' => 'reports.student-strength',
        'inquiry-admission' => 'reports.inquiry-admission',
        'messages' => 'reports.messages',
    ];

    public function __construct(private ReportService $reports) {}

    public function index(): InertiaResponse
    {
        Gate::authorize('view_reports');
        $canViewFees = (bool) auth()->user()?->can('view_fees');

        $reports = collect(ReportService::KEYS)
            ->filter(fn ($key) => ! $this->reports->isFinance($key) || $canViewFees)
            ->map(fn ($key) => [
                'key' => $key,
                'title' => ReportService::TITLES[$key],
                'description' => self::DESCRIPTIONS[$key],
                'url' => route(self::ROUTES[$key]),
                'finance' => $this->reports->isFinance($key),
            ])
            ->values()->all();
        if ($canViewFees) {
            $reports[] = [
                'key' => 'ledger',
                'title' => 'Student Fee Ledger',
                'description' => 'Per-student vouchers, payments and running balance.',
                'url' => route('reports.ledger'),
                'finance' => true,
            ];
        }

        return Inertia::render('Reports/Index', [
            'reports' => $reports,
            'can' => ['view_fees' => $canViewFees],
        ]);
    }

    public function collection(Request $request): InertiaResponse
    {
        return $this->show('collection', $request);
    }

    public function defaulters(Request $request): InertiaResponse
    {
        return $this->show('defaulters', $request);
    }

    public function classFeeSummary(Request $request): InertiaResponse
    {
        return $this->show('class-fee-summary', $request);
    }

    public function staffAttendance(Request $request): InertiaResponse
    {
        return $this->show('staff-attendance', $request);
    }

    public function studentStrength(Request $request): InertiaResponse
    {
        return $this->show('student-strength', $request);
    }

    public function inquiryAdmission(Request $request): InertiaResponse
    {
        return $this->show('inquiry-admission', $request);
    }

    public function messages(Request $request): InertiaResponse
    {
        return $this->show('messages', $request);
    }

    private function show(string $key, Request $request): InertiaResponse
    {
        $this->authorizeReport($key);
        $report = $this->reports->report($key, $request->query());

        $branding = app(\App\Services\FeeService::class)->printSchoolBranch();
        $props = [
            'school' => $branding['school'],
            'branch' => $branding['branch'],
            'printSettings' => $branding['printSettings'],
            'title' => $report['title'],
            'filters' => $report['filters'],
            'options' => $report['options'],
            'summary' => $report['summary'],
            'chart' => $report['chart'],
            'rows' => $report['rows'],
            'exportUrls' => [
                'csv' => $this->exportUrl($key, 'csv', $report['filters']),
                'pdf' => $this->exportUrl($key, 'pdf', $report['filters']),
            ],
        ];
        if (isset($report['mode'])) {
            $props['mode'] = $report['mode'];
        }
        if (isset($report['tables'])) {
            $props['tables'] = $report['tables'];
        }

        return Inertia::render(self::COMPONENTS[$key], $props);
    }

    /** CSV / PDF export of ALL filtered rows; audit-logged. */
    public function export(string $key, Request $request, ReportPdf $pdf): Response
    {
        abort_unless(in_array($key, ReportService::KEYS, true), 404);
        $this->authorizeReport($key);

        $format = $request->query('format', 'csv');
        abort_unless(in_array($format, ['csv', 'pdf'], true), 422);

        $report = $this->reports->report($key, $request->query(), export: true);

        AuditLog::record(
            'report_exported',
            'Exported '.$report['title'].' as '.strtoupper($format)
                .' ('.$report['filters_line'].')',
            $this->reports->branchId(),
            null,
            ['report' => $key, 'format' => $format, 'filters' => $report['filters']],
        );

        $filename = $key.'-report-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            return response($pdf->reportPdf($report, (string) auth()->user()?->name), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            ]);
        }

        return response($this->csv($report), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.csv"',
        ]);
    }

    private function csv(array $report): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, array_values($report['columns']));
        foreach ($report['rows'] as $row) {
            fputcsv($stream, collect(array_keys($report['columns']))
                ->map(fn ($key) => $row[$key] ?? '')
                ->all());
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    private function exportUrl(string $key, string $format, array $filters): string
    {
        return route('reports.export', array_merge(
            ['key' => $key, 'format' => $format],
            array_filter($filters, fn ($v) => $v !== null && $v !== ''),
        ));
    }

    private function authorizeReport(string $key): void
    {
        Gate::authorize('view_reports');
        if ($this->reports->isFinance($key)) {
            Gate::authorize('view_fees');
        }
    }
}
