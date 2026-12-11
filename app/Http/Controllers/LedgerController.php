<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use App\Services\FeeService;
use App\Services\Pdf\ReportPdf;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 8 — Student Fee Ledger. Finance data: view_reports AND
 * view_fees. A student from another branch 404s (route binding runs
 * before SetCurrentBranch, so the branch check is explicit).
 */
class LedgerController extends Controller
{
    public function __construct(
        private ReportService $reports,
        private FeeService $fees,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeLedger();
        $ledger = $this->reports->ledgerIndex($request->query());

        return Inertia::render('Reports/Ledger', [
            'title' => 'Student Fee Ledger',
            'filters' => $ledger['filters'],
            'options' => $ledger['options'],
            'summary' => $ledger['summary'],
            'chart' => $ledger['chart'],
            'rows' => $ledger['rows'],
            // Same paginator under the alias the page also accepts.
            'students' => $ledger['rows'],
            'exportUrls' => null,
        ]);
    }

    public function show(Student $student): InertiaResponse
    {
        return Inertia::render('Reports/LedgerShow', $this->detailProps($student));
    }

    public function print(Student $student): InertiaResponse
    {
        return Inertia::render('Reports/LedgerPrint', $this->detailProps($student));
    }

    /** Real PDF download; audit-logged like report exports. */
    public function pdf(Student $student, ReportPdf $pdf): Response
    {
        $this->authorizeLedger();
        $this->reports->assertInBranch($student);
        $detail = $this->reports->ledgerDetail($student);

        AuditLog::record(
            'ledger_pdf_exported',
            'Exported fee ledger PDF for '.$student->name
                .' ('.$student->admission_no.')',
            $this->reports->branchId(),
            $student,
            ['student_id' => $student->id],
        );

        $filename = 'ledger-'.($student->admission_no ?: $student->id)
            .'-'.now()->format('Y-m-d').'.pdf';

        return response($pdf->ledgerPdf($detail, (string) auth()->user()?->name), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function detailProps(Student $student): array
    {
        $this->authorizeLedger();
        $this->reports->assertInBranch($student);
        $detail = $this->reports->ledgerDetail($student);
        $branding = $this->fees->printSchoolBranch();

        return [
            'student' => $detail['student'],
            'entries' => $detail['entries'],
            'summary' => $detail['summary'],
            'pdfUrl' => route('reports.ledger.pdf', $student),
            'printUrl' => route('reports.ledger.print', $student),
            // White-label header data for the print page (same source
            // as the Fees / Communication print pages).
            'school' => $branding['school'],
            'branch' => $branding['branch'],
            'printSettings' => $branding['printSettings'],
        ];
    }

    private function authorizeLedger(): void
    {
        Gate::authorize('view_reports');
        Gate::authorize('view_fees');
    }
}
