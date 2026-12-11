<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\FeeVoucherItem;
use App\Models\Inquiry;
use App\Models\MessageLog;
use App\Models\Registration;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Step 8 — Reports & Student Fee Ledger backend: reconciliation with
 * the dashboard identities, defaulter correctness, ledger running
 * balance (draft/cancelled never move it), CSV/PDF exports with
 * audit logs, branch isolation and role security (teacher and
 * front_desk: 403 everywhere).
 */
class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $accountant;
    private User $principal;
    private User $teacher;
    private User $frontDesk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, RolePermissionSeeder::class]);

        $this->main = Branch::where('code', 'MAIN')->firstOrFail();
        $this->sub = Branch::where('code', 'SUB-01')->firstOrFail();

        $makeUser = function (string $name, string $email, ?Branch $branch, string $role): User {
            $user = User::create([
                'name' => $name, 'email' => $email,
                'password' => Hash::make('Admin@123'), 'branch_id' => $branch?->id,
            ]);
            $user->assignRole($role);

            return $user;
        };

        $this->admin = $makeUser('Super Admin', 'admin@school.local', null, 'super_admin');
        $this->accountant = $makeUser('Accountant', 'accountant@school.local', $this->main, 'accountant');
        $this->principal = $makeUser('Principal', 'principal@school.local', $this->main, 'principal');
        $this->teacher = $makeUser('Teacher', 'teacher@school.local', $this->main, 'teacher');
        $this->frontDesk = $makeUser('Front Desk', 'frontdesk@school.local', $this->main, 'front_desk');

        foreach ([['1', 'A'], ['1', 'B'], ['5', 'A']] as [$class, $section]) {
            ClassSection::withoutBranchScope()->create([
                'branch_id' => $this->main->id, 'class' => $class, 'section' => $section, 'capacity' => 45,
            ]);
        }
    }

    // ---- helpers ----

    private function asAdmin()
    {
        return $this->actingAs($this->admin)->withSession(['branch_id' => $this->main->id]);
    }

    private function asUser(User $user)
    {
        return $this->actingAs($user)->withSession(['branch_id' => $this->main->id]);
    }

    private function props($response, ?string $key = null)
    {
        $props = $response->getOriginalContent()->getData()['page']['props'];

        return $key ? $props[$key] : $props;
    }

    private function pageComponent($response): string
    {
        return $response->getOriginalContent()->getData()['page']['component'];
    }

    /** Summary cards keyed by label. */
    private function summary($response): array
    {
        return collect($this->props($response, 'summary'))->keyBy('label')->all();
    }

    private function makeStudent(Branch $branch, array $overrides = []): Student
    {
        static $seq = 0;
        $seq++;

        return Student::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'admission_no' => 'ADM-R'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'roll_no' => str_pad($seq, 2, '0', STR_PAD_LEFT),
            'name' => 'Report Student '.$seq,
            'gender' => 'male',
            'class' => '1',
            'section' => 'A',
            'guardian_name' => 'Guardian '.$seq,
            'guardian_phone' => '0300-1234567',
            'status' => 'admitted',
            'admission_date' => now()->toDateString(),
        ], $overrides));
    }

    private function makeVoucher(Student $student, array $overrides = []): FeeVoucher
    {
        static $seq = 0;
        $seq++;

        return FeeVoucher::withoutBranchScope()->create(array_merge([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'voucher_no' => 'VCH-REP-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'month' => now()->format('Y-m'),
            'fee_amount' => 5000,
            'discount' => 0,
            'late_fee' => 0,
            'total_due' => 5000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'lifecycle_status' => 'posted',
            'due_date' => now()->subDays(3)->toDateString(),
            'posted_at' => now(),
        ], $overrides));
    }

    private function makePayment(FeeVoucher $voucher, array $overrides = []): FeePayment
    {
        static $seq = 0;
        $seq++;

        return FeePayment::withoutBranchScope()->create(array_merge([
            'branch_id' => $voucher->branch_id,
            'fee_voucher_id' => $voucher->id,
            'student_id' => $voucher->student_id,
            'receipt_no' => 'RCP-REP-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'amount' => 5000,
            'method' => 'cash',
            'paid_at' => now(),
            'collected_by' => $this->admin->id,
            'status' => 'active',
        ], $overrides));
    }

    /** Voucher + matching active payment, paid_amount kept consistent. */
    private function payVoucher(FeeVoucher $voucher, int $amount, array $paymentOverrides = []): FeePayment
    {
        $payment = $this->makePayment($voucher, array_merge(['amount' => $amount], $paymentOverrides));
        $paid = (int) $voucher->paid_amount + ($payment->status === 'active' ? $amount : 0);
        $voucher->update([
            'paid_amount' => $paid,
            'status' => $paid <= 0 ? 'unpaid' : ($paid >= $voucher->total_due ? 'paid' : 'partial'),
        ]);

        return $payment;
    }

    // ---- Index ----

    public function test_reports_index_lists_reports_and_settings_redirects_to_school(): void
    {
        $response = $this->asAdmin()->get('/reports');
        $response->assertOk();
        $this->assertSame('Reports/Index', $this->pageComponent($response));
        $keys = collect($this->props($response, 'reports'))->pluck('key')->all();
        $this->assertSame(
            ['collection', 'defaulters', 'class-fee-summary', 'staff-attendance',
                'student-strength', 'inquiry-admission', 'messages', 'ledger'],
            $keys
        );
        $this->assertTrue($this->props($response, 'can')['view_fees']);

        // Step 9 replaced the settings placeholder: /settings now
        // redirects to School / Campus Settings.
        $this->asAdmin()->get('/settings')->assertRedirect('/settings/school');
    }

    // ---- Collection ----

    public function test_collection_totals_reconcile_with_active_payments(): void
    {
        $s1 = $this->makeStudent($this->main);
        $s2 = $this->makeStudent($this->main, ['section' => 'B']);
        $v1 = $this->makeVoucher($s1);
        $v2 = $this->makeVoucher($s2);

        $this->payVoucher($v1, 5000, ['method' => 'cash', 'paid_at' => now()->startOfMonth()->addDays(1)]);
        $this->payVoucher($v2, 2000, ['method' => 'bank', 'paid_at' => now()->startOfMonth()->addDays(2)]);
        $this->payVoucher($v2, 1000, ['method' => 'online', 'paid_at' => now()->startOfMonth()->addDays(2)]);
        // Cancelled payment never counts.
        $this->makePayment($v1, ['amount' => 9999, 'status' => 'cancelled', 'cancel_reason' => 'Wrong entry']);
        // Last month's payment is outside the default (current month) view.
        $this->payVoucher($v1, 700, ['method' => 'card', 'paid_at' => now()->subMonth()]);

        $response = $this->asAdmin()->get('/reports/collection');
        $response->assertOk();
        $this->assertSame('Reports/Collection', $this->pageComponent($response));

        $summary = $this->summary($response);
        $this->assertSame(8000, $summary['Total Collected']['value']);
        $this->assertSame(3, $summary['Payments']['value']);
        $this->assertSame(5000, $summary['Cash']['value']);
        $this->assertSame(2000, $summary['Bank']['value']);
        $this->assertSame(0, $summary['Card']['value']);
        $this->assertSame(1000, $summary['Online']['value']); // legacy method card appears

        $rows = $this->props($response, 'rows');
        $this->assertSame(3, $rows['total']);
        $this->assertSame(8000, collect($rows['data'])->sum('amount'));
        $this->assertSame(
            ['receipt_no', 'student_name', 'admission_no', 'class', 'section', 'roll_no',
                'voucher_no', 'amount', 'method', 'paid_at', 'collected_by'],
            array_keys($rows['data'][0])
        );
        // Daily chart sums to the same total.
        $this->assertSame(8000, collect($this->props($response, 'chart'))->sum('value'));
        // Filters / options / export URLs follow the contract.
        $filters = $this->props($response, 'filters');
        $this->assertSame(now()->format('Y-m'), $filters['month']);
        $this->assertNull($filters['from']);
        $this->assertCount(12, $this->props($response, 'options')['months']);
        $this->assertStringContainsString('format=csv', $this->props($response, 'exportUrls')['csv']);
        $this->assertStringContainsString('month='.now()->format('Y-m'), $this->props($response, 'exportUrls')['csv']);

        // Method filter.
        $bank = $this->asAdmin()->get('/reports/collection?method=bank');
        $this->assertSame(2000, $this->summary($bank)['Total Collected']['value']);
        $this->assertArrayNotHasKey('Online', $this->summary($bank));

        // from/to override the month (reaches last month's card payment).
        $from = now()->subMonth()->startOfMonth()->toDateString();
        $to = now()->subMonth()->endOfMonth()->toDateString();
        $ranged = $this->asAdmin()->get("/reports/collection?from={$from}&to={$to}");
        $this->assertSame(700, $this->summary($ranged)['Total Collected']['value']);
        $this->assertNull($this->props($ranged, 'filters')['month']);
    }

    // ---- Class fee summary reconciliation ----

    public function test_class_fee_summary_reconciles_and_includes_unallocated(): void
    {
        $a = $this->makeStudent($this->main);                                    // 1-A
        $b = $this->makeStudent($this->main, ['section' => 'B']);                // 1-B
        $c = $this->makeStudent($this->main, ['class' => null, 'section' => null]); // Unallocated
        $d = $this->makeStudent($this->main, ['class' => '5']);                  // 5-A

        $va = $this->makeVoucher($a, ['total_due' => 5000, 'fee_amount' => 5000]);
        $this->payVoucher($va, 5000);
        $vb = $this->makeVoucher($b, ['total_due' => 4000, 'fee_amount' => 4000]);
        $this->payVoucher($vb, 1500);
        $this->makeVoucher($c, ['total_due' => 3000, 'fee_amount' => 3000]);     // unpaid
        $vd = $this->makeVoucher($d, ['total_due' => 6000, 'fee_amount' => 6000]);
        $this->payVoucher($vd, 6000);
        // Draft (next month — one voucher per student per month) and
        // last month posted vouchers are excluded.
        $this->makeVoucher($a, ['month' => now()->addMonth()->format('Y-m'), 'lifecycle_status' => 'draft', 'total_due' => 9999, 'fee_amount' => 9999]);
        $this->makeVoucher($a, ['month' => now()->subMonth()->format('Y-m'), 'total_due' => 8888, 'fee_amount' => 8888]);

        $response = $this->asAdmin()->get('/reports/class-fee-summary');
        $response->assertOk();
        $this->assertSame('Reports/ClassFeeSummary', $this->pageComponent($response));

        $summary = $this->summary($response);
        $this->assertSame(18000, $summary['Total Due']['value']);
        $this->assertSame(12500, $summary['Collected']['value']);
        $this->assertSame(5500, $summary['Pending']['value']);
        $this->assertSame('69.4%', $summary['Collection %']['value']);
        // Dashboard identity: collected + pending = due.
        $this->assertSame(
            $summary['Total Due']['value'],
            $summary['Collected']['value'] + $summary['Pending']['value']
        );

        $rows = $this->props($response, 'rows');
        $this->assertSame(18000, collect($rows)->sum('total_due'));
        $this->assertSame(12500, collect($rows)->sum('collected'));
        $this->assertSame(5500, collect($rows)->sum('pending'));

        $unallocated = collect($rows)->firstWhere('class', 'Unallocated');
        $this->assertNotNull($unallocated);
        $this->assertNull($unallocated['section']);
        $this->assertSame(3000, $unallocated['total_due']);
        $this->assertSame(1, $unallocated['students']);

        $oneB = collect($rows)->first(fn ($r) => $r['class'] === '1' && $r['section'] === 'B');
        $this->assertSame(2500, $oneB['pending']);
        $this->assertSame(37.5, $oneB['collection_percent']);

        // Chart (collected by class) sums to collected.
        $this->assertSame(12500, collect($this->props($response, 'chart'))->sum('value'));
    }

    // ---- Defaulters ----

    public function test_defaulters_exclude_paid_and_draft_include_partial(): void
    {
        $paidStudent = $this->makeStudent($this->main);
        $partialStudent = $this->makeStudent($this->main, ['section' => 'B']);
        $unpaidStudent = $this->makeStudent($this->main, ['class' => '5']);

        $paid = $this->makeVoucher($paidStudent);
        $this->payVoucher($paid, 5000);

        $partial = $this->makeVoucher($partialStudent, ['due_date' => now()->subDays(4)->toDateString()]);
        $this->payVoucher($partial, 2000);

        $this->makeVoucher($unpaidStudent, ['total_due' => 6000, 'fee_amount' => 6000]);
        // Draft with remaining is not a defaulter.
        $this->makeVoucher($paidStudent, ['month' => now()->addMonth()->format('Y-m'), 'lifecycle_status' => 'draft']);
        // Last month unpaid: only visible with month=all.
        $this->makeVoucher($unpaidStudent, ['month' => now()->subMonth()->format('Y-m')]);

        $response = $this->asAdmin()->get('/reports/defaulters');
        $response->assertOk();
        $this->assertSame('Reports/Defaulters', $this->pageComponent($response));

        $summary = $this->summary($response);
        $this->assertSame(2, $summary['Defaulters']['value']);
        $this->assertSame(2, $summary['Unpaid Vouchers']['value']);
        $this->assertSame(9000, $summary['Total Outstanding']['value']); // 3000 + 6000

        $rows = collect($this->props($response, 'rows')['data']);
        $this->assertSame(9000, $rows->sum('remaining'));
        $partialRow = $rows->firstWhere('student_id', $partialStudent->id);
        $this->assertSame(5000, $partialRow['total_due']);
        $this->assertSame(2000, $partialRow['paid_amount']);
        $this->assertSame(3000, $partialRow['remaining']);
        $this->assertSame(4, $partialRow['days_overdue']);
        $this->assertSame($partialStudent->guardian_phone, $partialRow['guardian_phone']);
        $this->assertNull($rows->firstWhere('student_id', $paidStudent->id));

        // month=all pulls in last month too.
        $all = $this->asAdmin()->get('/reports/defaulters?month=all');
        $this->assertSame(3, $this->summary($all)['Unpaid Vouchers']['value']);
        $this->assertSame(14000, $this->summary($all)['Total Outstanding']['value']);
        $this->assertSame(2, $this->summary($all)['Defaulters']['value']); // distinct students

        // Search narrows to one guardian phone.
        $searched = $this->asAdmin()->get('/reports/defaulters?search='.urlencode($partialStudent->name));
        $this->assertSame(1, $this->props($searched, 'rows')['total']);
    }

    // ---- Ledger ----

    public function test_ledger_running_balance_and_cancelled_entries(): void
    {
        $student = $this->makeStudent($this->main);
        $lastMonth = now()->subMonth()->format('Y-m');
        $thisMonth = now()->format('Y-m');
        $nextMonth = now()->addMonth()->format('Y-m');

        $v1 = $this->makeVoucher($student, ['month' => $lastMonth, 'total_due' => 5000, 'fee_amount' => 5500, 'discount' => 500]);
        FeeVoucherItem::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'fee_voucher_id' => $v1->id,
            'head_name' => 'Tuition Fee', 'fee_type' => 'tuition',
            'frequency' => 'monthly', 'amount' => 5500,
        ]);
        $this->payVoucher($v1, 5000, ['paid_at' => now()->subMonth()->addDays(2)]);

        $v2 = $this->makeVoucher($student, ['month' => $thisMonth, 'total_due' => 5000, 'fee_amount' => 5000]);
        $this->payVoucher($v2, 2000, ['method' => 'bank']);
        // Cancelled payment: shown, balance unchanged.
        $this->makePayment($v2, [
            'amount' => 3000, 'status' => 'cancelled',
            'cancel_reason' => 'Cheque bounced', 'paid_at' => now()->addHour(),
        ]);
        // Cancelled voucher (two months ago): shown, balance unchanged.
        $this->makeVoucher($student, [
            'month' => now()->subMonths(2)->format('Y-m'),
            'lifecycle_status' => 'cancelled',
            'cancel_reason' => 'Duplicate voucher',
        ]);
        // Draft voucher next month: shown, balance unchanged.
        $this->makeVoucher($student, ['month' => $nextMonth, 'lifecycle_status' => 'draft']);

        $response = $this->asAdmin()->get('/reports/ledger/'.$student->id);
        $response->assertOk();
        $this->assertSame('Reports/LedgerShow', $this->pageComponent($response));

        $props = $this->props($response);
        $this->assertSame($student->admission_no, $props['student']['admission_no']);
        $this->assertSame(
            ['total_due' => 10000, 'total_paid' => 7000, 'remaining' => 3000,
                'vouchers_count' => 2, 'payments_count' => 2],
            $props['summary']
        );
        $this->assertStringContainsString('/reports/ledger/'.$student->id.'/pdf', $props['pdfUrl']);
        $this->assertStringContainsString('/reports/ledger/'.$student->id.'/print', $props['printUrl']);

        $entries = $props['entries'];
        $this->assertCount(7, $entries);
        // Chronological, voucher before payment within a month.
        $this->assertSame('cancelled', $entries[0]['status']);
        $this->assertSame(0, $entries[0]['balance']);
        $this->assertSame('voucher', $entries[1]['type']);
        $this->assertSame(5000, $entries[1]['balance']);
        $this->assertSame([['name' => 'Tuition Fee', 'amount' => 5500]], $entries[1]['heads']);
        $this->assertSame(500, $entries[1]['discount']);
        $this->assertSame('payment', $entries[2]['type']);
        $this->assertSame(0, $entries[2]['balance']);
        $this->assertNull($entries[2]['heads']);

        $byStatus = collect($entries)->groupBy('status');
        $cancelledPayment = $byStatus['cancelled']->firstWhere('type', 'payment');
        $this->assertSame('Cheque bounced', $cancelledPayment['cancel_reason']);
        $this->assertSame(3000, $cancelledPayment['credit']); // shown…
        $cancelledVoucher = $byStatus['cancelled']->firstWhere('type', 'voucher');
        $this->assertSame('Duplicate voucher', $cancelledVoucher['cancel_reason']);
        $draft = $byStatus['draft']->first();
        $this->assertSame(5000, $draft['debit']); // shown…

        // …but neither moves the balance: final balance = remaining.
        $last = collect($entries)->last();
        $this->assertSame('draft', $last['status']);
        $this->assertSame(3000, $last['balance']);
        $this->assertSame($props['summary']['remaining'], $last['balance']);

        // Print page carries the same props.
        $print = $this->asAdmin()->get('/reports/ledger/'.$student->id.'/print');
        $print->assertOk();
        $this->assertSame('Reports/LedgerPrint', $this->pageComponent($print));
        $this->assertSame($props['entries'], $this->props($print, 'entries'));

        // Ledger index aggregates.
        $index = $this->asAdmin()->get('/reports/ledger');
        $index->assertOk();
        $this->assertSame('Reports/Ledger', $this->pageComponent($index));
        $this->assertSame(
            $this->props($index, 'rows')['total'],
            $this->props($index, 'students')['total']
        );
        $row = collect($this->props($index, 'rows')['data'])->firstWhere('id', $student->id);
        $this->assertSame(10000, $row['total_due']);
        $this->assertSame(7000, $row['total_paid']);
        $this->assertSame(3000, $row['remaining']);

        // Ledger PDF: real PDF + audit log.
        $pdf = $this->asAdmin()->get('/reports/ledger/'.$student->id.'/pdf');
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'ledger_pdf_exported']);
    }

    // ---- Exports ----

    public function test_csv_and_pdf_exports_all_rows_with_audit_log(): void
    {
        $student = $this->makeStudent($this->main, ['name' => 'Export Student']);
        $voucher = $this->makeVoucher($student, ['total_due' => 25000, 'fee_amount' => 25000]);
        // 25 payments — more than one screen page (20).
        for ($i = 0; $i < 25; $i++) {
            $this->makePayment($voucher, ['amount' => 1000, 'method' => 'cash']);
        }
        $voucher->update(['paid_amount' => 25000, 'status' => 'paid']);

        $csv = $this->asAdmin()->get('/reports/collection/export?format=csv');
        $csv->assertOk();
        $this->assertStringStartsWith('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('collection-report-', $csv->headers->get('Content-Disposition'));
        $lines = array_values(array_filter(explode("\n", trim($csv->getContent()))));
        $this->assertCount(26, $lines); // header + all 25 rows, not one page
        $this->assertSame(
            ['Receipt No', 'Student', 'Admission No'],
            array_slice(str_getcsv($lines[0]), 0, 3)
        );
        $this->assertStringContainsString('Export Student', $lines[1]);
        $this->assertStringContainsString(',1000,cash,', $lines[1]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_exported']);

        $pdf = $this->asAdmin()->get('/reports/collection/export?format=pdf');
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        // 25 rows + header/summary fits one page; content stream present.
        $this->assertStringContainsString('/Type /Page', $pdf->getContent());

        // Unknown key / format are rejected.
        $this->asAdmin()->get('/reports/nope/export?format=csv')->assertNotFound();
        $this->asAdmin()->get('/reports/collection/export?format=xlsx')->assertStatus(422);
    }

    // ---- Branch isolation ----

    public function test_branch_isolation_ledger_404_and_collection_excludes_other_branch(): void
    {
        $mainStudent = $this->makeStudent($this->main);
        $subStudent = $this->makeStudent($this->sub);
        $mainVoucher = $this->makeVoucher($mainStudent);
        $subVoucher = $this->makeVoucher($subStudent);
        $this->payVoucher($mainVoucher, 5000);
        $this->payVoucher($subVoucher, 5000);

        // Other branch's student ledger 404s on every ledger route.
        $this->asAdmin()->get('/reports/ledger/'.$subStudent->id)->assertNotFound();
        $this->asAdmin()->get('/reports/ledger/'.$subStudent->id.'/print')->assertNotFound();
        $this->asAdmin()->get('/reports/ledger/'.$subStudent->id.'/pdf')->assertNotFound();

        // Collection only counts the current branch — even with a
        // crafted branch_id parameter.
        $response = $this->asAdmin()->get('/reports/collection?branch_id='.$this->sub->id);
        $this->assertSame(5000, $this->summary($response)['Total Collected']['value']);
        $this->assertSame(1, $this->props($response, 'rows')['total']);

        $ledger = $this->asAdmin()->get('/reports/ledger?branch_id='.$this->sub->id);
        $ids = collect($this->props($ledger, 'rows')['data'])->pluck('id')->all();
        $this->assertSame([$mainStudent->id], $ids);
    }

    // ---- Role security ----

    public function test_teacher_and_front_desk_get_403_everywhere(): void
    {
        $student = $this->makeStudent($this->main);
        $urls = [
            '/reports', '/reports/collection', '/reports/defaulters',
            '/reports/class-fee-summary', '/reports/staff-attendance',
            '/reports/student-strength', '/reports/inquiry-admission',
            '/reports/messages', '/reports/ledger',
            '/reports/ledger/'.$student->id,
            '/reports/ledger/'.$student->id.'/print',
            '/reports/ledger/'.$student->id.'/pdf',
            '/reports/collection/export?format=csv',
            '/reports/collection/export?format=pdf',
            '/reports/defaulters/export?format=csv',
            '/reports/staff-attendance/export?format=csv',
            '/reports/messages/export?format=pdf',
        ];
        foreach ([$this->teacher, $this->frontDesk] as $user) {
            foreach ($urls as $url) {
                $this->asUser($user)->get($url)->assertForbidden();
            }
        }

        // Accountant + principal (view_reports + view_fees) can read finance.
        foreach ([$this->accountant, $this->principal] as $user) {
            $this->asUser($user)->get('/reports/collection')->assertOk();
            $this->asUser($user)->get('/reports/defaulters')->assertOk();
            $this->asUser($user)->get('/reports/ledger')->assertOk();
            $this->asUser($user)->get('/reports/ledger/'.$student->id)->assertOk();
        }
    }

    // ---- Non-finance reports ----

    public function test_staff_attendance_daily_and_monthly(): void
    {
        $makeStaff = function (array $overrides = []): StaffMember {
            static $seq = 0;
            $seq++;

            return StaffMember::withoutBranchScope()->create(array_merge([
                'branch_id' => $this->main->id,
                'staff_code' => 'STF-REP-'.str_pad($seq, 3, '0', STR_PAD_LEFT),
                'name' => 'Report Staff '.$seq,
                'gender' => 'female',
                'designation' => 'Teacher',
                'department' => 'teaching',
                'joining_date' => now()->subYear()->toDateString(),
                'employment_type' => 'full_time',
                'status' => 'active',
            ], $overrides));
        };
        $s1 = $makeStaff();
        $s2 = $makeStaff(['department' => 'admin', 'designation' => 'Clerk']);
        $s3 = $makeStaff();
        $makeStaff(['status' => 'inactive']); // excluded everywhere

        $today = now()->toDateString();
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_member_id' => $s1->id,
            'date' => $today, 'status' => 'present',
        ]);
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_member_id' => $s2->id,
            'date' => $today, 'status' => 'late',
        ]);
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_member_id' => $s1->id,
            'date' => now()->startOfMonth()->toDateString(), 'status' => 'absent',
        ]);

        $daily = $this->asAdmin()->get('/reports/staff-attendance?date='.$today);
        $daily->assertOk();
        $this->assertSame('Reports/StaffAttendance', $this->pageComponent($daily));
        $this->assertSame('daily', $this->props($daily, 'mode'));
        $summary = $this->summary($daily);
        $this->assertSame(1, $summary['Present']['value']);
        $this->assertSame(1, $summary['Late']['value']);
        $this->assertSame(1, $summary['Not Marked']['value']);
        $this->assertSame(3, $summary['Total']['value']);
        $rows = collect($this->props($daily, 'rows'));
        $this->assertSame('Not Marked', $rows->firstWhere('staff_code', $s3->staff_code)['status']);
        $this->assertContains('teaching', $this->props($daily, 'options')['departments']);

        $monthly = $this->asAdmin()->get('/reports/staff-attendance');
        $this->assertSame('monthly', $this->props($monthly, 'mode'));
        $mSummary = $this->summary($monthly);
        $this->assertSame(1, $mSummary['Present']['value']);
        $this->assertSame(1, $mSummary['Absent']['value']);
        $this->assertSame(3, $mSummary['Total Staff']['value']);
        $s1Row = collect($this->props($monthly, 'rows'))->firstWhere('staff_code', $s1->staff_code);
        // s1: absent on the 1st + present today (same row if today is the 1st
        // would collide on the unique date — attendance rows are distinct
        // records either way, total_days counts marked days).
        $this->assertSame($s1Row['present'] + $s1Row['absent'], $s1Row['total_days']);
    }

    public function test_student_strength_sums_to_summary_with_unallocated(): void
    {
        $this->makeStudent($this->main, ['gender' => 'male']);
        $this->makeStudent($this->main, ['gender' => 'female']);
        $this->makeStudent($this->main, ['gender' => 'female', 'section' => 'B']);
        $this->makeStudent($this->main, ['gender' => 'male', 'class' => null, 'section' => null]);
        $this->makeStudent($this->main, ['status' => 'left']); // not admitted
        $this->makeStudent($this->sub);                        // other branch

        $response = $this->asAdmin()->get('/reports/student-strength');
        $response->assertOk();
        $this->assertSame('Reports/StudentStrength', $this->pageComponent($response));
        $summary = $this->summary($response);
        $this->assertSame(4, $summary['Total Students']['value']);
        $this->assertSame(2, $summary['Male']['value']);
        $this->assertSame(2, $summary['Female']['value']);
        $this->assertSame(1, $summary['Classes']['value']);
        $this->assertSame(2, $summary['Sections']['value']);

        $rows = $this->props($response, 'rows');
        $this->assertSame(4, collect($rows)->sum('total'));
        $this->assertSame(2, collect($rows)->sum('male'));
        $this->assertSame(2, collect($rows)->sum('female'));
        $this->assertNotNull(collect($rows)->firstWhere('class', 'Unallocated'));
        $this->assertSame(4, collect($this->props($response, 'chart'))->sum('value'));

        // Class filter (page filter selects) narrows summary + rows.
        $filtered = $this->asAdmin()->get('/reports/student-strength?class=1&section=B');
        $this->assertSame(1, $this->summary($filtered)['Total Students']['value']);
        $this->assertSame(['class' => '1', 'section' => 'B'], $this->props($filtered, 'filters'));
    }

    public function test_inquiry_admission_funnel_and_tables(): void
    {
        foreach ([['new', 'walk-in'], ['contacted', 'phone'], ['converted', 'referral'], ['converted', 'online']] as $i => [$status, $source]) {
            Inquiry::withoutBranchScope()->create([
                'branch_id' => $this->main->id,
                'enquiry_no' => 'ENQ-REP-'.($i + 1),
                'student_name' => 'Inquiry Kid '.($i + 1),
                'class_applying' => '1',
                'phone' => '0300-1111111',
                'source' => $source,
                'status' => $status,
            ]);
        }
        foreach ([['registered', '1'], ['admitted', '1'], ['admitted', '5']] as $i => [$status, $class]) {
            Registration::withoutBranchScope()->create([
                'branch_id' => $this->main->id,
                'reg_no' => 'REG-REP-'.($i + 1),
                'name' => 'Reg Kid '.($i + 1),
                'gender' => 'male',
                'guardian_name' => 'Guardian',
                'guardian_phone' => '0300-2222222',
                'class_applying' => $class,
                'status' => $status,
            ]);
        }

        $response = $this->asAdmin()->get('/reports/inquiry-admission');
        $response->assertOk();
        $this->assertSame('Reports/InquiryAdmission', $this->pageComponent($response));
        $summary = $this->summary($response);
        $this->assertSame(4, $summary['Inquiries']['value']);
        $this->assertSame(3, $summary['Registrations']['value']);
        $this->assertSame(2, $summary['Admissions']['value']);
        $this->assertSame('50.0%', $summary['Conversion %']['value']);
        $this->assertNull($this->props($response, 'filters')['from']);

        $tables = $this->props($response, 'tables');
        $this->assertSame(2, collect($tables['by_status'])->firstWhere('status', 'converted')['count']);
        $this->assertSame(1, collect($tables['by_source'])->firstWhere('source', 'phone')['count']);
        $this->assertSame(2, collect($tables['registrations_by_status'])->firstWhere('status', 'admitted')['count']);
        $this->assertSame(
            [['class' => '1', 'count' => 1], ['class' => '5', 'count' => 1]],
            $tables['admissions_by_class']
        );
        // rows = by_status (export consistency); chart = last 6 months.
        $this->assertSame($tables['by_status'], $this->props($response, 'rows'));
        $this->assertCount(6, $this->props($response, 'chart'));
        $this->assertSame(4, collect($this->props($response, 'chart'))->sum('value'));
    }

    public function test_messages_report_filters_and_summary(): void
    {
        $student = $this->makeStudent($this->main);
        $makeLog = fn (array $overrides = []) => MessageLog::withoutBranchScope()->create(array_merge([
            'branch_id' => $this->main->id,
            'student_id' => $student->id,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
            'type' => 'voucher',
            'reference_no' => 'VCH-REP-0001',
            'message_text' => 'Hello',
            'shared_by' => $this->admin->id,
            'status' => 'shared',
            'shared_at' => now(),
        ], $overrides));

        $makeLog();
        $makeLog(['type' => 'payment', 'reference_no' => 'RCP-REP-0001', 'shared_by' => $this->accountant->id]);
        $makeLog(['type' => 'reminder', 'shared_at' => now()->subMonth()]);

        $response = $this->asAdmin()->get('/reports/messages');
        $response->assertOk();
        $this->assertSame('Reports/Messages', $this->pageComponent($response));
        $summary = $this->summary($response);
        $this->assertSame(2, $summary['Total Shares']['value']); // current month only
        $this->assertSame(1, $summary['Voucher']['value']);
        $this->assertSame(1, $summary['Payment']['value']);
        $this->assertSame(0, $summary['Reminder']['value']);
        $rows = $this->props($response, 'rows');
        $this->assertSame(2, $rows['total']);
        $this->assertSame(
            ['shared_at', 'student_name', 'guardian_phone', 'type', 'reference_no', 'shared_by', 'status'],
            array_keys($rows['data'][0])
        );
        $this->assertSame(MessageLog::TYPES, $this->props($response, 'options')['types']);
        $userNames = collect($this->props($response, 'options')['users'])->pluck('name')->all();
        $this->assertContains('Super Admin', $userNames);
        $this->assertContains('Accountant', $userNames);

        $all = $this->asAdmin()->get('/reports/messages?month=all&type=reminder');
        $this->assertSame(1, $this->summary($all)['Total Shares']['value']);
    }
}
