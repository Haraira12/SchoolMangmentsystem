<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Student;
use Illuminate\Database\Seeder;

/**
 * Step 5 demo data — unallocated students for the Allocate page.
 *
 * Takes 6 existing Main-branch admitted students and clears their
 * class/section/roll_no (they stay admitted, so the locked dashboard
 * totals — 120 Main students — do not change). Idempotent: tops up to
 * 6 unallocated students and never nulls more. Creates NO new rows.
 */
class ClassSectionSeeder extends Seeder
{
    public const UNALLOCATED_COUNT = 6;

    public function run(): void
    {
        $main = Branch::where('code', 'MAIN')->first();
        if (! $main) {
            return;
        }

        $already = Student::withoutBranchScope()
            ->where('branch_id', $main->id)
            ->where('status', 'admitted')
            ->whereNull('class')
            ->count();

        $needed = self::UNALLOCATED_COUNT - $already;
        if ($needed <= 0) {
            return;
        }

        Student::withoutBranchScope()
            ->where('branch_id', $main->id)
            ->where('status', 'admitted')
            ->whereNotNull('class')
            ->orderBy('id')
            ->limit($needed)
            ->update(['class' => null, 'section' => null, 'roll_no' => null]);
    }
}
