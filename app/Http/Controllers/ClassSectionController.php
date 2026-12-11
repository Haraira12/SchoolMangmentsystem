<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Services\NumberGenerator;
use App\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 5 — Class & Section Allocation.
 *
 * Branch scoping is enforced by the global BranchScope on ClassSection /
 * Student / StudentTransfer (route-model binding 404s cross-branch
 * records) and by never taking branch_id from the request.
 *
 * Teacher rule (server-side): a user with ONLY view_classes (teacher)
 * sees ONLY their own classes — class-teacher class+section plus every
 * section of the classes they teach. No assignment = empty lists, never
 * everything. Users with manage_classes (super admin / branch admin /
 * principal) see all.
 */
class ClassSectionController extends Controller
{
    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    /**
     * Teacher restriction: null = full access (manage_classes);
     * otherwise the [class, section] pairs the teacher may see
     * (empty array = no assignment = sees nothing).
     */
    private function teacherAllowedPairs(): ?array
    {
        $user = auth()->user();
        if ($user->can('manage_classes')) {
            return null;
        }

        $staff = StaffMember::whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim((string) $user->email))])->first();
        if (! $staff) {
            return [];
        }

        $pairs = [];
        if ($staff->class_teacher_class) {
            $pairs[] = ['class' => $staff->class_teacher_class, 'section' => $staff->class_teacher_section];
        }
        foreach ((array) ($staff->classes_taught ?? []) as $class) {
            foreach (ClassSection::where('class', (string) $class)->pluck('section')->all() as $section) {
                $pairs[] = ['class' => (string) $class, 'section' => $section];
            }
        }

        $seen = [];
        $unique = [];
        foreach ($pairs as $p) {
            $key = $p['class'].'|'.$p['section'];
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $p;
            }
        }

        return $unique;
    }

    /** Restrict a class+section query (ClassSection or Student) to the teacher's pairs. */
    private function applyTeacherPairs(Builder $q, ?array $pairs): void
    {
        if ($pairs === null) {
            return;
        }
        if ($pairs === []) {
            $q->whereRaw('1 = 0');

            return;
        }
        $q->where(function ($w) use ($pairs) {
            foreach ($pairs as $p) {
                $w->orWhere(fn ($s) => $s->where('class', $p['class'])->where('section', $p['section']));
            }
        });
    }

    /** Admitted-student counts per class+section, keyed "class|section". */
    private function filledCounts(array $classes): array
    {
        $rows = Student::admitted()
            ->whereIn('class', $classes)
            ->selectRaw('class, section, COUNT(*) as total')
            ->groupBy('class', 'section')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->class.'|'.$r->section] = (int) $r->total;
        }

        return $map;
    }

    /** Class teacher (first by id) per "class|section", from staff assignments. */
    private function classTeachers(array $classes): array
    {
        $rows = StaffMember::whereIn('class_teacher_class', $classes)
            ->whereNotNull('class_teacher_class')
            ->orderBy('id')
            ->get(['id', 'name', 'class_teacher_class', 'class_teacher_section']);

        $map = [];
        foreach ($rows as $m) {
            $key = $m->class_teacher_class.'|'.$m->class_teacher_section;
            if (! isset($map[$key])) {
                $map[$key] = ['id' => $m->id, 'name' => $m->name];
            }
        }

        return $map;
    }

    /** All sections in the branch (teacher-restricted) with live strength. */
    private function sectionOptions(?array $pairs): array
    {
        $q = ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section');
        $this->applyTeacherPairs($q, $pairs);
        $sections = $q->get();
        $counts = $this->filledCounts($sections->pluck('class')->unique()->values()->all());

        return $sections->map(function ($cs) use ($counts) {
            $filled = $counts[$cs->class.'|'.$cs->section] ?? 0;

            return [
                'id' => $cs->id,
                'class' => $cs->class,
                'section' => $cs->section,
                'capacity' => $cs->capacity,
                'filled' => $filled,
                'remaining' => max(0, $cs->capacity - $filled),
            ];
        })->values()->all();
    }

    private function serializeStudent(Student $st): array
    {
        return [
            'id' => $st->id,
            'admission_no' => $st->admission_no,
            'roll_no' => $st->roll_no,
            'name' => $st->name,
            'gender' => $st->gender,
            'class' => $st->class,
            'section' => $st->section,
            'guardian_name' => $st->guardian_name,
            'guardian_phone' => $st->guardian_phone,
            'admission_date' => $st->admission_date?->format('d M Y'),
            'status' => $st->status,
        ];
    }

    // ---- Classes ----

    /** Classes list — grouped by class: sections, students, capacity. */
    public function classes(Request $request): Response
    {
        Gate::authorize('view_classes');
        $filters = $request->only(['search']);
        $pairs = $this->teacherAllowedPairs();

        $q = ClassSection::select('class')->distinct()->orderByRaw('CAST(class AS INTEGER)');
        if ($pairs !== null) {
            if ($pairs === []) {
                $q->whereRaw('1 = 0');
            } else {
                $q->whereIn('class', array_values(array_unique(array_column($pairs, 'class'))));
            }
        }
        if (! empty($filters['search'])) {
            $q->where('class', 'like', '%'.$filters['search'].'%');
        }

        // Distinct class names are a small set — paginate manually so the
        // total counts CLASSES, not section rows (paginate() on a distinct
        // select counts the underlying rows: 16 sections, not 8 classes).
        $perPage = 15;
        $currentPage = max(1, (int) $request->input('page', 1));
        $allClassNames = $q->pluck('class')->all();
        $classNames = array_slice($allClassNames, ($currentPage - 1) * $perPage, $perPage);

        $sections = ClassSection::whereIn('class', $classNames)
            ->orderBy('section')->get();
        if ($pairs !== null) {
            $allowed = array_flip(array_map(fn ($p) => $p['class'].'|'.$p['section'], $pairs));
            $sections = $sections->filter(fn ($cs) => isset($allowed[$cs->class.'|'.$cs->section]))->values();
        }
        $counts = $this->filledCounts($classNames);
        $teachers = $this->classTeachers($classNames);

        $mapped = collect($classNames)->map(function ($class) use ($sections, $counts, $teachers) {
            $classSections = $sections->where('class', $class)->values();
            $totalStudents = 0;
            $totalCapacity = 0;
            $sectionRows = $classSections->map(function ($cs) use ($counts, $teachers, &$totalStudents, &$totalCapacity) {
                $filled = $counts[$cs->class.'|'.$cs->section] ?? 0;
                $totalStudents += $filled;
                $totalCapacity += $cs->capacity;

                return [
                    'id' => $cs->id,
                    'section' => $cs->section,
                    'capacity' => $cs->capacity,
                    'filled' => $filled,
                    'class_teacher' => $teachers[$cs->class.'|'.$cs->section]['name'] ?? '—',
                ];
            })->values()->all();

            return [
                'class' => $class,
                'sections' => $sectionRows,
                'section_count' => count($sectionRows),
                'total_students' => $totalStudents,
                'total_capacity' => $totalCapacity,
            ];
        })->values();

        $rows = new LengthAwarePaginator($mapped, count($allClassNames), $perPage, $currentPage, [
            'path' => $request->url(),
            'query' => $filters,
        ]);

        return Inertia::render('Classes/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'can' => ['manage' => auth()->user()->can('manage_classes')],
        ]);
    }

    /** Create a class with its initial sections. */
    public function storeClass(Request $request): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate([
            'class' => 'required|string|max:20',
            'sections' => 'required|array|min:1',
            'sections.*.section' => 'required|string|max:10',
            'sections.*.capacity' => 'required|integer|min:1|max:999',
        ]);

        $names = array_map(fn ($s) => $s['section'], $data['sections']);
        if (count($names) !== count(array_unique($names))) {
            abort(422, 'Duplicate section names in the same class.');
        }
        $existing = ClassSection::where('class', $data['class'])
            ->whereIn('section', $names)->pluck('section')->all();
        if ($existing !== []) {
            abort(422, 'Class '.$data['class'].' already has section(s): '.implode(', ', $existing).'.');
        }

        DB::transaction(function () use ($data) {
            foreach ($data['sections'] as $s) {
                ClassSection::create([
                    'branch_id' => $this->branchId(),
                    'class' => $data['class'],
                    'section' => $s['section'],
                    'capacity' => $s['capacity'],
                ]);
            }
        });
        AuditLog::record('class_created', "Class {$data['class']} created with section(s) ".implode(', ', $names), $this->branchId());

        return redirect()->route('classes.index')
            ->with('success', "Class {$data['class']} created.");
    }

    /** Rename a class — its section rows AND students move in one transaction. */
    public function updateClass(Request $request, string $class): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate(['class' => 'required|string|max:20']);
        $new = $data['class'];

        abort_if(! ClassSection::where('class', $class)->exists(), 404);
        abort_if($new === $class, 422, 'The new class name must be different.');
        abort_if(ClassSection::where('class', $new)->exists(), 422, "Class {$new} already exists.");

        DB::transaction(function () use ($class, $new) {
            ClassSection::where('class', $class)->update(['class' => $new]);
            Student::where('class', $class)->update(['class' => $new]);
        });
        AuditLog::record('class_renamed', "Class {$class} renamed to {$new}", $this->branchId());

        return redirect()->route('classes.index')
            ->with('success', "Class {$class} renamed to {$new}.");
    }

    /** Delete a class — only when no student is enrolled in any of its sections. */
    public function destroyClass(string $class): RedirectResponse
    {
        Gate::authorize('manage_classes');
        abort_if(! ClassSection::where('class', $class)->exists(), 404);

        $students = Student::where('class', $class)->count();
        abort_if($students > 0, 422, "Class {$class} cannot be deleted — {$students} student(s) are enrolled in it.");

        DB::transaction(function () use ($class) {
            ClassSection::where('class', $class)->delete();
        });
        AuditLog::record('class_deleted', "Class {$class} deleted", $this->branchId());

        return redirect()->route('classes.index')
            ->with('success', "Class {$class} deleted.");
    }

    // ---- Sections ----

    /** Sections list — per class+section with class teacher, strength, capacity. */
    public function sections(Request $request): Response
    {
        Gate::authorize('view_classes');
        $filters = $request->only(['class']);
        $pairs = $this->teacherAllowedPairs();

        $q = ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section');
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        $this->applyTeacherPairs($q, $pairs);

        $page = $q->paginate(20);
        $page->appends($filters);
        $classNames = $page->getCollection()->pluck('class')->unique()->values()->all();
        $counts = $this->filledCounts($classNames);
        $teachers = $this->classTeachers($classNames);

        $rows = $page->through(function ($cs) use ($counts, $teachers) {
            $filled = $counts[$cs->class.'|'.$cs->section] ?? 0;

            return [
                'id' => $cs->id,
                'class' => $cs->class,
                'section' => $cs->section,
                'capacity' => $cs->capacity,
                'filled' => $filled,
                'remaining' => max(0, $cs->capacity - $filled),
                'class_teacher' => $teachers[$cs->class.'|'.$cs->section]['name'] ?? '—',
                'class_teacher_id' => $teachers[$cs->class.'|'.$cs->section]['id'] ?? null,
            ];
        });

        return Inertia::render('Classes/Sections', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => ClassSection::classesForBranch(),
                // Class-teacher picker: active staff of THIS branch only
                // (BranchScope) — cross-branch staff can never be picked
                // or assigned (store/update findOrFail is branch-scoped).
                'staff' => StaffMember::active()->orderBy('name')->get()
                    ->map(fn ($m) => [
                        'id' => $m->id,
                        'name' => $m->name,
                        'staff_code' => $m->staff_code,
                        'designation' => $m->designation,
                        'department' => $m->department,
                        'class_teacher_class' => $m->class_teacher_class,
                        'class_teacher_section' => $m->class_teacher_section,
                    ])->all(),
            ],
            'can' => ['manage' => auth()->user()->can('manage_classes')],
        ]);
    }

    /** Add a section to an existing class. */
    public function storeSection(Request $request): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate([
            'class' => ['required', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'section' => 'required|string|max:10',
            'capacity' => 'required|integer|min:1|max:999',
            'class_teacher_staff_id' => 'nullable|integer',
        ]);

        abort_if(
            ClassSection::where('class', $data['class'])->where('section', $data['section'])->exists(),
            422, "Section {$data['section']} already exists in Class {$data['class']}."
        );

        $teacher = null;
        if (! empty($data['class_teacher_staff_id'])) {
            $teacher = StaffMember::findOrFail($data['class_teacher_staff_id']);
        }

        DB::transaction(function () use ($data, $teacher) {
            $cs = ClassSection::create([
                'branch_id' => $this->branchId(),
                'class' => $data['class'],
                'section' => $data['section'],
                'capacity' => $data['capacity'],
            ]);
            if ($teacher) {
                $this->assignClassTeacher($teacher, $cs->class, $cs->section);
            }
        });
        AuditLog::record('section_created', "Section {$data['class']}-{$data['section']} created (capacity {$data['capacity']})", $this->branchId());

        return redirect()->route('classes.sections.index')
            ->with('success', "Section {$data['class']}-{$data['section']} added.");
    }

    /** Edit a section's capacity and/or class teacher. */
    public function updateSection(Request $request, ClassSection $classSection): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate([
            'capacity' => 'sometimes|required|integer|min:1|max:999',
            'class_teacher_staff_id' => 'nullable|integer',
        ]);

        if (array_key_exists('capacity', $data)) {
            $filled = Student::admitted()
                ->where('class', $classSection->class)->where('section', $classSection->section)->count();
            abort_if($data['capacity'] < $filled, 422, "Capacity cannot be below the current strength ({$filled} students).");
        }

        $teacher = null;
        $teacherTouched = $request->has('class_teacher_staff_id');
        if ($teacherTouched && ! empty($data['class_teacher_staff_id'])) {
            $teacher = StaffMember::findOrFail($data['class_teacher_staff_id']);
        }

        DB::transaction(function () use ($data, $classSection, $teacher, $teacherTouched) {
            if (array_key_exists('capacity', $data)) {
                $classSection->update(['capacity' => $data['capacity']]);
            }
            if ($teacherTouched) {
                if ($teacher) {
                    $this->assignClassTeacher($teacher, $classSection->class, $classSection->section);
                } else {
                    StaffMember::where('class_teacher_class', $classSection->class)
                        ->where('class_teacher_section', $classSection->section)
                        ->update(['class_teacher_class' => null, 'class_teacher_section' => null]);
                }
            }
        });
        AuditLog::record('section_updated', "Section {$classSection->class}-{$classSection->section} updated", $this->branchId(), $classSection);

        return redirect()->route('classes.sections.index')
            ->with('success', "Section {$classSection->class}-{$classSection->section} updated.");
    }

    /** Delete a section — only when zero students are enrolled in it. */
    public function destroySection(ClassSection $classSection): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $filled = Student::admitted()
            ->where('class', $classSection->class)->where('section', $classSection->section)->count();
        abort_if($filled > 0, 422, "Section {$classSection->class}-{$classSection->section} cannot be deleted — {$filled} student(s) are enrolled in it.");

        DB::transaction(function () use ($classSection) {
            StaffMember::where('class_teacher_class', $classSection->class)
                ->where('class_teacher_section', $classSection->section)
                ->update(['class_teacher_class' => null, 'class_teacher_section' => null]);
            $classSection->delete();
        });
        AuditLog::record('section_deleted', "Section {$classSection->class}-{$classSection->section} deleted", $this->branchId());

        return redirect()->route('classes.sections.index')
            ->with('success', "Section {$classSection->class}-{$classSection->section} deleted.");
    }

    /** Make $staff the class teacher of a section; clears any previous holder. */
    private function assignClassTeacher(StaffMember $staff, string $class, string $section): void
    {
        StaffMember::where('class_teacher_class', $class)
            ->where('class_teacher_section', $section)
            ->where('id', '!=', $staff->id)
            ->update(['class_teacher_class' => null, 'class_teacher_section' => null]);
        $staff->update(['class_teacher_class' => $class, 'class_teacher_section' => $section]);
    }

    // ---- Allocate ----

    /** Allocate page — admitted students WITHOUT class/section + live counts. */
    public function allocate(Request $request): Response
    {
        Gate::authorize('view_classes');
        $filters = $request->only(['search']);
        $pairs = $this->teacherAllowedPairs();

        $q = Student::admitted()->whereNull('class');
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('admission_no', 'like', $s));
        }
        $rows = $q->orderBy('admission_no')->paginate(20)->through(fn ($st) => $this->serializeStudent($st));
        $rows->appends($filters);

        return Inertia::render('Classes/Allocate', [
            'rows' => $rows,
            'filters' => $filters,
            'counts' => [
                'unallocated' => Student::admitted()->whereNull('class')->count(),
                'allocated' => Student::admitted()->whereNotNull('class')->count(),
            ],
            'class_sections' => $this->sectionOptions($pairs),
            'can' => ['manage' => auth()->user()->can('manage_classes')],
        ]);
    }

    /** Bulk-allocate selected students to a class+section (capacity-checked, locked). */
    public function storeAllocate(Request $request): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate([
            'class' => ['required', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'section' => ['required', 'string', Rule::exists('class_sections', 'section')
                ->where('branch_id', $this->branchId())->where('class', $request->input('class'))],
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'integer|distinct',
        ]);
        $class = $data['class'];
        $section = $data['section'];

        $students = Student::admitted()->whereIn('id', $data['student_ids'])
            ->whereNull('class')->orderBy('admission_no')->get();
        abort_if(
            $students->count() !== count($data['student_ids']),
            422, 'One or more selected students are not available for allocation (already allocated, not admitted, or another branch).'
        );

        $branchId = $this->branchId();
        DB::transaction(function () use ($students, $class, $section, $branchId) {
            // Row lock on the section serialises concurrent allocates so
            // two requests can never overfill the same section.
            $sectionRow = ClassSection::where('class', $class)->where('section', $section)
                ->lockForUpdate()->firstOrFail();
            $filled = Student::admitted()->where('class', $class)->where('section', $section)->count();
            abort_if(
                $filled + $students->count() > $sectionRow->capacity,
                422, "Section {$class}-{$section} has only ".($sectionRow->capacity - $filled)." seat(s) left — {$students->count()} student(s) selected."
            );
            foreach ($students as $st) {
                $roll = NumberGenerator::nextRollNo($branchId, $class, $section);
                $st->update(['class' => $class, 'section' => $section, 'roll_no' => $roll]);
                AuditLog::record(
                    'student_allocated',
                    "Student {$st->name} ({$st->admission_no}) allocated to Class {$class}-{$section}, Roll {$roll}",
                    $branchId, $st, ['class' => $class, 'section' => $section, 'roll_no' => $roll]
                );
            }
        });

        return redirect()->route('classes.allocate.index')
            ->with('success', count($data['student_ids']).' student(s) allocated to Class '.$class.'-'.$section.'.');
    }

    // ---- Transfer ----

    /** Transfer page — searchable student picker + transfer history. */
    public function transfer(Request $request): Response
    {
        Gate::authorize('view_classes');
        $filters = $request->only(['search']);
        $pairs = $this->teacherAllowedPairs();

        $q = Student::admitted()->whereNotNull('class');
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('admission_no', 'like', $s)
                ->orWhere('roll_no', 'like', $s));
        }
        $this->applyTeacherPairs($q, $pairs);
        $students = $q->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->orderByRaw('CAST(roll_no AS INTEGER)')->orderBy('roll_no')
            ->paginate(15)->through(fn ($st) => $this->serializeStudent($st));
        $students->appends($filters);

        $history = StudentTransfer::with(['student:id,name,admission_no', 'transferredBy:id,name'])
            ->orderByDesc('created_at')->paginate(15, ['*'], 'history_page')
            ->through(fn ($t) => [
                'id' => $t->id,
                'student' => $t->student?->name,
                'admission_no' => $t->student?->admission_no,
                'from' => $t->from_class
                    ? "Class {$t->from_class}-{$t->from_section} · Roll {$t->from_roll_no}"
                    : '—',
                'to' => "Class {$t->to_class}-{$t->to_section} · Roll {$t->to_roll_no}",
                'reason' => $t->reason,
                'transferred_by' => $t->transferredBy?->name,
                'date' => $t->created_at->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Classes/Transfer', [
            'students' => $students,
            'filters' => $filters,
            'history' => $history,
            'class_sections' => $this->sectionOptions($pairs),
            'can' => ['manage' => auth()->user()->can('manage_classes')],
        ]);
    }

    /** Move a student to another section — reason required, capacity-checked. */
    public function storeTransfer(Request $request): RedirectResponse
    {
        Gate::authorize('manage_classes');
        $data = $request->validate([
            'student_id' => 'required|integer',
            'to_class' => ['required', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'to_section' => ['required', 'string', Rule::exists('class_sections', 'section')
                ->where('branch_id', $this->branchId())->where('class', $request->input('to_class'))],
            'reason' => 'required|string|max:1000',
        ]);

        // Branch-scoped: a cross-branch id 404s here.
        $student = Student::admitted()->findOrFail($data['student_id']);
        abort_if(
            $student->class === $data['to_class'] && $student->section === $data['to_section'],
            422, "Student is already in Class {$data['to_class']}-{$data['to_section']}."
        );

        $branchId = $this->branchId();
        DB::transaction(function () use ($student, $data, $branchId) {
            $sectionRow = ClassSection::where('class', $data['to_class'])->where('section', $data['to_section'])
                ->lockForUpdate()->firstOrFail();
            $filled = Student::admitted()
                ->where('class', $data['to_class'])->where('section', $data['to_section'])->count();
            abort_if(
                $filled + 1 > $sectionRow->capacity,
                422, "Section {$data['to_class']}-{$data['to_section']} is full (capacity {$sectionRow->capacity})."
            );

            $roll = NumberGenerator::nextRollNo($branchId, $data['to_class'], $data['to_section']);
            $from = ['class' => $student->class, 'section' => $student->section, 'roll_no' => $student->roll_no];
            $student->update(['class' => $data['to_class'], 'section' => $data['to_section'], 'roll_no' => $roll]);

            StudentTransfer::create([
                'branch_id' => $branchId,
                'student_id' => $student->id,
                'from_class' => $from['class'],
                'from_section' => $from['section'],
                'from_roll_no' => $from['roll_no'],
                'to_class' => $data['to_class'],
                'to_section' => $data['to_section'],
                'to_roll_no' => $roll,
                'reason' => $data['reason'],
                'transferred_by' => auth()->id(),
            ]);
            AuditLog::record(
                'student_transferred',
                "Student {$student->name} ({$student->admission_no}) transferred to Class {$data['to_class']}-{$data['to_section']}, Roll {$roll}",
                $branchId, $student, ['from' => $from, 'to' => ['class' => $data['to_class'], 'section' => $data['to_section'], 'roll_no' => $roll], 'reason' => $data['reason']]
            );
        });

        return redirect()->route('classes.transfer.index')
            ->with('success', "Student transferred to Class {$data['to_class']}-{$data['to_section']}, Roll No. {$student->fresh()->roll_no}.");
    }

    // ---- Strength ----

    /** Per class+section: Capacity / Filled / Remaining + percent. */
    public function strength(Request $request): Response
    {
        Gate::authorize('view_classes');
        $filters = $request->only(['class']);
        $pairs = $this->teacherAllowedPairs();

        $q = ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section');
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        $this->applyTeacherPairs($q, $pairs);

        $page = $q->paginate(20);
        $page->appends($filters);
        $counts = $this->filledCounts($page->getCollection()->pluck('class')->unique()->values()->all());

        $rows = $page->through(function ($cs) use ($counts) {
            $filled = $counts[$cs->class.'|'.$cs->section] ?? 0;

            return [
                'id' => $cs->id,
                'class' => $cs->class,
                'section' => $cs->section,
                'capacity' => $cs->capacity,
                'filled' => $filled,
                'remaining' => max(0, $cs->capacity - $filled),
                'percent' => $cs->capacity > 0 ? (int) round($filled / $cs->capacity * 100) : 0,
            ];
        });

        $allSections = ClassSection::query();
        $this->applyTeacherPairs($allSections, $pairs);
        $allSections = $allSections->get();
        $allCounts = $this->filledCounts($allSections->pluck('class')->unique()->values()->all());
        $totalFilled = array_sum(array_map(
            fn ($cs) => $allCounts[$cs->class.'|'.$cs->section] ?? 0,
            $allSections->all()
        ));

        return Inertia::render('Classes/Strength', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => ['classes' => ClassSection::classesForBranch()],
            'summary' => [
                'sections' => $allSections->count(),
                'capacity' => (int) $allSections->sum('capacity'),
                'filled' => $totalFilled,
                'remaining' => max(0, (int) $allSections->sum('capacity') - $totalFilled),
            ],
            'can' => ['manage' => auth()->user()->can('manage_classes')],
        ]);
    }

    /** Full student list of one section, roll-number-wise. */
    public function sectionStudents(Request $request, string $class, string $section): Response
    {
        Gate::authorize('view_classes');
        $cs = ClassSection::where('class', $class)->where('section', $section)->firstOrFail();

        $pairs = $this->teacherAllowedPairs();
        if ($pairs !== null && ! collect($pairs)->contains(fn ($p) => $p['class'] === $class && $p['section'] === $section)) {
            abort(403, 'This section is not assigned to you.');
        }

        $q = Student::admitted()->where('class', $class)->where('section', $section);
        $rows = $q->orderByRaw('CAST(roll_no AS INTEGER)')->orderBy('roll_no')
            ->paginate(15)->through(fn ($st) => $this->serializeStudent($st));
        $filled = Student::admitted()->where('class', $class)->where('section', $section)->count();

        return Inertia::render('Classes/SectionStudents', [
            'class' => $class,
            'section' => $section,
            'capacity' => $cs->capacity,
            'filled' => $filled,
            'remaining' => max(0, $cs->capacity - $filled),
            'percent' => $cs->capacity > 0 ? (int) round($filled / $cs->capacity * 100) : 0,
            'rows' => $rows,
        ]);
    }
}
