<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Student;
use App\Models\User;
use App\Services\TemplateRenderer;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CommunicationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Step 7 — Communication backend: template rendering, voucher/payment
 * share lists, parent list, templates CRUD, share-log (initiation
 * only, status 'shared'), history filters, real PDFs, branch
 * isolation and role security (teacher: no access at all).
 */
class CommunicationTest extends TestCase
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

    private function props($response, ?string $key = null)
    {
        $props = $response->getOriginalContent()->getData()['page']['props'];

        return $key ? $props[$key] : $props;
    }

    private function makeStudent(Branch $branch, array $overrides = []): Student
    {
        static $seq = 0;
        $seq++;

        return Student::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'admission_no' => 'ADM-C'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'roll_no' => str_pad($seq, 2, '0', STR_PAD_LEFT),
            'name' => 'Comm Student '.$seq,
            'gender' => 'female',
            'class' => '1',
            'section' => 'A',
            'guardian_name' => 'Guardian '.$seq,
            'guardian_phone' => '0300-7654321',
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
            'voucher_no' => 'VCH-COMM-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'month' => now()->format('Y-m'),
            'fee_amount' => 5000,
            'discount' => 0,
            'late_fee' => 0,
            'total_due' => 5000,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'lifecycle_status' => 'posted',
            'due_date' => now()->addDays(5)->toDateString(),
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
            'receipt_no' => 'RCP-COMM-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'amount' => 5000,
            'method' => 'cash',
            'paid_at' => now(),
            'collected_by' => $this->admin->id,
            'status' => 'active',
        ], $overrides));
    }

    private function makeTemplate(Branch $branch, array $overrides = []): MessageTemplate
    {
        return MessageTemplate::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'name' => 'Voucher Template',
            'type' => 'voucher',
            'body' => 'Dear {guardian_name}, voucher {voucher_no} for {student_name} of {amount}, due {due_date}.',
            'is_default' => true,
        ], $overrides));
    }

    private function makeLog(Student $student, array $overrides = []): MessageLog
    {
        return MessageLog::withoutBranchScope()->create(array_merge([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
            'type' => 'voucher',
            'reference_no' => 'VCH-COMM-0001',
            'message_text' => 'Hello guardian',
            'shared_by' => $this->admin->id,
            'status' => 'shared',
            'shared_at' => now(),
        ], $overrides));
    }

    // ---- Template rendering ----

    public function test_renderer_replaces_all_placeholders_and_blanks_unknown(): void
    {
        $renderer = new TemplateRenderer;
        $body = '{student_name}|{guardian_name}|{class}|{section}|{voucher_no}|{amount}|{due_date}|{receipt_no}|{remaining}|{school_name}|{month}|{unknown_token}';
        $out = $renderer->render($body, [
            'student_name' => 'Ali Raza',
            'guardian_name' => 'Raza Ahmed',
            'class' => '5',
            'section' => 'A',
            'voucher_no' => 'VCH-1',
            'amount' => 12500,
            'due_date' => '2026-12-10',
            'receipt_no' => 'RCP-1',
            'remaining' => 2500,
            'school_name' => 'Test School',
            'month' => 'December 2026',
        ]);

        $this->assertSame(
            'Ali Raza|Raza Ahmed|5|A|VCH-1|Rs 12,500|10 Dec 2026|RCP-1|Rs 2,500|Test School|December 2026|',
            $out
        );
        $this->assertStringNotContainsString('{', $out);
    }

    // ---- Vouchers page ----

    public function test_vouchers_page_posted_only_rendered_message_and_filters(): void
    {
        $template = $this->makeTemplate($this->main);
        $student = $this->makeStudent($this->main, ['name' => 'Ayesha Khan']);
        $posted = $this->makeVoucher($student);
        $this->makeVoucher($student, [
            'lifecycle_status' => 'draft', 'posted_at' => null,
            'month' => now()->addMonth()->format('Y-m'),
        ]);
        $this->makeVoucher($student, [
            'lifecycle_status' => 'cancelled',
            'month' => now()->subMonth()->format('Y-m'),
        ]);
        $paid = $this->makeVoucher($this->makeStudent($this->main), [
            'status' => 'paid', 'paid_amount' => 5000,
        ]);

        $response = $this->asAdmin()->get('/communication/vouchers');
        $response->assertOk();
        $props = $this->props($response);
        $this->assertSame(2, $props['vouchers']['total']);
        $this->assertSame(2, $props['summary']['posted_vouchers']);
        $this->assertSame($template->id, $props['template']['id']);
        $this->assertTrue($props['can']['manage']);

        $row = collect($props['vouchers']['data'])->firstWhere('id', $posted->id);
        $this->assertSame($posted->voucher_no, $row['voucher_no']);
        $this->assertSame(5000, $row['remaining']);
        $this->assertSame('Ayesha Khan', $row['student']['name']);
        $this->assertStringContainsString($posted->voucher_no, $row['message_text']);
        $this->assertStringContainsString('Rs 5,000', $row['message_text']);
        $this->assertStringNotContainsString('{', $row['message_text']);

        // Status + search filters.
        $filtered = $this->props($this->asAdmin()->get('/communication/vouchers?status=paid'), 'vouchers');
        $this->assertSame([$paid->id], collect($filtered['data'])->pluck('id')->all());

        $searched = $this->props($this->asAdmin()->get('/communication/vouchers?search=Ayesha'), 'vouchers');
        $this->assertSame(1, $searched['total']);
    }

    // ---- Payments page ----

    public function test_payments_page_active_only_rendered_message_and_filters(): void
    {
        $this->makeTemplate($this->main, [
            'name' => 'Payment Template', 'type' => 'payment',
            'body' => 'Received {amount} for {student_name}, receipt {receipt_no}, remaining {remaining}.',
        ]);
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student, ['paid_amount' => 3000, 'status' => 'partial']);
        $cash = $this->makePayment($voucher, ['amount' => 3000, 'method' => 'cash']);
        $this->makePayment($voucher, ['method' => 'bank', 'status' => 'cancelled']);

        $props = $this->props($this->asAdmin()->get('/communication/payments')->assertOk());
        $this->assertSame(1, $props['payments']['total']);
        $this->assertSame(1, $props['summary']['payments_this_month']);
        $row = $props['payments']['data'][0];
        $this->assertSame($cash->receipt_no, $row['receipt_no']);
        $this->assertSame($voucher->voucher_no, $row['voucher_no']);
        $this->assertSame(2000, $row['remaining']);
        $this->assertStringContainsString('Rs 3,000', $row['message_text']);
        $this->assertStringContainsString('Rs 2,000', $row['message_text']);

        $bank = $this->props($this->asAdmin()->get('/communication/payments?method=bank'), 'payments');
        $this->assertSame(0, $bank['total']);
    }

    // ---- Parents page ----

    public function test_parents_page_admitted_with_phone_only_ordered(): void
    {
        $this->makeTemplate($this->main, ['name' => 'Holiday', 'type' => 'general', 'body' => 'Holiday notice']);
        $b = $this->makeStudent($this->main, ['name' => 'Class5 Student', 'class' => '5', 'roll_no' => '01']);
        $a = $this->makeStudent($this->main, ['name' => 'Class1 Student', 'class' => '1', 'roll_no' => '02']);
        $this->makeStudent($this->main, ['name' => 'No Phone', 'guardian_phone' => null]);
        $this->makeStudent($this->main, ['name' => 'Left Student', 'status' => 'left']);
        $this->makeStudent($this->sub, ['name' => 'Other Branch']);

        $props = $this->props($this->asAdmin()->get('/communication/parents')->assertOk());
        $this->assertSame([$a->id, $b->id], collect($props['students'])->pluck('id')->all());
        $this->assertSame(2, $props['summary']['total_parents']);
        $this->assertCount(1, $props['templates']);
        $this->assertSame('general', $props['templates'][0]['type']);
    }

    // ---- Templates CRUD ----

    public function test_templates_crud_single_default_validation_and_audit(): void
    {
        $first = $this->makeTemplate($this->main);

        $this->asAdmin()->post('/communication/templates', [
            'name' => 'New Voucher', 'type' => 'voucher',
            'body' => 'Hi {guardian_name}', 'is_default' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $new = MessageTemplate::withoutBranchScope()->where('name', 'New Voucher')->firstOrFail();
        $this->assertTrue($new->is_default);
        $this->assertFalse($first->fresh()->is_default); // single default per type
        $this->assertDatabaseHas('audit_logs', ['action' => 'message_template_created']);

        $this->asAdmin()->put('/communication/templates/'.$new->id, [
            'name' => 'Renamed', 'type' => 'reminder', 'body' => 'Reminder body', 'is_default' => false,
        ])->assertRedirect();
        $this->assertSame('Renamed', $new->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message_template_updated']);

        // Validation: bad type + missing body.
        $this->asAdmin()->post('/communication/templates', [
            'name' => 'Bad', 'type' => 'sms', 'body' => '',
        ])->assertSessionHasErrors(['type', 'body']);

        $this->asAdmin()->delete('/communication/templates/'.$new->id)->assertRedirect();
        $this->assertDatabaseMissing('message_templates', ['id' => $new->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message_template_deleted']);

        $props = $this->props($this->asAdmin()->get('/communication/templates')->assertOk());
        $this->assertSame(['voucher', 'payment', 'general', 'reminder'], $props['types']);
        $this->assertContains('{student_name}', $props['placeholders']);
        $this->assertContains('{school_name}', $props['placeholders']);
    }

    // ---- Share log ----

    public function test_share_log_server_fills_guardian_reference_and_status(): void
    {
        $template = $this->makeTemplate($this->main);
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        $response = $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'voucher',
            'student_id' => $student->id,
            'fee_voucher_id' => $voucher->id,
            'message_template_id' => $template->id,
            'message_text' => 'Shared voucher message',
            // Client lies — all of these must be ignored server-side.
            'guardian_name' => 'Fake Guardian',
            'guardian_phone' => '9999',
            'reference_no' => 'FAKE-REF',
            'status' => 'delivered',
            'shared_by' => $this->teacher->id,
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
        $log = MessageLog::withoutBranchScope()->firstOrFail();
        $this->assertSame($student->guardian_name, $log->guardian_name);
        $this->assertSame($student->guardian_phone, $log->guardian_phone);
        $this->assertSame($voucher->voucher_no, $log->reference_no);
        $this->assertSame('shared', $log->status); // never faked delivered
        $this->assertSame($this->admin->id, $log->shared_by);
        $this->assertSame($this->main->id, $log->branch_id);
        $this->assertNotNull($log->shared_at);
        $response->assertJsonPath('log.id', $log->id);
        $response->assertJsonPath('log.status', 'shared');
        $this->assertDatabaseHas('audit_logs', ['action' => 'message_shared']);
    }

    public function test_share_log_payment_general_validation_and_mismatch(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);
        $payment = $this->makePayment($voucher);

        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'payment', 'student_id' => $student->id,
            'fee_payment_id' => $payment->id, 'message_text' => 'Receipt shared',
        ])->assertOk()->assertJsonPath('log.reference_no', $payment->receipt_no);

        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $student->id,
            'message_text' => 'Holiday notice shared',
        ])->assertOk()->assertJsonPath('log.reference_no', null);

        // Validation + voucher of a different student.
        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'sms', 'student_id' => $student->id, 'message_text' => '',
        ])->assertStatus(422)->assertJson(['ok' => false]);

        $other = $this->makeStudent($this->main);
        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'voucher', 'student_id' => $other->id,
            'fee_voucher_id' => $voucher->id, 'message_text' => 'Wrong student',
        ])->assertStatus(422);
    }

    // ---- History ----

    public function test_history_filters_month_type_search_shared_by(): void
    {
        $student = $this->makeStudent($this->main, ['name' => 'History Kid', 'guardian_phone' => '0311-9998888']);
        $thisMonth = $this->makeLog($student, ['type' => 'voucher', 'reference_no' => 'VCH-HIST-1']);
        $lastMonth = $this->makeLog($student, [
            'type' => 'payment', 'reference_no' => 'RCP-HIST-1',
            'shared_at' => now()->subMonth(), 'shared_by' => $this->accountant->id,
        ]);

        $props = $this->props($this->asAdmin()->get('/communication/history')->assertOk());
        $this->assertSame(2, $props['logs']['total']);
        $this->assertSame($thisMonth->id, $props['logs']['data'][0]['id']); // latest first
        $this->assertSame(2, $props['summary']['total_shares']);
        $this->assertSame('History Kid', $props['logs']['data'][0]['student_name']);
        $this->assertSame('Super Admin', $props['logs']['data'][0]['shared_by_name']);

        $byMonth = $this->props($this->asAdmin()->get(
            '/communication/history?month='.now()->subMonth()->format('Y-m')), 'logs');
        $this->assertSame([$lastMonth->id], collect($byMonth['data'])->pluck('id')->all());

        $byType = $this->props($this->asAdmin()->get('/communication/history?type=payment'), 'logs');
        $this->assertSame([$lastMonth->id], collect($byType['data'])->pluck('id')->all());

        $bySearch = $this->props($this->asAdmin()->get('/communication/history?search=RCP-HIST'), 'logs');
        $this->assertSame([$lastMonth->id], collect($bySearch['data'])->pluck('id')->all());

        $byPhone = $this->props($this->asAdmin()->get('/communication/history?search=0311-999'), 'logs');
        $this->assertSame(2, $byPhone['total']);

        $byUser = $this->props($this->asAdmin()->get(
            '/communication/history?shared_by='.$this->accountant->id), 'logs');
        $this->assertSame([$lastMonth->id], collect($byUser['data'])->pluck('id')->all());
    }

    // ---- PDFs ----

    public function test_pdf_endpoints_return_real_pdf_files(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);
        $payment = $this->makePayment($voucher);

        $voucherPdf = $this->asAdmin()->get('/communication/vouchers/'.$voucher->id.'/pdf');
        $voucherPdf->assertOk();
        $this->assertSame('application/pdf', $voucherPdf->headers->get('Content-Type'));
        $this->assertStringContainsString($voucher->voucher_no.'.pdf',
            $voucherPdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $voucherPdf->getContent());
        $this->assertGreaterThan(1000, strlen($voucherPdf->getContent()));

        $receiptPdf = $this->asAdmin()->get('/communication/payments/'.$payment->id.'/pdf');
        $receiptPdf->assertOk();
        $this->assertSame('application/pdf', $receiptPdf->headers->get('Content-Type'));
        $this->assertStringContainsString($payment->receipt_no.'.pdf',
            $receiptPdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $receiptPdf->getContent());
        $this->assertGreaterThan(1000, strlen($receiptPdf->getContent()));
    }

    // ---- Branch isolation ----

    public function test_branch_isolation_404s_and_no_leaks(): void
    {
        $subStudent = $this->makeStudent($this->sub);
        $subVoucher = $this->makeVoucher($subStudent);
        $subPayment = $this->makePayment($subVoucher);
        $subTemplate = $this->makeTemplate($this->sub, ['name' => 'Sub Template']);
        $this->makeLog($subStudent);

        $this->asAdmin()->get('/communication/vouchers/'.$subVoucher->id.'/pdf')->assertNotFound();
        $this->asAdmin()->get('/communication/payments/'.$subPayment->id.'/pdf')->assertNotFound();
        $this->asAdmin()->put('/communication/templates/'.$subTemplate->id, [
            'name' => 'Hacked', 'type' => 'general', 'body' => 'x',
        ])->assertNotFound();
        $this->asAdmin()->delete('/communication/templates/'.$subTemplate->id)->assertNotFound();
        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $subStudent->id, 'message_text' => 'x',
        ])->assertNotFound();

        $mainStudent = $this->makeStudent($this->main);
        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'voucher', 'student_id' => $mainStudent->id,
            'fee_voucher_id' => $subVoucher->id, 'message_text' => 'x',
        ])->assertNotFound();
        $this->asAdmin()->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $mainStudent->id,
            'message_template_id' => $subTemplate->id, 'message_text' => 'x',
        ])->assertNotFound();

        // Lists show Main only.
        $this->assertSame(0, $this->props($this->asAdmin()->get('/communication/vouchers'), 'vouchers')['total']);
        $this->assertSame(0, $this->props($this->asAdmin()->get('/communication/history'), 'logs')['total']);
        $this->assertSame([], $this->props($this->asAdmin()->get('/communication/templates'), 'templates'));
    }

    // ---- Permissions ----

    public function test_teacher_has_no_communication_access_at_all(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        foreach (['vouchers', 'payments', 'parents', 'templates', 'history'] as $page) {
            $this->actingAs($this->teacher)->get('/communication/'.$page)->assertForbidden();
        }
        $this->actingAs($this->teacher)
            ->get('/communication/vouchers/'.$voucher->id.'/pdf')->assertForbidden();
        $this->actingAs($this->teacher)->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $student->id, 'message_text' => 'bulk',
        ])->assertForbidden();
        $this->actingAs($this->teacher)->post('/communication/templates', [
            'name' => 'X', 'type' => 'general', 'body' => 'x',
        ])->assertForbidden();
    }

    public function test_front_desk_and_accountant_manage_principal_view_only(): void
    {
        $student = $this->makeStudent($this->main);

        // Front desk: view + share + templates.
        $this->actingAs($this->frontDesk)->get('/communication/vouchers')->assertOk();
        $this->actingAs($this->frontDesk)->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $student->id, 'message_text' => 'hi',
        ])->assertOk();
        $this->actingAs($this->frontDesk)->post('/communication/templates', [
            'name' => 'FD Template', 'type' => 'general', 'body' => 'body',
        ])->assertRedirect();

        // Accountant: view + share.
        $this->actingAs($this->accountant)->get('/communication/payments')->assertOk();
        $this->actingAs($this->accountant)->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $student->id, 'message_text' => 'hi',
        ])->assertOk();

        // Principal: view only — share + template writes forbidden,
        // and can.manage is false in props.
        $props = $this->props($this->actingAs($this->principal)->get('/communication/vouchers')->assertOk());
        $this->assertFalse($props['can']['manage']);
        $this->actingAs($this->principal)->postJson('/communication/share-log', [
            'type' => 'general', 'student_id' => $student->id, 'message_text' => 'hi',
        ])->assertForbidden();
        $this->actingAs($this->principal)->post('/communication/templates', [
            'name' => 'P Template', 'type' => 'general', 'body' => 'body',
        ])->assertForbidden();
    }

    // ---- Seeder ----

    public function test_communication_seeder_idempotent(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);
        $this->makePayment($voucher);

        $this->seed(CommunicationSeeder::class);
        $templates = MessageTemplate::withoutBranchScope()->count();
        $logs = MessageLog::withoutBranchScope()->count();
        $this->assertSame(10, $templates); // 5 per branch x 2 branches
        $this->assertGreaterThan(0, $logs);
        $this->assertSame(
            $logs,
            MessageLog::withoutBranchScope()->where('branch_id', $this->main->id)->count()
        );
        $this->assertSame(
            $logs,
            MessageLog::withoutBranchScope()->where('status', 'shared')->count()
        );

        $this->seed(CommunicationSeeder::class);
        $this->assertSame($templates, MessageTemplate::withoutBranchScope()->count());
        $this->assertSame($logs, MessageLog::withoutBranchScope()->count());
    }
}
