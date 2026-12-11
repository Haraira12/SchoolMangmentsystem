<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeVoucher;
use App\Models\FollowUp;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Realistic demo data for the Dashboard milestone (deterministic — the
 * same seed always produces the same numbers, so screenshots and tests
 * agree). Nothing here is shown as a hardcoded dashboard number: every
 * card, graph and table is computed from these rows.
 */
class DemoDataSeeder extends Seeder
{
    private array $maleNames = ['Ahmed', 'Hassan', 'Ali', 'Bilal', 'Usman', 'Hamza', 'Umar', 'Zain', 'Abdullah', 'Mustafa', 'Ibrahim', 'Danish', 'Fahad', 'Saad', 'Talha', 'Ayaan', 'Rayyan', 'Arham', 'Huzaifa', 'Moosa'];
    private array $femaleNames = ['Fatima', 'Ayesha', 'Maryam', 'Zainab', 'Hira', 'Mahnoor', 'Amna', 'Sana', 'Iqra', 'Noor', 'Hafsa', 'Amina', 'Laiba', 'Eman', 'Zara', 'Anaya', 'Wania', 'Malaika', 'Areeba', 'Dua'];
    private array $lastNames = ['Raza', 'Khan', 'Ali', 'Ahmed', 'Malik', 'Hussain', 'Shah', 'Butt', 'Chaudhry', 'Mirza', 'Qureshi', 'Siddiqui', 'Baig', 'Rana', 'Sheikh', 'Awan', 'Gill', 'Bajwa', 'Iqbal', 'Nawaz'];

    public function run(): void
    {
        mt_srand(20261211);

        $branches = Branch::orderBy('id')->get();
        foreach ($branches as $branch) {
            $isMain = $branch->code === 'MAIN';
            $this->seedBranch($branch, $isMain ? 120 : 60, $isMain ? [32, 9, 7] : [16, 5, 3]);
        }
    }

    private function seedBranch(Branch $branch, int $studentCount, array $staffSplit): void
    {
        $today = now();
        $session = '2026-27';

        // Fee structures: tuition grows with class.
        foreach (range(1, 8) as $class) {
            FeeStructure::firstOrCreate(
                ['branch_id' => $branch->id, 'class' => (string) $class, 'fee_type' => 'tuition', 'session' => $session],
                ['amount' => 3000 + $class * 500, 'is_active' => true],
            );
        }
        FeeStructure::firstOrCreate(
            ['branch_id' => $branch->id, 'class' => 'ALL', 'fee_type' => 'admission', 'session' => $session],
            ['amount' => 5000, 'is_active' => true],
        );

        // ---- Students ----
        $rollCounters = [];
        $admissionSeq = 1;
        $students = [];
        for ($i = 0; $i < $studentCount; $i++) {
            $class = (string) mt_rand(1, 8);
            $section = mt_rand(0, 1) ? 'A' : 'B';
            $key = $class.'-'.$section;
            $rollCounters[$key] = ($rollCounters[$key] ?? 0) + 1;
            $gender = mt_rand(1, 100) <= 55 ? 'male' : 'female';
            $first = $gender === 'male'
                ? $this->maleNames[array_rand($this->maleNames)]
                : $this->femaleNames[array_rand($this->femaleNames)];
            $last = $this->lastNames[array_rand($this->lastNames)];

            $students[] = Student::create([
                'branch_id' => $branch->id,
                'admission_no' => 'ADM-2026-'.str_pad($admissionSeq++, 4, '0', STR_PAD_LEFT),
                'roll_no' => str_pad($rollCounters[$key], 2, '0', STR_PAD_LEFT),
                'name' => $first.' '.$last,
                'gender' => $gender,
                'date_of_birth' => $today->copy()->subYears(mt_rand(6, 14))->subDays(mt_rand(0, 300))->toDateString(),
                'class' => $class,
                'section' => $section,
                'guardian_name' => ($gender === 'male' ? 'Muhammad ' : '').$last,
                'guardian_phone' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                'address' => 'Lahore',
                'status' => 'admitted',
                'admission_date' => $today->copy()->subMonths(mt_rand(1, 11))->toDateString(),
            ]);
        }

        // ---- Fee vouchers Jul–Dec 2026 + payments ----
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[] = $today->copy()->subMonths($i)->format('Y-m');
        }
        $voucherSeq = 1;
        $receiptSeq = 1;
        $currentMonth = $today->format('Y-m');

        foreach ($students as $student) {
            $tuition = 3000 + ((int) $student->class) * 500;
            foreach ($months as $month) {
                $isCurrent = $month === $currentMonth;
                $roll = mt_rand(1, 100);
                if ($isCurrent) {
                    $status = $roll <= 78 ? 'paid' : ($roll <= 88 ? 'partial' : 'unpaid');
                } else {
                    $status = $roll <= 95 ? 'paid' : ($roll <= 98 ? 'partial' : 'unpaid');
                }
                $discount = mt_rand(1, 100) <= 8 ? 500 : 0;
                $totalDue = $tuition - $discount;
                $paid = $status === 'paid' ? $totalDue : ($status === 'partial' ? (int) round($totalDue * mt_rand(40, 70) / 100 / 100) * 100 : 0);

                $voucher = FeeVoucher::create([
                    'branch_id' => $branch->id,
                    'student_id' => $student->id,
                    'voucher_no' => 'VCH-'.$branch->code.'-'.str_replace('-', '', $month).'-'.str_pad($voucherSeq++, 4, '0', STR_PAD_LEFT),
                    'month' => $month,
                    'fee_amount' => $tuition,
                    'discount' => $discount,
                    'total_due' => $totalDue,
                    'paid_amount' => $paid,
                    'status' => $status,
                    'due_date' => Carbon::createFromFormat('Y-m', $month)->day(10)->toDateString(),
                    'posted_at' => Carbon::createFromFormat('Y-m', $month)->day(1)->toDateTimeString(),
                ]);

                if ($paid > 0) {
                    // Current-month demo payments never land in the future.
                    $day = mt_rand(1, $isCurrent ? min(28, (int) $today->format('d')) : 28);
                    FeePayment::create([
                        'branch_id' => $branch->id,
                        'fee_voucher_id' => $voucher->id,
                        'student_id' => $student->id,
                        'receipt_no' => 'RCP-'.$branch->code.'-'.str_pad($receiptSeq++, 4, '0', STR_PAD_LEFT),
                        'amount' => $paid,
                        'method' => ['cash', 'cash', 'cash', 'bank', 'online'][array_rand(['cash', 'cash', 'cash', 'bank', 'online'])],
                        'paid_at' => Carbon::createFromFormat('Y-m', $month)->day($day)->hour(mt_rand(9, 16))->toDateTimeString(),
                        'collected_by' => User::where('email', 'admin@school.local')->value('id'),
                    ]);
                }
            }
        }

        // ---- Staff ----
        $staff = [];
        $staffSeq = 1;
        $departments = [
            'teaching' => ['Teacher', 'Senior Teacher', 'Head Teacher', 'Subject Specialist'],
            'admin' => ['Principal', 'Vice Principal', 'Clerk', 'Accountant', 'Receptionist'],
            'support' => ['Driver', 'Peon', 'Gardener', 'Security Guard', 'Cook'],
        ];
        $deptKeys = ['teaching', 'admin', 'support'];
        foreach ($deptKeys as $di => $dept) {
            for ($i = 0; $i < $staffSplit[$di]; $i++) {
                $gender = mt_rand(1, 100) <= 55 ? 'male' : 'female';
                $first = $gender === 'male'
                    ? $this->maleNames[array_rand($this->maleNames)]
                    : $this->femaleNames[array_rand($this->femaleNames)];
                $last = $this->lastNames[array_rand($this->lastNames)];
                $staff[] = StaffMember::create([
                    'branch_id' => $branch->id,
                    'staff_code' => 'STF-'.$branch->code.'-'.str_pad($staffSeq++, 3, '0', STR_PAD_LEFT),
                    'name' => $first.' '.$last,
                    'father_name' => $last,
                    'date_of_birth' => $today->copy()->subYears(mt_rand(24, 55))->toDateString(),
                    'gender' => $gender,
                    'cnic' => '35202-'.mt_rand(1000000, 9999999).'-'.mt_rand(1, 9),
                    'phone' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                    'email' => strtolower($first).'.'.strtolower($last).'@school.local',
                    'address' => 'Lahore',
                    'designation' => $departments[$dept][array_rand($departments[$dept])],
                    'department' => $dept,
                    'joining_date' => $today->copy()->subYears(mt_rand(1, 8))->toDateString(),
                    'employment_type' => 'full_time',
                    'status' => 'active',
                    'subjects' => $dept === 'teaching' ? [['English', 'Mathematics', 'Science'][array_rand(['English', 'Mathematics', 'Science'])]] : null,
                    'classes_taught' => $dept === 'teaching' ? [(string) mt_rand(1, 8)] : null,
                ]);
            }
        }

        // ---- Today's attendance ----
        foreach ($staff as $member) {
            $roll = mt_rand(1, 100);
            $status = $roll <= 88 ? 'present' : ($roll <= 92 ? 'late' : ($roll <= 96 ? 'absent' : 'leave'));
            StaffAttendance::create([
                'branch_id' => $branch->id,
                'staff_member_id' => $member->id,
                'date' => $today->toDateString(),
                'status' => $status,
            ]);
        }

        // ---- Follow-ups ----
        $titles = ['Fee reminder call', 'Admission follow-up', 'Documents pending', 'Parent meeting', 'Fee voucher delivery'];
        for ($i = 0; $i < 8; $i++) {
            $student = $students[array_rand($students)];
            $due = match ($i) {
                0, 1, 2 => $today->toDateString(),
                3, 4 => $today->copy()->subDays(mt_rand(1, 3))->toDateString(),
                default => $today->copy()->addDays(mt_rand(1, 4))->toDateString(),
            };
            FollowUp::create([
                'branch_id' => $branch->id,
                'student_id' => $student->id,
                'contact_name' => $student->guardian_name ?? $student->name,
                'contact_phone' => $student->guardian_phone,
                'title' => $titles[array_rand($titles)],
                'due_date' => $due,
                'status' => 'pending',
            ]);
        }
        for ($i = 0; $i < 4; $i++) {
            $student = $students[array_rand($students)];
            FollowUp::create([
                'branch_id' => $branch->id,
                'student_id' => $student->id,
                'contact_name' => $student->guardian_name ?? $student->name,
                'contact_phone' => $student->guardian_phone,
                'title' => $titles[array_rand($titles)],
                'due_date' => $today->copy()->subDays(mt_rand(1, 5))->toDateString(),
                'status' => 'done',
            ]);
        }

        // ---- Audit log (Recent Activity) ----
        $adminId = User::where('email', 'admin@school.local')->value('id');
        $activities = [
            ['fee_collected', 'Fee collected — December voucher payment received'],
            ['voucher_posted', 'December 2026 vouchers posted'],
            ['student_admitted', 'New student admitted to Class 5-A'],
            ['fee_collected', 'Fee collected — November voucher payment received'],
            ['attendance_marked', 'Staff attendance marked for today'],
            ['branch_switch', 'Switched to branch '.$branch->name],
            ['login', 'Signed in'],
            ['fee_collected', 'Fee collected — Class 8-A voucher payment'],
            ['follow_up_done', 'Follow-up call completed with parent'],
            ['student_admitted', 'New student admitted to Class 3-B'],
        ];
        foreach ($activities as $i => [$action, $desc]) {
            AuditLog::create([
                'branch_id' => $branch->id,
                'user_id' => $adminId,
                'action' => $action,
                'description' => $desc,
                'created_at' => $today->copy()->subHours($i * 3 + 1),
                'updated_at' => $today->copy()->subHours($i * 3 + 1),
            ]);
        }
    }
}
