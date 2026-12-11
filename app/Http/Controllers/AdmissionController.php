<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\Inquiry;
use App\Models\Registration;
use App\Models\Student;
use App\Services\NumberGenerator;
use App\Support\CurrentBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdmissionController extends Controller
{
    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    private function serializeRegistration(Registration $r): array
    {
        return [
            'id' => $r->id,
            'reg_no' => $r->reg_no,
            'inquiry_id' => $r->inquiry_id,
            'inquiry_no' => $r->inquiry?->enquiry_no,
            'student_id' => $r->student_id,
            'name' => $r->name,
            'date_of_birth' => $r->date_of_birth?->format('Y-m-d'),
            'gender' => $r->gender,
            'address' => $r->address,
            'category' => $r->category,
            'religion' => $r->religion,
            'medium' => $r->medium,
            'guardian_name' => $r->guardian_name,
            'guardian_phone' => $r->guardian_phone,
            'guardian_cnic' => $r->guardian_cnic,
            'guardian_relation' => $r->guardian_relation,
            'guardian_occupation' => $r->guardian_occupation,
            'whatsapp' => $r->whatsapp,
            'previous_school' => $r->previous_school,
            'class_applying' => $r->class_applying,
            'session' => $r->session,
            'academic_year' => $r->academic_year,
            'fee_type' => $r->fee_type,
            'status' => $r->status,
            'reject_reason' => $r->reject_reason,
            'created_at' => $r->created_at->format('d M Y'),
        ];
    }

    /** Pending Approvals list. */
    public function index(Request $request): Response
    {
        Gate::authorize('view_students');
        $filters = $request->only(['search', 'class', 'date']);

        $q = Registration::where('status', 'pending_admission');
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('reg_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s));
        }
        if (! empty($filters['class'])) {
            $q->where('class_applying', $filters['class']);
        }
        if (! empty($filters['date'])) {
            $q->whereDate('created_at', $filters['date']);
        }

        $rows = $q->orderByDesc('created_at')->paginate(20)->through(fn ($r) => $this->serializeRegistration($r));
        $rows->appends($filters);

        return Inertia::render('Students/Admission/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => ['classes' => ClassSection::classesForBranch()],
            'can' => ['admit' => auth()->user()->can('admit_students')],
        ]);
    }

    /** Admission Detail — registration in tabs + Admission Decision section. */
    public function show(Registration $registration): Response
    {
        Gate::authorize('view_students');
        abort_if($registration->status === 'registered', 404, 'This registration has not been sent to Admission yet.');
        $registration->load(['inquiry', 'documents']);

        $classSections = ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->get(['class', 'section', 'capacity'])
            ->map(fn ($cs) => ['class' => $cs->class, 'section' => $cs->section, 'capacity' => $cs->capacity])
            ->all();

        return Inertia::render('Students/Admission/Show', [
            'registration' => $this->serializeRegistration($registration),
            'documents' => $registration->documents->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'status' => $d->status, 'file_path' => $d->file_path,
            ])->values()->all(),
            'class_sections' => $classSections,
            'classes' => ClassSection::classesForBranch(),
            'admission_no_preview' => $registration->status === 'pending_admission'
                ? NumberGenerator::nextAdmissionNo($this->branchId())
                : null,
            'can' => ['admit' => auth()->user()->can('admit_students')],
        ]);
    }

    public function admit(Request $request, Registration $registration): RedirectResponse
    {
        Gate::authorize('admit_students');
        if ($registration->status !== 'pending_admission') {
            return redirect()->route('students.admission.show', $registration)
                ->with('error', 'Only a pending registration can be admitted.');
        }

        $data = $request->validate([
            'class' => ['required', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'section' => ['required', 'string', Rule::exists('class_sections', 'section')
                ->where('branch_id', $this->branchId())->where('class', $request->input('class'))],
            'admission_date' => 'required|date|before_or_equal:today',
        ]);

        $student = DB::transaction(function () use ($registration, $data) {
            $branchId = $this->branchId();
            $student = Student::create([
                'branch_id' => $branchId,
                'registration_id' => $registration->id,
                'admission_no' => NumberGenerator::nextAdmissionNo($branchId),
                'roll_no' => NumberGenerator::nextRollNo($branchId, $data['class'], $data['section']),
                'name' => $registration->name,
                'gender' => $registration->gender,
                'date_of_birth' => $registration->date_of_birth,
                'class' => $data['class'],
                'section' => $data['section'],
                'guardian_name' => $registration->guardian_name,
                'guardian_phone' => $registration->guardian_phone,
                'email' => null,
                'address' => $registration->address,
                'status' => 'admitted',
                'admission_date' => $data['admission_date'],
            ]);
            $registration->update(['status' => 'admitted', 'student_id' => $student->id]);

            return $student;
        });

        AuditLog::record('student_admitted', "Student {$student->name} admitted — {$student->admission_no}, Class {$student->class}-{$student->section}, Roll {$student->roll_no}", $student->branch_id, $student);
        AuditLog::record('registration_admitted', "Registration {$registration->reg_no} admitted as {$student->admission_no}", $registration->branch_id, $registration);

        return redirect()->route('students.admission.profile', $student)
            ->with('success', "Admitted — Admission No. {$student->admission_no}, Roll No. {$student->roll_no}.");
    }

    /** Reject — reason is required and shown on the record. */
    public function reject(Request $request, Registration $registration): RedirectResponse
    {
        Gate::authorize('admit_students');
        if ($registration->status !== 'pending_admission') {
            return redirect()->route('students.admission.show', $registration)
                ->with('error', 'Only a pending registration can be rejected.');
        }
        $data = $request->validate(['reject_reason' => 'required|string|max:1000']);
        $registration->update(['status' => 'rejected', 'reject_reason' => $data['reject_reason']]);
        AuditLog::record('registration_rejected', "Registration {$registration->reg_no} rejected at Admission — {$data['reject_reason']}", $registration->branch_id, $registration, ['reject_reason' => $data['reject_reason']]);

        return redirect()->route('students.admission.index')
            ->with('success', "Registration {$registration->reg_no} rejected.");
    }

    /** Admitted Students list (inside Admission — not a sidebar item). */
    public function admitted(Request $request): Response
    {
        Gate::authorize('view_students');
        $filters = $request->only(['search', 'class', 'section', 'gender', 'status']);

        $q = Student::admitted();
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('admission_no', 'like', $s)
                ->orWhere('roll_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s));
        }
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        if (! empty($filters['section'])) {
            $q->where('section', $filters['section']);
        }
        if (! empty($filters['gender'])) {
            $q->where('gender', $filters['gender']);
        }
        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }

        $rows = $q->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')->orderBy('roll_no')
            ->paginate(20)
            ->through(fn ($st) => [
                'id' => $st->id,
                'admission_no' => $st->admission_no,
                'name' => $st->name,
                'roll_no' => $st->roll_no,
                'class' => $st->class,
                'section' => $st->section,
                'gender' => $st->gender,
                'admission_date' => $st->admission_date?->format('d M Y'),
                'status' => $st->status,
            ]);
        $rows->appends($filters);

        return Inertia::render('Students/Admission/Admitted', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'classes' => ClassSection::classesForBranch(),
                'sections' => ClassSection::query()->distinct()->orderBy('section')->pluck('section')->values()->all(),
            ],
            'can' => ['manage' => auth()->user()->can('manage_students')],
        ]);
    }

    /** Student Profile (tabs). */
    public function profile(Student $student): Response
    {
        Gate::authorize('view_students');
        $student->load(['registration.inquiry', 'registration.documents']);

        // Finance data only for view_fees roles — otherwise fee_summary
        // is null and no voucher/payment numbers leave the server.
        $canViewFees = auth()->user()->can('view_fees');
        $feeSummary = null;
        if ($canViewFees) {
            // Posted vouchers only: drafts/cancelled are not official dues.
            $vouchers = FeeVoucher::posted()->where('student_id', $student->id)->get();
            $payments = FeePayment::where('student_id', $student->id)->orderByDesc('paid_at')->limit(10)->get();
            $feeSummary = [
                'total_due' => (int) $vouchers->sum('total_due'),
                'paid' => (int) $vouchers->sum('paid_amount'),
                'pending' => (int) $vouchers->sum(fn ($v) => $v->remaining),
                'voucher_count' => $vouchers->count(),
                'paid_count' => $vouchers->where('status', 'paid')->count(),
                'pending_count' => $vouchers->whereIn('status', ['unpaid', 'partial'])->count(),
                'recent_payments' => $payments->map(fn ($p) => [
                    'id' => $p->id,
                    'receipt_no' => $p->receipt_no,
                    'amount' => $p->amount,
                    'method' => $p->method,
                    'paid_at' => $p->paid_at?->format('d M Y'),
                    'status' => $p->status ?? 'active',
                    'cancel_reason' => $p->cancel_reason,
                ])->all(),
            ];
        }

        // History timeline: Inquiry → Registration → Admission (audit log).
        $ids = [];
        if ($student->registration_id) {
            $ids[] = [Registration::class, $student->registration_id];
            $inqId = $student->registration->inquiry_id ?? null;
            if ($inqId) {
                $ids[] = [Inquiry::class, $inqId];
            }
        }
        $logs = AuditLog::where(function ($q) use ($student, $ids) {
            $q->where(fn ($w) => $w->where('model_type', Student::class)->where('model_id', $student->id));
            foreach ($ids as [$type, $id]) {
                $q->orWhere(fn ($w) => $w->where('model_type', $type)->where('model_id', $id));
            }
        })->with('user:id,name')->orderByDesc('created_at')->limit(50)->get();

        $history = $logs->map(fn ($a) => [
            'id' => $a->id,
            'action' => $a->action,
            'description' => $a->description,
            'user' => $a->user?->name,
            'changes' => $a->changes,
            'time' => $a->created_at->format('d M Y, h:i A'),
        ])->all();

        $cancelReason = $logs->firstWhere('action', 'admission_cancelled')?->changes['reason'] ?? null;

        $reg = $student->registration;

        return Inertia::render('Students/Admission/Profile', [
            'student' => [
                'id' => $student->id,
                'admission_no' => $student->admission_no,
                'roll_no' => $student->roll_no,
                'name' => $student->name,
                'gender' => $student->gender,
                'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
                'class' => $student->class,
                'section' => $student->section,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'email' => $student->email,
                'address' => $student->address,
                'status' => $student->status,
                'admission_date' => $student->admission_date?->format('Y-m-d'),
            ],
            'registration' => $reg ? $this->serializeRegistration($reg) : null,
            'documents' => $reg?->documents->map(fn ($d) => [
                'id' => $d->id, 'type' => $d->type, 'status' => $d->status, 'file_path' => $d->file_path,
            ])->values()->all() ?? [],
            'fee_summary' => $feeSummary,
            'attendance' => [], // No student-attendance records exist yet — honest empty state.
            'history' => $history,
            'cancel_reason' => $cancelReason,
            'can' => [
                'manage' => auth()->user()->can('manage_students'),
                'view_fees' => $canViewFees,
            ],
        ]);
    }

    public function editStudent(Student $student): Response
    {
        Gate::authorize('manage_students');

        return Inertia::render('Students/Admission/EditStudent', [
            'student' => [
                'id' => $student->id,
                'admission_no' => $student->admission_no,
                'roll_no' => $student->roll_no,
                'name' => $student->name,
                'gender' => $student->gender,
                'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
                'class' => $student->class,
                'section' => $student->section,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'email' => $student->email,
                'address' => $student->address,
                'status' => $student->status,
                'admission_date' => $student->admission_date?->format('Y-m-d'),
            ],
            'class_sections' => ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
                ->get(['class', 'section'])->map(fn ($cs) => ['class' => $cs->class, 'section' => $cs->section])->all(),
            'classes' => ClassSection::classesForBranch(),
        ]);
    }

    public function updateStudent(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manage_students');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'gender' => 'required|in:male,female',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'class' => ['required', 'string', Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId())],
            'section' => ['required', 'string', Rule::exists('class_sections', 'section')
                ->where('branch_id', $this->branchId())->where('class', $request->input('class'))],
            'guardian_name' => 'nullable|string|max:120',
            'guardian_phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
        ]);
        $student->update($data);
        AuditLog::record('student_updated', "Student {$student->admission_no} ({$student->name}) updated", $student->branch_id, $student);

        return redirect()->route('students.admission.profile', $student)
            ->with('success', 'Student profile updated.');
    }

    public function destroyStudent(Student $student): RedirectResponse
    {
        Gate::authorize('manage_students');
        $reg = $student->registration;
        AuditLog::record('student_deleted', "Student {$student->admission_no} ({$student->name}) deleted", $student->branch_id, $student);
        $student->delete();
        if ($reg) {
            $reg->update(['status' => 'pending_admission', 'student_id' => null]);
        }

        return redirect()->route('students.admission.admitted')->with('success', 'Student deleted.');
    }

    /** Cancel admission — reason is required and shown on the profile/history. */
    public function cancelAdmission(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manage_students');
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $reg = $student->registration;
        $student->update(['status' => 'cancelled']);
        if ($reg) {
            $reg->update(['status' => 'registered', 'student_id' => null]);
        }
        AuditLog::record('admission_cancelled', "Admission {$student->admission_no} ({$student->name}) cancelled — {$data['reason']}", $student->branch_id, $student, ['reason' => $data['reason']]);

        return redirect()->route('students.admission.profile', $student)
            ->with('success', 'Admission cancelled.');
    }
}
