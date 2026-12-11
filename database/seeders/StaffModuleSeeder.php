<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\StaffAttendance;
use App\Models\StaffDegree;
use App\Models\StaffDocument;
use App\Models\StaffMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Step 4 demo data — deterministic (mt_srand seed).
 *
 * Degrees + real document files + teaching assignments for existing
 * staff, and 30 days of past attendance for Main-branch staff.
 *
 * NEVER touches today's attendance rows — the dashboard strip
 * (today's counts) stays exactly as DemoDataSeeder seeded it.
 * Idempotent: re-running skips rows that already exist.
 */
class StaffModuleSeeder extends Seeder
{
    private array $degreePool = [
        ['level' => 'bachelor', 'degree_name' => 'BSc Computer Science', 'university' => 'University of the Punjab', 'passing_year' => 2018, 'marks_grade' => '3.4 CGPA'],
        ['level' => 'master', 'degree_name' => 'MSc Mathematics', 'university' => 'University of the Punjab', 'passing_year' => 2020, 'marks_grade' => '3.6 CGPA'],
        ['level' => 'bachelor', 'degree_name' => 'B.Ed', 'university' => 'Allama Iqbal Open University', 'passing_year' => 2019, 'marks_grade' => '78%'],
        ['level' => 'master', 'degree_name' => 'MPhil English', 'university' => 'Government College University Lahore', 'passing_year' => 2021, 'marks_grade' => '3.2 CGPA'],
        ['level' => 'bachelor', 'degree_name' => 'BBA', 'university' => 'University of Management and Technology', 'passing_year' => 2017, 'marks_grade' => '3.1 CGPA'],
        ['level' => 'master', 'degree_name' => 'MBA', 'university' => 'Lahore University of Management Sciences', 'passing_year' => 2020, 'marks_grade' => '3.5 CGPA'],
    ];

    private array $subjects = ['English', 'Mathematics', 'Science', 'Urdu', 'Computer Science'];

    public function run(): void
    {
        mt_srand(20261213);
        $today = now()->startOfDay();

        $main = Branch::where('code', 'MAIN')->firstOrFail();

        // ---- Degrees: first 4 teaching staff in Main get 2 each, first 2 admin get 1 each.
        $teaching = StaffMember::where('branch_id', $main->id)
            ->where('department', 'teaching')->orderBy('id')->take(4)->get();
        foreach ($teaching as $i => $staff) {
            if ($staff->degrees()->exists()) {
                continue;
            }
            $a = $this->degreePool[($i * 2) % count($this->degreePool)];
            $b = $this->degreePool[($i * 2 + 1) % count($this->degreePool)];
            StaffDegree::create(array_merge($a, ['staff_member_id' => $staff->id, 'sort_order' => 0]));
            StaffDegree::create(array_merge($b, ['staff_member_id' => $staff->id, 'sort_order' => 1]));
        }
        $adminStaff = StaffMember::where('branch_id', $main->id)
            ->where('department', 'admin')->orderBy('id')->take(2)->get();
        foreach ($adminStaff as $i => $staff) {
            if ($staff->degrees()->exists()) {
                continue;
            }
            $d = $this->degreePool[(4 + $i) % count($this->degreePool)];
            StaffDegree::create(array_merge($d, ['staff_member_id' => $staff->id, 'sort_order' => 0]));
        }

        // ---- Documents: real small files for the first 3 Main staff, so download works.
        $docStaff = StaffMember::where('branch_id', $main->id)->orderBy('id')->take(3)->get();
        $docTypes = ['cnic', 'degree', 'experience'];
        foreach ($docStaff as $i => $staff) {
            $type = $docTypes[$i % count($docTypes)];
            $path = "staff-documents/demo-{$type}-{$staff->id}.pdf";
            if (! Storage::disk('local')->exists($path)) {
                Storage::disk('local')->put($path, "%PDF-1.4\n% Demo staff document ({$type}) for {$staff->name}, staff {$staff->staff_code}.\n% Placeholder file seeded by StaffModuleSeeder — replace with the real scan.\n");
            }
            StaffDocument::firstOrCreate(
                ['staff_member_id' => $staff->id, 'stored_path' => $path],
                [
                    'type' => $type,
                    'original_name' => ucfirst($type).' Copy - '.$staff->name.'.pdf',
                    'mime' => 'application/pdf',
                    'size' => Storage::disk('local')->size($path),
                ]
            );
        }

        // ---- Teaching assignments for ALL teaching staff (both branches).
        foreach (Branch::orderBy('id')->get() as $branch) {
            $sections = ClassSection::where('branch_id', $branch->id)
                ->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')->get();
            if ($sections->isEmpty()) {
                continue;
            }
            $teachers = StaffMember::where('branch_id', $branch->id)
                ->where('department', 'teaching')->orderBy('id')->get();
            foreach ($teachers as $teacher) {
                $cs = $sections->random();
                $subjectCount = mt_rand(1, 2);
                $subjects = [];
                while (count($subjects) < $subjectCount) {
                    $subjects[] = $this->subjects[array_rand($this->subjects)];
                    $subjects = array_values(array_unique($subjects));
                }
                $classes = [];
                $classCount = mt_rand(1, 3);
                while (count($classes) < $classCount) {
                    $classes[] = (string) mt_rand(1, 8);
                    $classes = array_values(array_unique($classes));
                }
                $teacher->update([
                    'subjects' => $subjects,
                    'class_teacher_class' => $cs->class,
                    'class_teacher_section' => $cs->section,
                    'classes_taught' => $classes,
                ]);
            }
        }

        // ---- Past 30 days attendance for Main-branch ACTIVE staff only.
        // Today is EXCLUDED — DemoDataSeeder's today rows are never touched.
        // Bulk insert (one existence query + chunked inserts): the naive
        // per-row firstOrCreate loop took ~3 minutes on this box.
        $mainStaff = StaffMember::where('branch_id', $main->id)
            ->where('status', 'active')->orderBy('id')->get();
        $dates = [];
        for ($day = 30; $day >= 1; $day--) {
            $dates[] = $today->copy()->subDays($day)->toDateString();
        }
        $existing = StaffAttendance::where('branch_id', $main->id)
            // whereDate, not whereBetween: the column holds both 'Y-m-d'
            // and Eloquent 'Y-m-d 00:00:00' strings, and a plain
            // whereBetween upper bound would miss the datetime-format rows
            // on the last day (and re-insert them as duplicates).
            ->whereDate('date', '>=', min($dates))
            ->whereDate('date', '<=', max($dates))
            ->get(['staff_member_id', 'date'])
            ->map(fn ($a) => $a->staff_member_id.'|'.$a->date->format('Y-m-d'))
            ->flip()->all();
        $now = now();
        $rows = [];
        foreach ($dates as $date) {
            foreach ($mainStaff as $member) {
                if (isset($existing[$member->id.'|'.$date])) {
                    continue;
                }
                $roll = mt_rand(1, 100);
                $status = $roll <= 85 ? 'present' : ($roll <= 90 ? 'late' : ($roll <= 95 ? 'leave' : 'absent'));
                $rows[] = [
                    'branch_id' => $main->id,
                    'staff_member_id' => $member->id,
                    // Same 'Y-m-d 00:00:00' shape Eloquent's date cast writes.
                    'date' => $date.' 00:00:00',
                    'status' => $status,
                    'remarks' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StaffAttendance::insert($chunk);
        }
    }
}
