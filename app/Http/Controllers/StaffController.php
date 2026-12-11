<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\StaffAttendance;
use App\Models\StaffDegree;
use App\Models\StaffDocument;
use App\Models\StaffMember;
use App\Services\NumberGenerator;
use App\Support\CurrentBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Step 4 — Staff module.
 *
 * Branch scoping is enforced by the global BranchScope on StaffMember
 * (route-model binding 404s cross-branch records) and by never taking
 * branch_id from the request — it always comes from CurrentBranch.
 * A teacher has no view_staff permission: they may open ONLY their own
 * profile, matched by staff.email == user.email (server-side, in show()).
 */
class StaffController extends Controller
{
    public const DEPARTMENTS = [
        'teaching' => 'Teaching',
        'admin' => 'Admin',
        'support' => 'Support',
    ];

    public const STATUSES = [
        'active' => 'Active',
        'on_leave' => 'On Leave',
        'left' => 'Left',
    ];

    public const EMPLOYMENT_TYPES = [
        'full_time' => 'Full Time',
        'part_time' => 'Part Time',
        'contract' => 'Contract',
    ];

    public const DESIGNATIONS = [
        'Teacher', 'Senior Teacher', 'Head Teacher', 'Subject Specialist',
        'Principal', 'Vice Principal', 'Clerk', 'Accountant', 'Receptionist',
        'Librarian', 'Lab Assistant',
        'Driver', 'Peon', 'Gardener', 'Security Guard', 'Cook',
    ];

    public const SUBJECTS = [
        'English', 'Mathematics', 'Science', 'Urdu', 'Islamiat',
        'Computer Science', 'Physics', 'Chemistry', 'Biology',
        'Social Studies', 'Art', 'Physical Education',
    ];

    /** Allowed document MIME types (real MIME check, never extension alone). */
    private const DOC_MIMES = ['application/pdf', 'image/jpeg', 'image/png'];
    private const DOC_EXTS = ['pdf', 'jpg', 'jpeg', 'png'];

    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    private function photoUrl(?StaffMember $staff): ?string
    {
        return $staff && $staff->photo_path
            ? route('staff.photo', $staff)
            : null;
    }

    /** List row — matches the shared frontend contract exactly. */
    private function serializeList(StaffMember $m): array
    {
        return [
            'id' => $m->id,
            'staff_code' => $m->staff_code,
            'photo_url' => $this->photoUrl($m),
            'name' => $m->name,
            'father_name' => $m->father_name,
            'designation' => $m->designation,
            'department' => $m->department,
            'department_label' => self::DEPARTMENTS[$m->department] ?? $m->department,
            'phone' => $m->phone,
            'cnic' => $m->cnic,
            'joining_date' => $m->joining_date?->format('d M Y'),
            'status' => $m->status,
            'status_label' => self::STATUSES[$m->status] ?? $m->status,
            'gender' => $m->gender,
        ];
    }

    /** Full profile payload for Staff/Show. */
    private function serializeShow(StaffMember $m): array
    {
        return [
            'id' => $m->id,
            'branch_id' => $m->branch_id,
            'staff_code' => $m->staff_code,
            'name' => $m->name,
            'father_name' => $m->father_name,
            'date_of_birth' => $m->date_of_birth?->format('d M Y'),
            'gender' => $m->gender,
            'cnic' => $m->cnic,
            'phone' => $m->phone,
            'whatsapp' => $m->whatsapp,
            'email' => $m->email,
            'address' => $m->address,
            'emergency_contact' => $m->emergency_contact,
            'designation' => $m->designation,
            'department' => $m->department,
            'department_label' => self::DEPARTMENTS[$m->department] ?? $m->department,
            'joining_date' => $m->joining_date?->format('d M Y'),
            'employment_type' => $m->employment_type,
            'employment_type_label' => self::EMPLOYMENT_TYPES[$m->employment_type] ?? $m->employment_type,
            'status' => $m->status,
            'status_label' => self::STATUSES[$m->status] ?? $m->status,
            'photo_url' => $this->photoUrl($m),
            'subjects' => $m->subjects ?? [],
            'classes_taught' => $m->classes_taught ?? [],
            'class_teacher' => $m->class_teacher_class
                ? ['class' => $m->class_teacher_class, 'section' => $m->class_teacher_section]
                : null,
            'degrees' => $m->degrees->map(fn (StaffDegree $d) => [
                'id' => $d->id,
                'level' => $d->level,
                'degree_name' => $d->degree_name,
                'university' => $d->university,
                'passing_year' => $d->passing_year,
                'marks_grade' => $d->marks_grade,
            ])->values()->all(),
            'documents' => $m->documents->map(fn (StaffDocument $d) => [
                'id' => $d->id,
                'type' => $d->type,
                'type_label' => $d->typeLabel(),
                'original_name' => $d->original_name,
                'size' => $d->size,
                'download_url' => route('staff.documents.download', [$m, $d]),
            ])->values()->all(),
        ];
    }

    /** Edit payload — Y-m-d dates so form inputs bind directly. */
    private function serializeForm(StaffMember $m): array
    {
        $row = $this->serializeShow($m);
        $row['date_of_birth'] = $m->date_of_birth?->format('Y-m-d');
        $row['joining_date'] = $m->joining_date?->format('Y-m-d');

        return $row;
    }

    private function formProps(): array
    {
        $classSections = ClassSection::query()
            ->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->get(['class', 'section'])
            ->groupBy('class')
            ->map(fn ($rows, $class) => [
                'class' => $class,
                'sections' => $rows->pluck('section')->values()->all(),
            ])->values()->all();

        return [
            'departments' => collect(self::DEPARTMENTS)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'designations' => self::DESIGNATIONS,
            'classSections' => $classSections,
            'subjects' => app(\App\Services\SettingsService::class)->subjectNames($this->branchId()),
            'employmentTypes' => collect(self::EMPLOYMENT_TYPES)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
        ];
    }

    private function historyFor(StaffMember $m): array
    {
        return AuditLog::where('model_type', StaffMember::class)
            ->where('model_id', $m->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'description' => $a->description,
                'created_at' => $a->created_at->format('d M Y, h:i A'),
                'user_name' => $a->user?->name,
            ])->all();
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'father_name' => 'nullable|string|max:120',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'gender' => 'required|in:male,female',
            'cnic' => ['nullable', 'string', 'max:20', 'regex:/^\d{5}-\d{7}-\d{1}$/'],
            'phone' => 'nullable|string|max:30',
            'whatsapp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
            'emergency_contact' => 'nullable|string|max:30',
            'designation' => 'required|string|max:80',
            'department' => 'required|in:teaching,admin,support',
            'joining_date' => 'required|date|before_or_equal:today',
            'employment_type' => 'nullable|in:full_time,part_time,contract',
            'status' => 'nullable|in:active,on_leave,left',
            'subjects' => 'nullable|array',
            'subjects.*' => 'nullable|string|max:80',
            'class_teacher_class' => ['nullable', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'class_teacher_section' => ['nullable', 'string', Rule::exists('class_sections', 'section')
                ->where('branch_id', $this->branchId())
                ->where('class', request()->input('class_teacher_class'))],
            'classes_taught' => 'nullable|array',
            'classes_taught.*' => 'nullable|string|max:20',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            // Degrees: a row with ANY field filled must have degree_name + university.
            'degrees' => 'nullable|array',
            'degrees.*.level' => 'nullable|string|max:50',
            'degrees.*.degree_name' => 'nullable|string|max:150|required_with:degrees.*.university,degrees.*.passing_year,degrees.*.marks_grade,degrees.*.level',
            'degrees.*.university' => 'nullable|string|max:150|required_with:degrees.*.degree_name,degrees.*.passing_year,degrees.*.marks_grade,degrees.*.level',
            'degrees.*.passing_year' => 'nullable|integer|min:1950|max:'.((int) now()->format('Y') + 1),
            'degrees.*.marks_grade' => 'nullable|string|max:50',
            // Documents: {type, file} rows.
            'documents' => 'nullable|array',
            'documents.*.type' => 'nullable|in:cnic,degree,experience,other',
            'documents.*.file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ];
    }

    private function storePhoto(Request $request): ?string
    {
        $file = $request->file('photo');
        if (! $file || ! $file->isValid()) {
            return null;
        }
        // Random filename, under storage/app (never web root, never executable).
        return $file->store('staff-photos', 'local');
    }

    /** Validate + store document uploads; returns rows to insert. */
    private function handleDocumentUploads(Request $request, StaffMember $staff): array
    {
        $rows = [];
        $docs = $request->input('documents', []);
        if (! is_array($docs)) {
            return $rows;
        }
        foreach ($docs as $i => $row) {
            $file = $request->file("documents.{$i}.file");
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, self::DOC_EXTS, true)
                || ! in_array($file->getMimeType(), self::DOC_MIMES, true)) {
                abort(422, 'Document: only PDF, JPG or PNG files are allowed.');
            }
            $rows[] = [
                'staff_member_id' => $staff->id,
                'type' => in_array($row['type'] ?? null, array_keys(StaffDocument::TYPES), true) ? $row['type'] : 'other',
                'original_name' => $file->getClientOriginalName(),
                'stored_path' => $file->store('staff-documents', 'local'),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }

        return $rows;
    }

    private function saveDegrees(StaffMember $staff, array $degrees): void
    {
        $sort = 0;
        foreach ($degrees as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (empty($row['degree_name']) && empty($row['university'])) {
                continue; // blank row — skip.
            }
            StaffDegree::create([
                'staff_member_id' => $staff->id,
                'level' => $row['level'] ?? null,
                'degree_name' => $row['degree_name'],
                'university' => $row['university'],
                'passing_year' => $row['passing_year'] ?? null,
                'marks_grade' => $row['marks_grade'] ?? null,
                'sort_order' => $sort++,
            ]);
        }
    }

    public function index(Request $request): Response
    {
        Gate::authorize('view_staff');
        $filters = $request->only(['search', 'department', 'designation', 'status', 'gender']);

        $q = StaffMember::query();
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('cnic', 'like', $s)
                ->orWhere('phone', 'like', $s)
                ->orWhere('designation', 'like', $s));
        }
        if (! empty($filters['department'])) {
            $q->where('department', $filters['department']);
        }
        if (! empty($filters['designation'])) {
            $q->where('designation', $filters['designation']);
        }
        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }
        if (! empty($filters['gender'])) {
            $q->where('gender', $filters['gender']);
        }

        $rows = $q->orderBy('name')->paginate(20)->through(fn ($m) => $this->serializeList($m));
        $rows->appends($filters);

        return Inertia::render('Staff/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'departments' => self::DEPARTMENTS,
                'designations' => self::DESIGNATIONS,
                'statuses' => self::STATUSES,
            ],
            'can' => ['manage' => auth()->user()->can('manage_staff')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('manage_staff');

        return Inertia::render('Staff/Create', array_merge(
            ['staff' => null],
            $this->formProps(),
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_staff');
        $data = $request->validate($this->rules());
        $photoPath = $this->storePhoto($request);

        $staff = StaffMember::create(array_merge(
            collect($data)->except(['photo', 'degrees', 'documents'])->all(),
            [
                // branch_id NEVER comes from the request — a crafted value is ignored.
                'branch_id' => $this->branchId(),
                'staff_code' => NumberGenerator::nextStaffCode($this->branchId()),
                'employment_type' => $data['employment_type'] ?? 'full_time',
                'status' => $data['status'] ?? 'active',
                'photo_path' => $photoPath,
            ]
        ));
        $this->saveDegrees($staff, $request->input('degrees', []));
        foreach ($this->handleDocumentUploads($request, $staff) as $row) {
            StaffDocument::create($row);
        }

        AuditLog::record('staff_created', "Staff {$staff->staff_code} created — {$staff->name} ({$staff->designation})", $staff->branch_id, $staff);

        return redirect()->route('staff.show', $staff)
            ->with('success', "Staff {$staff->staff_code} created.");
    }

    /**
     * Own-profile rule (server-side): a user WITHOUT view_staff may open
     * this page ONLY when staff.email matches their own email.
     */
    public function show(Request $request, StaffMember $staff): Response
    {
        $user = auth()->user();
        if (! $user->can('view_staff')) {
            $own = $staff->email && $user->email
                && strtolower(trim($staff->email)) === strtolower(trim($user->email));
            abort_unless($own, 403);
        }
        $staff->load(['degrees', 'documents']);

        // ?month=YYYY-MM, validated; anything else falls back to the
        // current month (never a 500, never another month's data).
        $month = $request->query('month');
        if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = now()->format('Y-m');
        }
        $monthRows = StaffAttendance::where('staff_member_id', $staff->id)
            ->where('date', 'like', $month.'%')->get();
        // History is that month's rows only (not the last 60 rows of any
        // month), most recent first.
        $history = StaffAttendance::where('staff_member_id', $staff->id)
            ->where('date', 'like', $month.'%')
            ->orderByDesc('date')->get();

        return Inertia::render('Staff/Show', [
            'staff' => $this->serializeShow($staff),
            'attendance_summary' => [
                'month' => $month,
                'present' => $monthRows->where('status', 'present')->count(),
                'absent' => $monthRows->where('status', 'absent')->count(),
                'leave' => $monthRows->where('status', 'leave')->count(),
                'late' => $monthRows->where('status', 'late')->count(),
                'total_days' => $monthRows->count(),
            ],
            'attendance_history' => $history->map(fn ($a) => [
                'date' => $a->date->format('Y-m-d'),
                'date_label' => $a->date->format('d M Y'),
                'status' => $a->status,
                'remarks' => $a->remarks,
            ])->values()->all(),
            'history' => $this->historyFor($staff),
            'can' => [
                'manage' => $user->can('manage_staff'),
                'mark_attendance' => $user->can('mark_attendance'),
            ],
        ]);
    }

    /** Any authenticated user: jump to their own staff profile, else the list. */
    public function profile(): RedirectResponse
    {
        $user = auth()->user();
        $staff = StaffMember::where('email', $user->email)->first();
        if ($staff) {
            return redirect()->route('staff.show', $staff);
        }

        return redirect()->route('staff.index');
    }

    public function edit(StaffMember $staff): Response
    {
        Gate::authorize('manage_staff');
        $staff->load(['degrees', 'documents']);

        return Inertia::render('Staff/Edit', array_merge(
            ['staff' => $this->serializeForm($staff)],
            $this->formProps(),
        ));
    }

    public function update(Request $request, StaffMember $staff): RedirectResponse
    {
        Gate::authorize('manage_staff');
        $data = $request->validate($this->rules());

        $updates = collect($data)->except(['photo', 'degrees', 'documents'])->all();
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $newPath = $this->storePhoto($request);
            if ($newPath) {
                if ($staff->photo_path) {
                    Storage::disk('local')->delete($staff->photo_path);
                }
                $updates['photo_path'] = $newPath;
            }
        }
        $staff->update($updates);

        // Degrees are re-submitted whole from the form — replace them.
        $staff->degrees()->delete();
        $this->saveDegrees($staff, $request->input('degrees', []));
        // New documents are appended; existing ones stay (no delete endpoint).
        foreach ($this->handleDocumentUploads($request, $staff) as $row) {
            StaffDocument::create($row);
        }

        AuditLog::record('staff_updated', "Staff {$staff->staff_code} ({$staff->name}) updated", $staff->branch_id, $staff);

        return redirect()->route('staff.show', $staff)
            ->with('success', "Staff {$staff->staff_code} updated.");
    }

    public function destroy(StaffMember $staff): RedirectResponse
    {
        Gate::authorize('manage_staff');
        AuditLog::record('staff_deleted', "Staff {$staff->staff_code} ({$staff->name}) deleted", $staff->branch_id, $staff);
        $staff->delete();

        return redirect()->route('staff.index')->with('success', 'Staff deleted.');
    }

    /** Staff leaves — reason is required and shown in the audit history. */
    public function cancel(Request $request, StaffMember $staff): RedirectResponse
    {
        Gate::authorize('manage_staff');
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $staff->update(['status' => 'left']);
        AuditLog::record('staff_cancelled', "Staff {$staff->staff_code} ({$staff->name}) marked as Left — {$data['reason']}", $staff->branch_id, $staff, ['reason' => $data['reason']]);

        return redirect()->route('staff.show', $staff)
            ->with('success', 'Staff marked as Left.');
    }

    public function downloadDocument(StaffMember $staff, StaffDocument $document): StreamedResponse
    {
        Gate::authorize('view_staff');
        abort_if($document->staff_member_id !== $staff->id, 404);
        abort_if(! $document->stored_path || ! Storage::disk('local')->exists($document->stored_path), 404);

        return Storage::disk('local')->download($document->stored_path, $document->original_name);
    }

    /**
     * Staff photo (storage/app is NOT web-accessible, so photos are served
     * through this route — same access rule as show(): view_staff, or the
     * staff member themself by email match). Additive helper route so the
     * photo_url in the contract actually resolves.
     */
    public function photo(StaffMember $staff): StreamedResponse
    {
        $user = auth()->user();
        if (! $user->can('view_staff')) {
            $own = $staff->email && $user->email
                && strtolower(trim($staff->email)) === strtolower(trim($user->email));
            abort_unless($own, 403);
        }
        abort_if(! $staff->photo_path || ! Storage::disk('local')->exists($staff->photo_path), 404);

        return Storage::disk('local')->download($staff->photo_path);
    }
}
