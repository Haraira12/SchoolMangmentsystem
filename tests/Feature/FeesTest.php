<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeVoucher;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\StudentFeeAllocation;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\FeeModuleSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Step 6 — Fees backend: structure, allocation, generation, printing,
 * posting, collection, branch isolation, role security, dashboard
 * identities, class-teacher picker and the idempotent seeder.
 */
class FeesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $accountant;
    private User $principal;
    private User $teacher;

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

        foreach ([['1', 'A'], ['1', 'B'], ['5', 'A']] as [$class, $section]) {
            ClassSection::withoutBranchScope()->create([
                'branch_id' => $this->main->id, 'class' => $class, 'section' => $section, 'capacity' => 45,
            ]);
        }
        ClassSection::withoutBranchScope()->create([
            'branch_id' => $this->sub->id, 'class' => '1', 'section' => 'A', 'capacity' => 45,
        ]);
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
            'admission_no' => 'ADM-T'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'roll_no' => str_pad($seq, 2, '0', STR_PAD_LEFT),
            'name' => 'Fee Student '.$seq,
            'gender' => 'male',
            'class' => '1',
            'section' => 'A',
            'guardian_name' => 'Guardian '.$seq,
            'guardian_phone' => '0300-1234567',
            'status' => 'admitted',
            'admission_date' => now()->toDateString(),
        ], $overrides));
    }

    private function makeStructure(Branch $branch, array $overrides = []): FeeStructure
    {
        return FeeStructure::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'name' => 'Monthly Tuition',
            'class' => '1',
            'fee_type' => 'tuition',
            'amount' => 3500,
            'frequency' => 'monthly',
            'session' => '2026-27',
            'is_active' => true,
        ], $overrides));
    }

    private function allocate(Student $student, array $structureIds, array $overrides = []): StudentFeeAllocation
    {
        $allocation = StudentFeeAllocation::withoutBranchScope()->create(array_merge([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'session' => '2026-27',
            'discount_type' => 'none',
            'discount_value' => 0,
            'late_fee_amount' => 200,
            'late_fee_grace_days' => 5,
            'is_active' => true,
        ], $overrides));
        $allocation->structures()->sync($structureIds);

        return $allocation;
    }

    private function makeVoucher(Student $student, array $overrides = []): FeeVoucher
    {
        static $seq = 0;
        $seq++;

        return FeeVoucher::withoutBranchScope()->create(array_merge([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'voucher_no' => 'VCH-TEST-'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'month' => now()->format('Y-m'),
            'fee_amount' => 3500,
            'discount' => 0,
            'late_fee' => 0,
            'total_due' => 3500,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'lifecycle_status' => 'posted',
            'due_date' => now()->addDays(5)->toDateString(),
            'posted_at' => now(),
        ], $overrides));
    }

    // ---- Fee Structure ----

    public function test_structure_crud_duplicate_and_delete_rules(): void
    {
        $this->asAdmin()->post('/fees/structure', [
            'name' => 'Monthly Tuition', 'fee_type' => 'tuition', 'class' => '1',
            'amount' => 3500, 'frequency' => 'monthly', 'session' => '2026-27', 'is_active' => true,
            'branch_id' => $this->sub->id, // crafted — must be ignored
        ])->assertRedirect()->assertSessionHas('success');

        $structure = FeeStructure::withoutBranchScope()->firstOrFail();
        $this->assertSame($this->main->id, $structure->branch_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_structure_created']);

        // Duplicate branch/class/fee_type/session -> 422.
        $this->asAdmin()->post('/fees/structure', [
            'name' => 'Tuition Again', 'fee_type' => 'tuition', 'class' => '1',
            'amount' => 4000, 'frequency' => 'monthly', 'session' => '2026-27', 'is_active' => true,
        ])->assertSessionHasErrors('fee_type');
        $this->assertSame(1, FeeStructure::withoutBranchScope()->count());

        // Unknown class -> 422.
        $this->asAdmin()->post('/fees/structure', [
            'name' => 'Bad', 'fee_type' => 'exam', 'class' => '9',
            'amount' => 500, 'frequency' => 'term', 'session' => '2026-27', 'is_active' => true,
        ])->assertSessionHasErrors('class');

        // Update.
        $this->asAdmin()->put("/fees/structure/{$structure->id}", [
            'name' => 'Monthly Tuition', 'fee_type' => 'tuition', 'class' => '1',
            'amount' => 3800, 'frequency' => 'monthly', 'session' => '2026-27', 'is_active' => true,
        ])->assertSessionHas('success');
        $this->assertSame(3800, $structure->fresh()->amount);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_structure_updated']);

        // Delete blocked while allocated; allowed when unused.
        $student = $this->makeStudent($this->main);
        $this->allocate($student, [$structure->id]);
        $this->asAdmin()->delete("/fees/structure/{$structure->id}")
            ->assertSessionHasErrors('structure');
        $this->assertDatabaseHas('fee_structures', ['id' => $structure->id]);

        $unused = $this->makeStructure($this->main, ['fee_type' => 'exam', 'name' => 'Exam Fee', 'frequency' => 'term', 'amount' => 500]);
        $this->asAdmin()->delete("/fees/structure/{$unused->id}")->assertSessionHas('success');
        $this->assertDatabaseMissing('fee_structures', ['id' => $unused->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_structure_deleted']);

        // List props + status filter.
        $response = $this->asAdmin()->get('/fees/structure?status=active');
        $response->assertOk();
        $rows = $this->props($response, 'rows')['data'];
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['allocation_count']);
        $this->assertSame('Class 1', $rows[0]['class_label']);
        $this->assertTrue($this->props($response, 'can')['manage']);
    }

    // ---- Allocation ----

    public function test_allocation_individual_percentage_and_bulk_modes(): void
    {
        $tuition = $this->makeStructure($this->main);
        $s1 = $this->makeStudent($this->main);
        $s2 = $this->makeStudent($this->main);
        $s3 = $this->makeStudent($this->main, ['section' => 'B']);

        // Individual with frontend enum 'percentage'.
        $this->asAdmin()->post('/fees/allocation', [
            'mode' => 'individual', 'student_id' => $s1->id,
            'structure_ids' => [$tuition->id],
            'discount_type' => 'percentage', 'discount_value' => 10,
            'late_fee_amount' => 200, 'late_fee_grace_days' => 5, 'is_active' => true,
        ])->assertSessionHas('success');

        $allocation = StudentFeeAllocation::withoutBranchScope()->where('student_id', $s1->id)->firstOrFail();
        $this->assertSame('percent', $allocation->discount_type); // stored canonically

        // Serialized back as 'percentage', preview server-computed.
        $response = $this->asAdmin()->get('/fees/allocation?allocation_status=allocated');
        $rows = $this->props($response, 'rows')['data'];
        $this->assertCount(1, $rows);
        $this->assertSame('percentage', $rows[0]['allocation']['discount_type']);
        $this->assertSame(3500, $rows[0]['allocation']['monthly_total']);
        $this->assertSame(350, $rows[0]['allocation']['discount_preview']);
        $this->assertSame(3150, $rows[0]['allocation']['total_preview']);
        $summary = $this->props($response, 'summary');
        $this->assertSame(['allocated' => 1, 'unallocated' => 2, 'total_students' => 3], $summary);

        // Bulk via selected student_ids, fixed discount capped at gross.
        $this->asAdmin()->post('/fees/allocation', [
            'mode' => 'selected', 'student_ids' => [$s2->id, $s3->id],
            'structure_ids' => [$tuition->id],
            'discount_type' => 'fixed', 'discount_value' => 500,
            'late_fee_amount' => 200, 'late_fee_grace_days' => 5, 'is_active' => true,
        ])->assertSessionHas('success');
        $this->assertSame(3, StudentFeeAllocation::withoutBranchScope()->count());

        // Bulk by class upserts (no duplicates).
        $this->asAdmin()->post('/fees/allocation', [
            'mode' => 'bulk', 'class' => '1', 'section' => 'A',
            'structure_ids' => [$tuition->id],
            'discount_type' => 'none', 'discount_value' => 0,
            'late_fee_amount' => 300, 'late_fee_grace_days' => 3, 'is_active' => true,
        ])->assertSessionHas('success');
        $this->assertSame(3, StudentFeeAllocation::withoutBranchScope()->count());
        $this->assertSame(300, StudentFeeAllocation::withoutBranchScope()
            ->where('student_id', $s1->id)->value('late_fee_amount'));

        // Update + deactivate.
        $allocId = $allocation->id;
        $this->asAdmin()->put("/fees/allocation/{$allocId}", [
            'structure_ids' => [$tuition->id],
            'discount_type' => 'percent', 'discount_value' => 20,
            'late_fee_amount' => 200, 'late_fee_grace_days' => 5, 'is_active' => true,
        ])->assertSessionHas('success');
        $this->assertSame(20, $allocation->fresh()->discount_value);

        $this->asAdmin()->delete("/fees/allocation/{$allocId}")->assertSessionHas('success');
        $this->assertFalse((bool) $allocation->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_allocation_deactivated']);
    }

    public function test_allocation_rejects_wrong_class_structure_and_cross_branch_student(): void
    {
        $class5 = $this->makeStructure($this->main, ['class' => '5']);
        $student = $this->makeStudent($this->main); // class 1

        $this->asAdmin()->post('/fees/allocation', [
            'mode' => 'individual', 'student_id' => $student->id,
            'structure_ids' => [$class5->id],
            'discount_type' => 'none', 'discount_value' => 0,
            'late_fee_amount' => 200, 'late_fee_grace_days' => 5, 'is_active' => true,
        ])->assertSessionHasErrors('structure_ids');

        $subStudent = $this->makeStudent($this->sub);
        $tuition = $this->makeStructure($this->main, ['fee_type' => 'exam', 'frequency' => 'term']);
        $this->asAdmin()->post('/fees/allocation', [
            'mode' => 'individual', 'student_id' => $subStudent->id,
            'structure_ids' => [$tuition->id],
            'discount_type' => 'none', 'discount_value' => 0,
            'late_fee_amount' => 200, 'late_fee_grace_days' => 5, 'is_active' => true,
        ])->assertNotFound();
    }

    // ---- Generation ----

    public function test_generation_preview_creates_drafts_with_items_and_skips_duplicates(): void
    {
        $tuition = $this->makeStructure($this->main);
        $annual = $this->makeStructure($this->main, [
            'class' => 'ALL', 'fee_type' => 'annual', 'name' => 'Annual Fee',
            'amount' => 2000, 'frequency' => 'annual',
        ]);
        $s1 = $this->makeStudent($this->main);
        $s2 = $this->makeStudent($this->main);
        $this->makeStudent($this->main); // no allocation
        $this->allocate($s1, [$tuition->id, $annual->id], ['discount_type' => 'fixed', 'discount_value' => 500]);
        $this->allocate($s2, [$annual->id]); // no monthly structure -> ineligible

        $nextMonth = now()->addMonth()->format('Y-m');
        $response = $this->asAdmin()->get("/fees/generation?month={$nextMonth}");
        $response->assertOk();
        $preview = $this->props($response, 'preview');
        $this->assertSame(1, $preview['eligible_count']);
        $this->assertSame(2, $preview['no_allocation_count']);
        $this->assertSame(3500, $preview['total_amount']); // annual excluded
        $this->assertSame(500, $preview['total_discount']);
        $this->assertSame(3000, $preview['total_due']);

        $this->asAdmin()->post('/fees/generation', ['month' => $nextMonth])
            ->assertSessionHas('success', 'Generated 1 draft voucher(s); skipped 0 existing; 2 without allocation.');

        $voucher = FeeVoucher::withoutBranchScope()->firstOrFail();
        $this->assertSame('draft', $voucher->lifecycle_status);
        $this->assertNull($voucher->posted_at);
        $this->assertSame(3000, $voucher->total_due);
        $this->assertMatchesRegularExpression('/^VCH-MAIN-\d{6}-\d{4}$/', $voucher->voucher_no);
        $this->assertSame(1, $voucher->items()->count());
        $this->assertSame('Monthly Tuition', $voucher->items()->first()->head_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_vouchers_generated']);

        // Second run: duplicate-safe, nothing regenerated.
        $this->asAdmin()->post('/fees/generation', ['month' => $nextMonth])
            ->assertSessionHas('success', 'Generated 0 draft voucher(s); skipped 1 existing; 2 without allocation.');
        $this->assertSame(1, FeeVoucher::withoutBranchScope()->count());
    }

    public function test_generation_for_past_month_assesses_late_fee(): void
    {
        $tuition = $this->makeStructure($this->main);
        $student = $this->makeStudent($this->main);
        $this->allocate($student, [$tuition->id]);

        $pastMonth = now()->subMonths(2)->format('Y-m');
        $this->asAdmin()->post('/fees/generation', ['month' => $pastMonth])->assertSessionHas('success');

        $voucher = FeeVoucher::withoutBranchScope()->firstOrFail();
        $this->assertSame(200, $voucher->late_fee);
        $this->assertSame(3700, $voucher->total_due);
    }

    // ---- Posting lifecycle + dashboard exclusion ----

    public function test_posting_locks_and_dashboard_excludes_draft_and_cancelled(): void
    {
        $student = $this->makeStudent($this->main);
        $draft = $this->makeVoucher($student, ['lifecycle_status' => 'draft', 'posted_at' => null]);
        $other = $this->makeStudent($this->main);
        $cancelled = $this->makeVoucher($other, [
            'lifecycle_status' => 'cancelled', 'cancel_reason' => 'Wrong class',
            'cancelled_at' => now(),
        ]);

        // Dashboard ignores draft + cancelled.
        $summary = $this->props($this->asAdmin()->get('/dashboard'), 'summary');
        $this->assertSame(0, $summary['fees']['total_due']);
        $this->assertSame(0, $summary['fees']['voucher_total']);

        // Draft due-date edit + delete rules.
        $this->asAdmin()->put("/fees/posting/{$draft->id}", ['due_date' => now()->addDays(9)->toDateString()])
            ->assertSessionHas('success');

        // Post it -> dashboard counts it.
        $this->asAdmin()->post("/fees/posting/{$draft->id}/post")->assertSessionHas('success');
        $this->assertSame('posted', $draft->fresh()->lifecycle_status);
        $this->assertNotNull($draft->fresh()->posted_at);
        $summary = $this->props($this->asAdmin()->get('/dashboard'), 'summary');
        $this->assertSame(3500, $summary['fees']['total_due']);
        $this->assertSame(3500, $summary['fees']['pending']);

        // Posted cannot edit/delete/re-post.
        $this->asAdmin()->put("/fees/posting/{$draft->id}", ['due_date' => now()->toDateString()])
            ->assertSessionHasErrors('voucher');
        $this->asAdmin()->delete("/fees/posting/{$draft->id}")->assertSessionHasErrors('voucher');
        $this->asAdmin()->post("/fees/posting/{$draft->id}/post")->assertSessionHasErrors('voucher');

        // Cancel requires reason; reason stored + shown.
        $this->asAdmin()->post("/fees/posting/{$draft->id}/cancel", [])->assertSessionHasErrors('reason');
        $this->asAdmin()->post("/fees/posting/{$draft->id}/cancel", ['reason' => 'Student left'])
            ->assertSessionHas('success');
        $this->assertSame('Student left', $draft->fresh()->cancel_reason);
        $show = $this->props($this->asAdmin()->get("/fees/vouchers/{$draft->id}"), 'voucher');
        $this->assertSame('cancelled', $show['lifecycle_status']);
        $this->assertSame('Student left', $show['cancel_reason']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_voucher_cancelled']);

        // Dashboard back to zero; bulk post only drafts.
        $summary = $this->props($this->asAdmin()->get('/dashboard'), 'summary');
        $this->assertSame(0, $summary['fees']['total_due']);
        $d1 = $this->makeVoucher($student, ['month' => now()->addMonth()->format('Y-m'), 'lifecycle_status' => 'draft', 'posted_at' => null]);
        $this->asAdmin()->post('/fees/posting/bulk', ['ids' => [$d1->id, $cancelled->id]])
            ->assertSessionHas('success', '1 voucher(s) posted.');
        $this->assertSame('posted', $d1->fresh()->lifecycle_status);
        $this->assertSame('cancelled', $cancelled->fresh()->lifecycle_status);
    }

    public function test_posted_voucher_with_payment_cannot_be_cancelled(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $voucher->id, 'amount' => 1000, 'method' => 'cash',
        ])->assertRedirect();

        $this->asAdmin()->post("/fees/posting/{$voucher->id}/cancel", ['reason' => 'Mistake'])
            ->assertSessionHasErrors('voucher');
        $this->assertSame('posted', $voucher->fresh()->lifecycle_status);
    }

    // ---- Collection ----

    public function test_collection_partial_overpayment_receipt_and_payment_cancel(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        // Overpayment rejected.
        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $voucher->id, 'amount' => 4000, 'method' => 'cash',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, FeePayment::withoutBranchScope()->count());

        // Partial payment -> receipt redirect, balance updated.
        $response = $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $voucher->id, 'amount' => 1500, 'method' => 'bank',
            'paid_at' => now()->toDateString(), 'branch_id' => $this->sub->id, // ignored
        ]);
        $payment = FeePayment::withoutBranchScope()->firstOrFail();
        $response->assertRedirect("/fees/collection/receipt/{$payment->id}");
        $this->assertMatchesRegularExpression('/^RCP-MAIN-\d{4}$/', $payment->receipt_no);
        $this->assertSame($this->main->id, $payment->branch_id);
        $this->assertSame(1500, $voucher->fresh()->paid_amount);
        $this->assertSame('partial', $voucher->fresh()->status);
        $this->assertSame(2000, $voucher->fresh()->remaining);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_collected']);

        // Receipt page props.
        $receipt = $this->props($this->asAdmin()->get("/fees/collection/receipt/{$payment->id}?paper=thermal"));
        $this->assertSame(2000, $receipt['balance_after']);
        $this->assertSame('thermal', $receipt['print']['paper']);
        $this->assertSame($payment->receipt_no, $receipt['payment']['receipt_no']);

        // Collection page summary + selected student.
        $page = $this->props($this->asAdmin()->get("/fees/collection?student={$student->id}"));
        $this->assertSame(1500, $page['summary']['today_collected']);
        $this->assertSame(3500, $page['summary']['month_due']);
        $this->assertSame(2000, $page['summary']['month_pending']);
        $this->assertCount(1, $page['vouchers']);
        $this->assertTrue($page['vouchers'][0]['outstanding']);

        // Dashboard identities after collection.
        $fees = $this->props($this->asAdmin()->get('/dashboard'), 'summary')['fees'];
        $this->assertSame(1500, $fees['collected']);
        $this->assertSame(2000, $fees['pending']);
        $this->assertSame($fees['collected'] + $fees['pending'], $fees['total_due']);

        // Payment cancel (reason required) restores balance; history retains it.
        $this->asAdmin()->post("/fees/collection/payments/{$payment->id}/cancel", [])
            ->assertSessionHasErrors('reason');
        $this->asAdmin()->post("/fees/collection/payments/{$payment->id}/cancel", ['reason' => 'Wrong amount'])
            ->assertSessionHas('success');
        $this->assertSame('cancelled', $payment->fresh()->status);
        $this->assertSame('Wrong amount', $payment->fresh()->cancel_reason);
        $this->assertSame(0, $voucher->fresh()->paid_amount);
        $this->assertSame('unpaid', $voucher->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_payment_cancelled']);

        $page = $this->props($this->asAdmin()->get("/fees/collection?student={$student->id}"));
        $this->assertSame(0, $page['summary']['today_collected']); // cancelled never counts
        $this->assertCount(1, $page['payments']);
        $this->assertSame('cancelled', $page['payments'][0]['status']);
        $this->assertSame('Wrong amount', $page['payments'][0]['cancel_reason']);
    }

    public function test_collection_rejects_draft_voucher_and_assesses_late_fee_once(): void
    {
        $student = $this->makeStudent($this->main);
        $draft = $this->makeVoucher($student, ['lifecycle_status' => 'draft', 'posted_at' => null]);
        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $draft->id, 'amount' => 100, 'method' => 'cash',
        ])->assertSessionHasErrors('fee_voucher_id');

        // Overdue posted voucher: late fee assessed on first collection only.
        $tuition = $this->makeStructure($this->main);
        $allocation = $this->allocate($student, [$tuition->id]);
        $overdue = $this->makeVoucher($student, [
            'month' => now()->subMonth()->format('Y-m'),
            'student_fee_allocation_id' => $allocation->id,
            'due_date' => now()->subDays(20)->toDateString(),
        ]);

        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $overdue->id, 'amount' => 1000, 'method' => 'card',
        ])->assertRedirect();
        $this->assertSame(200, $overdue->fresh()->late_fee);
        $this->assertSame(3700, $overdue->fresh()->total_due);
        $this->assertSame(2700, $overdue->fresh()->remaining);
        $this->assertDatabaseHas('audit_logs', ['action' => 'fee_late_fee_assessed']);

        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $overdue->id, 'amount' => 2700, 'method' => 'cash',
        ])->assertRedirect();
        $this->assertSame(200, $overdue->fresh()->late_fee); // not assessed twice
        $this->assertSame('paid', $overdue->fresh()->status);
    }

    // ---- Printing ----

    public function test_printing_single_and_bulk_excludes_cancelled_unless_requested(): void
    {
        $student = $this->makeStudent($this->main);
        $posted = $this->makeVoucher($student);
        $other = $this->makeStudent($this->main);
        $cancelled = $this->makeVoucher($other, ['lifecycle_status' => 'cancelled', 'cancel_reason' => 'X', 'cancelled_at' => now()]);

        $single = $this->props($this->asAdmin()->get(
            "/fees/printing/voucher/{$posted->id}?paper=a4&copies=school,student"
        ));
        $this->assertCount(1, $single['vouchers']);
        $this->assertSame(['School Copy', 'Student Copy'], $single['print']['copies']);
        $this->assertFalse($single['print']['bulk']);
        // Legacy voucher without items synthesises one head.
        $this->assertSame('Tuition Fee', $single['vouchers'][0]['items'][0]['head_name']);
        $this->assertSame(3500, $single['vouchers'][0]['items'][0]['amount']);
        $this->assertSame('MAIN', $single['branch']['code']);

        $bulk = $this->props($this->asAdmin()->get('/fees/printing/bulk?month='.now()->format('Y-m')));
        $this->assertTrue($bulk['print']['bulk']);
        $this->assertCount(1, $bulk['vouchers']); // cancelled excluded

        $bulkCancelled = $this->props($this->asAdmin()->get('/fees/printing/bulk?lifecycle_status=cancelled'));
        $this->assertCount(1, $bulkCancelled['vouchers']);
        $this->assertSame($cancelled->id, $bulkCancelled['vouchers'][0]['id']);
    }

    // ---- Branch isolation ----

    public function test_branch_isolation_on_fee_records(): void
    {
        $subStudent = $this->makeStudent($this->sub);
        $subVoucher = $this->makeVoucher($subStudent);
        $subStructure = $this->makeStructure($this->sub);

        // Main-branch admin session: sub records 404 everywhere.
        $this->asAdmin()->get("/fees/vouchers/{$subVoucher->id}")->assertNotFound();
        $this->asAdmin()->get("/fees/printing/voucher/{$subVoucher->id}")->assertNotFound();
        $this->asAdmin()->post("/fees/posting/{$subVoucher->id}/post")->assertNotFound();
        $this->asAdmin()->put("/fees/structure/{$subStructure->id}", [
            'name' => 'X', 'fee_type' => 'tuition', 'class' => '1', 'amount' => 1,
            'frequency' => 'monthly', 'session' => '2026-27', 'is_active' => true,
        ])->assertNotFound();
        $this->asAdmin()->post('/fees/collection', [
            'fee_voucher_id' => $subVoucher->id, 'amount' => 100, 'method' => 'cash',
        ])->assertNotFound();
        $this->asAdmin()->get("/fees/collection?student={$subStudent->id}")->assertNotFound();

        // Lists only show current-branch rows.
        $this->makeStructure($this->main, ['fee_type' => 'exam', 'frequency' => 'term']);
        $rows = $this->props($this->asAdmin()->get('/fees/structure'), 'rows')['data'];
        $this->assertCount(1, $rows);
    }

    // ---- Role security ----

    public function test_teacher_gets_403_and_no_finance_data_anywhere(): void
    {
        $student = $this->makeStudent($this->main, ['name' => 'Zara Fee']);
        $voucher = $this->makeVoucher($student, ['voucher_no' => 'VCH-MAIN-202612-0001']);
        FeePayment::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'fee_voucher_id' => $voucher->id,
            'student_id' => $student->id, 'receipt_no' => 'RCP-MAIN-0001',
            'amount' => 3500, 'method' => 'cash', 'paid_at' => now(), 'status' => 'active',
        ]);
        $voucher->update(['paid_amount' => 3500, 'status' => 'paid']);

        foreach (['/fees/structure', '/fees/allocation', '/fees/generation', '/fees/printing',
            '/fees/posting', '/fees/collection', "/fees/vouchers/{$voucher->id}",
            "/fees/printing/voucher/{$voucher->id}"] as $url) {
            $this->actingAs($this->teacher)->get($url)->assertForbidden();
        }
        $this->actingAs($this->teacher)->post('/fees/structure', [])->assertForbidden();
        $this->actingAs($this->teacher)->post('/fees/collection', [])->assertForbidden();
        $this->actingAs($this->teacher)->post('/fees/generation', [])->assertForbidden();

        // Search: no voucher/receipt groups for teacher.
        $search = $this->actingAs($this->teacher)->getJson('/search?q=VCH-MAIN')->assertOk()->json();
        $this->assertSame([], $search['vouchers']);
        $search = $this->actingAs($this->teacher)->getJson('/search?q=RCP-MAIN')->assertOk()->json();
        $this->assertSame([], $search['receipts']);

        // Student profile: fee_summary null, can.view_fees false.
        $profile = $this->props($this->actingAs($this->teacher)
            ->get("/students/admission/students/{$student->id}"));
        $this->assertNull($profile['fee_summary']);
        $this->assertFalse($profile['can']['view_fees']);

        // Dashboard: finance numbers null.
        $summary = $this->props($this->actingAs($this->teacher)->get('/dashboard'), 'summary');
        $this->assertNull($summary['fees']['collected']);
        $this->assertNull($summary['fees']['total_due']);
    }

    public function test_accountant_can_manage_principal_can_only_view(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        // Principal: view yes, manage no.
        $this->actingAs($this->principal)->get('/fees/structure')->assertOk();
        $this->actingAs($this->principal)->get('/fees/collection')->assertOk();
        $this->actingAs($this->principal)->post('/fees/structure', [
            'name' => 'X', 'fee_type' => 'exam', 'class' => '1', 'amount' => 500,
            'frequency' => 'term', 'session' => '2026-27', 'is_active' => true,
        ])->assertForbidden();
        $this->actingAs($this->principal)->post('/fees/collection', [
            'fee_voucher_id' => $voucher->id, 'amount' => 100, 'method' => 'cash',
        ])->assertForbidden();

        // Profile for principal shows posted totals + payment status fields.
        $profile = $this->props($this->actingAs($this->principal)
            ->get("/students/admission/students/{$student->id}"));
        $this->assertTrue($profile['can']['view_fees']);
        $this->assertSame(3500, $profile['fee_summary']['total_due']);

        // Accountant: full manage.
        $this->actingAs($this->accountant)->post('/fees/structure', [
            'name' => 'Exam Fee', 'fee_type' => 'exam', 'class' => '1', 'amount' => 500,
            'frequency' => 'term', 'session' => '2026-27', 'is_active' => true,
        ])->assertSessionHas('success');
        $this->actingAs($this->accountant)->post('/fees/collection', [
            'fee_voucher_id' => $voucher->id, 'amount' => 3500, 'method' => 'cash',
        ])->assertRedirect();
        $this->assertSame('paid', $voucher->fresh()->status);
    }

    // ---- Class teacher picker ----

    public function test_sections_options_staff_and_cross_branch_teacher_blocked(): void
    {
        $mainStaff = StaffMember::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_code' => 'STF-MAIN-001', 'name' => 'Main Teacher',
            'gender' => 'female', 'designation' => 'Teacher', 'department' => 'teaching',
            'joining_date' => now()->subYear()->toDateString(), 'employment_type' => 'full_time',
            'status' => 'active',
        ]);
        $subStaff = StaffMember::withoutBranchScope()->create([
            'branch_id' => $this->sub->id, 'staff_code' => 'STF-SUB-001', 'name' => 'Sub Teacher',
            'gender' => 'male', 'designation' => 'Teacher', 'department' => 'teaching',
            'joining_date' => now()->subYear()->toDateString(), 'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        $options = $this->props($this->asAdmin()->get('/classes/sections'), 'options');
        $this->assertArrayHasKey('staff', $options);
        $this->assertCount(1, $options['staff']);
        $this->assertSame($mainStaff->id, $options['staff'][0]['id']);
        $this->assertSame('STF-MAIN-001', $options['staff'][0]['staff_code']);
        $this->assertArrayHasKey('class_teacher_class', $options['staff'][0]);

        // Cross-branch staff cannot be assigned as class teacher.
        $section = ClassSection::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('class', '1')->where('section', 'A')->firstOrFail();
        $this->asAdmin()->put("/classes/sections/{$section->id}", [
            'class_teacher_staff_id' => $subStaff->id,
        ])->assertNotFound();
        $this->assertNull($subStaff->fresh()->class_teacher_class);

        $this->asAdmin()->put("/classes/sections/{$section->id}", [
            'class_teacher_staff_id' => $mainStaff->id,
        ])->assertSessionHas('success');
        $this->assertSame('1', $mainStaff->fresh()->class_teacher_class);
    }

    // ---- Seeder ----

    public function test_fee_module_seeder_is_idempotent_and_preserves_current_month(): void
    {
        $tuition = $this->makeStructure($this->main);
        $students = collect(range(1, 8))->map(fn () => $this->makeStudent($this->main));
        // One current-month voucher with the 500 discount, posted.
        $current = $this->makeVoucher($students[0], ['discount' => 500, 'total_due' => 3000]);

        $this->seed(FeeModuleSeeder::class);

        $allocationsAfterFirst = StudentFeeAllocation::withoutBranchScope()->count();
        $draftsAfterFirst = FeeVoucher::withoutBranchScope()
            ->where('month', now()->addMonth()->format('Y-m'))->where('lifecycle_status', 'draft')->count();
        $itemsAfterFirst = \App\Models\FeeVoucherItem::withoutBranchScope()->count();

        $this->assertSame(8, $allocationsAfterFirst);
        $this->assertSame(6, $draftsAfterFirst);
        // Exam per class (1 and 5) + annual ALL created.
        $this->assertSame(2, FeeStructure::withoutBranchScope()->where('fee_type', 'exam')->where('branch_id', $this->main->id)->count());
        $this->assertSame(1, FeeStructure::withoutBranchScope()
            ->where('fee_type', 'annual')->where('branch_id', $this->main->id)->count());
        // Discount student got fixed 500 allocation.
        $alloc = StudentFeeAllocation::withoutBranchScope()->where('student_id', $students[0]->id)->firstOrFail();
        $this->assertSame('fixed', $alloc->discount_type);
        $this->assertSame(500, $alloc->discount_value);
        // Legacy voucher items backfilled; current month untouched.
        $this->assertSame(1, $current->items()->count());
        $this->assertSame('posted', $current->fresh()->lifecycle_status);
        $this->assertSame(3000, $current->fresh()->total_due);

        // Rerun: nothing duplicates, existing allocation not overwritten.
        $alloc->update(['discount_value' => 700]);
        $this->seed(FeeModuleSeeder::class);
        $this->assertSame($allocationsAfterFirst, StudentFeeAllocation::withoutBranchScope()->count());
        $this->assertSame($draftsAfterFirst, FeeVoucher::withoutBranchScope()
            ->where('month', now()->addMonth()->format('Y-m'))->where('lifecycle_status', 'draft')->count());
        $this->assertSame($itemsAfterFirst, \App\Models\FeeVoucherItem::withoutBranchScope()->count());
        $this->assertSame(700, $alloc->fresh()->discount_value);
    }
}
