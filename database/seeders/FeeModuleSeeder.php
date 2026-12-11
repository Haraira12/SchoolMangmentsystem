<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeeStructure;
use App\Models\FeeVoucher;
use App\Models\FeeVoucherItem;
use App\Models\Student;
use App\Models\StudentFeeAllocation;
use App\Services\FeeService;
use App\Services\NumberGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Step 6 — Fees demo data. Idempotent and additive only:
 *  - exam structure per class (Rs 500, term) + annual ALL (Rs 2000)
 *    created only when missing;
 *  - allocations for admitted students (with a class) on their class
 *    tuition structure — existing allocations are never overwritten
 *    (firstOrCreate + syncWithoutDetaching), discount fixed 500 only
 *    where the current-month voucher already carries that discount;
 *  - voucher items backfilled for legacy vouchers without items;
 *  - next-month DRAFT vouchers for the first 6 Main Class 1-A
 *    allocated students (or first 6 allocated Main students) when not
 *    already present. Current-month posted vouchers/totals untouched.
 *
 * Safe to rerun any number of times.
 */
class FeeModuleSeeder extends Seeder
{
    public function run(): void
    {
        $fees = app(FeeService::class);
        $currentMonth = now()->format('Y-m');
        $nextMonth = now()->addMonth()->format('Y-m');

        foreach (Branch::orderBy('id')->get() as $branch) {
            $session = $branch->session ?: config('school.session');
            $this->seedBranch($branch, $session, $currentMonth, $fees);
        }

        $this->seedNextMonthDrafts($nextMonth, $fees);
    }

    private function seedBranch(Branch $branch, string $session, string $currentMonth, FeeService $fees): void
    {
        DB::transaction(function () use ($branch, $session, $currentMonth) {
            // Classes in this branch: from class_sections, falling back
            // to the classes students/structures already use.
            $classes = ClassSection::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->distinct()->pluck('class')->all();
            if ($classes === []) {
                $classes = FeeStructure::withoutBranchScope()
                    ->where('branch_id', $branch->id)
                    ->where('class', '!=', 'ALL')
                    ->distinct()->pluck('class')->all();
            }

            foreach ($classes as $class) {
                FeeStructure::withoutBranchScope()->firstOrCreate(
                    ['branch_id' => $branch->id, 'class' => (string) $class, 'fee_type' => 'exam', 'session' => $session],
                    ['name' => 'Exam Fee', 'amount' => 500, 'frequency' => 'term', 'is_active' => true],
                );
            }
            FeeStructure::withoutBranchScope()->firstOrCreate(
                ['branch_id' => $branch->id, 'class' => 'ALL', 'fee_type' => 'annual', 'session' => $session],
                ['name' => 'Annual Fee', 'amount' => 2000, 'frequency' => 'annual', 'is_active' => true],
            );

            // Allocations: admitted students with a class, on the active
            // tuition structure for their class.
            $tuitionByClass = FeeStructure::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->where('fee_type', 'tuition')
                ->where('session', $session)
                ->where('is_active', true)
                ->get()
                ->keyBy(fn ($s) => (string) $s->class);

            $discountStudentIds = FeeVoucher::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->where('month', $currentMonth)
                ->where('discount', 500)
                ->pluck('student_id')
                ->flip();

            $students = Student::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->where('status', 'admitted')
                ->whereNotNull('class')
                ->orderBy('id')
                ->get();

            foreach ($students as $student) {
                $tuition = $tuitionByClass->get((string) $student->class);
                if (! $tuition) {
                    continue;
                }
                $hasDiscount = $discountStudentIds->has($student->id);
                $allocation = StudentFeeAllocation::withoutBranchScope()->firstOrCreate(
                    ['branch_id' => $branch->id, 'student_id' => $student->id, 'session' => $session],
                    [
                        'discount_type' => $hasDiscount ? 'fixed' : 'none',
                        'discount_value' => $hasDiscount ? 500 : 0,
                        'late_fee_amount' => (int) config('school.fees.late_fee_amount', 200),
                        'late_fee_grace_days' => (int) config('school.fees.late_fee_grace_days', 5),
                        'is_active' => true,
                    ],
                );
                // Never overwrite an existing plan: only add tuition if absent.
                $allocation->structures()->syncWithoutDetaching([$tuition->id]);
            }

            // Backfill items for legacy vouchers without any, linking the
            // class tuition structure where it can be identified.
            $studentClasses = Student::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->pluck('class', 'id');
            FeeVoucher::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->whereDoesntHave('items')
                ->chunkById(200, function ($vouchers) use ($branch, $studentClasses, $tuitionByClass) {
                    foreach ($vouchers as $voucher) {
                        $class = $studentClasses->get($voucher->student_id);
                        FeeVoucherItem::withoutBranchScope()->create([
                            'branch_id' => $branch->id,
                            'fee_voucher_id' => $voucher->id,
                            'fee_structure_id' => $class ? $tuitionByClass->get((string) $class)?->id : null,
                            'head_name' => 'Tuition Fee',
                            'fee_type' => 'tuition',
                            'frequency' => 'monthly',
                            'amount' => (int) $voucher->fee_amount,
                        ]);
                    }
                });

            // Link previously backfilled tuition items that have no structure.
            FeeVoucherItem::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->whereNull('fee_structure_id')
                ->where('fee_type', 'tuition')
                ->with('voucher:id,student_id')
                ->chunkById(200, function ($items) use ($studentClasses, $tuitionByClass) {
                    foreach ($items as $item) {
                        $class = $studentClasses->get($item->voucher?->student_id);
                        $structureId = $class ? $tuitionByClass->get((string) $class)?->id : null;
                        if ($structureId) {
                            $item->update(['fee_structure_id' => $structureId]);
                        }
                    }
                });
        });
    }

    private function seedNextMonthDrafts(string $nextMonth, FeeService $fees): void
    {
        $main = Branch::where('code', 'MAIN')->first();
        if (! $main) {
            return;
        }
        $session = $main->session ?: config('school.session');

        $allocations = StudentFeeAllocation::withoutBranchScope()
            ->where('branch_id', $main->id)
            ->where('session', $session)
            ->where('is_active', true)
            ->with(['structures', 'student'])
            ->whereHas('student', fn ($q) => $q->where('status', 'admitted')
                ->where('class', '1')->where('section', 'A'))
            ->orderBy('student_id')
            ->limit(6)
            ->get();

        if ($allocations->count() < 6) {
            $allocations = StudentFeeAllocation::withoutBranchScope()
                ->where('branch_id', $main->id)
                ->where('session', $session)
                ->where('is_active', true)
                ->with(['structures', 'student'])
                ->whereHas('student', fn ($q) => $q->where('status', 'admitted'))
                ->orderBy('student_id')
                ->limit(6)
                ->get();
        }

        DB::transaction(function () use ($main, $nextMonth, $allocations, $fees) {
            $sequence = null;
            foreach ($allocations as $allocation) {
                $student = $allocation->student;
                if (! $student) {
                    continue;
                }
                $exists = FeeVoucher::withoutBranchScope()
                    ->where('branch_id', $main->id)
                    ->where('student_id', $student->id)
                    ->where('month', $nextMonth)
                    ->exists();
                if ($exists) {
                    continue;
                }

                $amounts = $fees->monthlyAmounts($allocation, $nextMonth);
                if ($amounts['items']->isEmpty()) {
                    continue;
                }

                $sequence ??= NumberGenerator::voucherSequenceStart($main->id, $nextMonth);
                $voucher = FeeVoucher::withoutBranchScope()->create([
                    'branch_id' => $main->id,
                    'student_id' => $student->id,
                    'student_fee_allocation_id' => $allocation->id,
                    'voucher_no' => NumberGenerator::formatVoucherNo($main->id, $nextMonth, $sequence++),
                    'month' => $nextMonth,
                    'fee_amount' => $amounts['fee_amount'],
                    'discount' => $amounts['discount'],
                    'late_fee' => 0,
                    'total_due' => max(0, $amounts['fee_amount'] - $amounts['discount']),
                    'paid_amount' => 0,
                    'status' => 'unpaid',
                    'lifecycle_status' => 'draft',
                    'due_date' => $fees->dueDateFor($nextMonth)->toDateString(),
                    'posted_at' => null,
                ]);

                foreach ($amounts['items'] as $structure) {
                    FeeVoucherItem::withoutBranchScope()->create([
                        'branch_id' => $main->id,
                        'fee_voucher_id' => $voucher->id,
                        'fee_structure_id' => $structure->id,
                        'head_name' => $structure->display_name,
                        'fee_type' => $structure->fee_type,
                        'frequency' => $structure->frequency,
                        'amount' => (int) $structure->amount,
                    ]);
                }
            }
        });
    }
}
