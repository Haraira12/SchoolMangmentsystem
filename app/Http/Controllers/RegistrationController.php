<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\Inquiry;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Services\NumberGenerator;
use App\Support\CurrentBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrationController extends Controller
{
    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    private function classRule(): Exists
    {
        return Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId());
    }

    /** Allowed upload extensions + real MIME types (never trust extension alone). */
    private const ALLOWED_MIMES = ['application/pdf', 'image/jpeg', 'image/png'];
    private const ALLOWED_EXTS = ['pdf', 'jpg', 'jpeg', 'png'];

    private function serialize(Registration $r): array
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

    private function historyFor(Registration $r): array
    {
        $logs = AuditLog::where(function ($q) use ($r) {
            $q->where(fn ($w) => $w->where('model_type', Registration::class)->where('model_id', $r->id));
            if ($r->inquiry_id) {
                $q->orWhere(fn ($w) => $w->where('model_type', Inquiry::class)->where('model_id', $r->inquiry_id));
            }
        })->with('user:id,name')->orderByDesc('created_at')->limit(50)->get();

        return $logs->map(fn ($a) => [
            'id' => $a->id,
            'action' => $a->action,
            'description' => $a->description,
            'user' => $a->user?->name,
            'changes' => $a->changes,
            'time' => $a->created_at->format('d M Y, h:i A'),
        ])->all();
    }

    private function documentsPayload(Registration $r): array
    {
        $existing = $r->documents->keyBy('type');
        $out = [];
        foreach (RegistrationDocument::TYPES as $type => $label) {
            $doc = $existing->get($type);
            $out[] = [
                'type' => $type,
                'label' => $label,
                'status' => $doc?->status ?? 'pending',
                'file_path' => $doc?->file_path,
                'id' => $doc?->id,
            ];
        }

        return $out;
    }

    /** Validate + store document uploads; returns [type => file_path]. */
    private function handleDocumentUploads(Request $request): array
    {
        $paths = [];
        $docs = $request->input('documents', []);
        if (! is_array($docs)) {
            return $paths;
        }
        foreach ($docs as $type => $row) {
            if (! array_key_exists($type, RegistrationDocument::TYPES)) {
                continue;
            }
            $file = $request->file("documents.{$type}.file");
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension());
            if (! in_array($ext, self::ALLOWED_EXTS, true)
                || ! in_array($file->getMimeType(), self::ALLOWED_MIMES, true)) {
                abort(422, "Document {$type}: only PDF, JPG or PNG files are allowed.");
            }
            // Random filename, stored under storage/app (never web root, never executable).
            $paths[$type] = $file->store('registration-documents', 'local');
        }

        return $paths;
    }

    private function saveDocuments(Registration $r, Request $request, array $uploadedPaths): void
    {
        $docs = $request->input('documents', []);
        if (! is_array($docs)) {
            $docs = [];
        }
        foreach (RegistrationDocument::TYPES as $type => $label) {
            $row = $docs[$type] ?? [];
            $status = in_array($row['status'] ?? null, ['received', 'pending'], true) ? $row['status'] : 'pending';
            if (isset($uploadedPaths[$type])) {
                $status = 'received';
            }
            $data = ['status' => $status];
            if (isset($uploadedPaths[$type])) {
                $data['file_path'] = $uploadedPaths[$type];
            }
            RegistrationDocument::updateOrCreate(
                ['registration_id' => $r->id, 'type' => $type],
                array_merge($data, ['branch_id' => $r->branch_id])
            );
        }
    }

    public function index(Request $request): Response
    {
        Gate::authorize('view_students');
        $filters = $request->only(['search', 'status', 'class', 'gender', 'date']);

        $q = Registration::query();
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('reg_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s)
                ->orWhere('guardian_name', 'like', $s));
        }
        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }
        if (! empty($filters['class'])) {
            $q->where('class_applying', $filters['class']);
        }
        if (! empty($filters['gender'])) {
            $q->where('gender', $filters['gender']);
        }
        if (! empty($filters['date'])) {
            $q->whereDate('created_at', $filters['date']);
        }

        $rows = $q->orderByDesc('created_at')->paginate(20)->through(fn ($r) => $this->serialize($r));
        $rows->appends($filters);

        return Inertia::render('Students/Registration/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'statuses' => Registration::STATUSES,
                'classes' => ClassSection::classesForBranch(),
            ],
            'can' => ['manage' => auth()->user()->can('manage_students')],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('manage_students');

        $prefill = null;
        $inquiry = null;
        if ($request->filled('inquiry_id')) {
            $inquiry = Inquiry::find($request->query('inquiry_id'));
            if ($inquiry && $inquiry->status !== 'converted') {
                $prefill = [
                    'inquiry_id' => $inquiry->id,
                    'name' => $inquiry->student_name,
                    'date_of_birth' => $inquiry->date_of_birth?->format('Y-m-d'),
                    'gender' => $inquiry->gender,
                    'address' => $inquiry->address,
                    'guardian_name' => $inquiry->father_name,
                    'guardian_phone' => $inquiry->phone,
                    'whatsapp' => $inquiry->whatsapp,
                    'previous_school' => $inquiry->previous_school,
                    'class_applying' => $inquiry->class_applying,
                ];
            }
        }

        return Inertia::render('Students/Registration/Create', [
            'registration' => null,
            'prefill' => $prefill,
            'inquiry_no' => $inquiry?->enquiry_no,
            'documents' => collect(RegistrationDocument::TYPES)->map(fn ($label, $type) => [
                'type' => $type, 'label' => $label, 'status' => 'pending', 'file_path' => null, 'id' => null,
            ])->values()->all(),
            'options' => [
                'classes' => ClassSection::classesForBranch(),
                'session' => app(\App\Services\SettingsService::class)->schoolProp()['session'],
            ],
        ]);
    }

    private function rules(): array
    {
        return [
            'inquiry_id' => 'nullable|exists:inquiries,id',
            'name' => 'required|string|max:120',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'gender' => 'required|in:male,female',
            'address' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:50',
            'religion' => 'nullable|string|max:50',
            'medium' => 'nullable|in:english,urdu',
            'guardian_name' => 'required|string|max:120',
            'guardian_phone' => 'required|string|max:30',
            'guardian_cnic' => 'nullable|string|max:20',
            'guardian_relation' => 'nullable|string|max:30',
            'guardian_occupation' => 'nullable|string|max:100',
            'whatsapp' => 'nullable|string|max:30',
            'previous_school' => 'nullable|string|max:150',
            'class_applying' => ['required', 'string', $this->classRule()],
            'session' => 'nullable|string|max:20',
            'academic_year' => 'nullable|string|max:20',
            'fee_type' => 'nullable|string|max:30',
            'documents' => 'nullable|array',
            'documents.*.status' => 'nullable|in:received,pending',
            'documents.*.file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_students');
        $data = $request->validate($this->rules());
        $paths = $this->handleDocumentUploads($request);

        $registration = Registration::create(array_merge(
            collect($data)->except(['documents'])->all(),
            [
                'branch_id' => $this->branchId(),
                'reg_no' => NumberGenerator::nextRegNo($this->branchId()),
                'session' => $data['session'] ?? app(\App\Services\SettingsService::class)->schoolProp()['session'],
                'academic_year' => $data['academic_year'] ?? app(\App\Services\SettingsService::class)->schoolProp()['session'],
                'status' => 'registered',
            ]
        ));
        $this->saveDocuments($registration, $request, $paths);

        if ($registration->inquiry_id) {
            $inquiry = Inquiry::find($registration->inquiry_id);
            if ($inquiry && $inquiry->status !== 'converted') {
                $inquiry->update(['status' => 'converted', 'converted_registration_id' => $registration->id]);
                AuditLog::record('inquiry_converted', "Inquiry {$inquiry->enquiry_no} converted to registration {$registration->reg_no}", $inquiry->branch_id, $inquiry);
            }
        }
        AuditLog::record('registration_created', "Registration {$registration->reg_no} created for {$registration->name}", $registration->branch_id, $registration);

        return redirect()->route('students.registration.show', $registration)
            ->with('success', "Registration {$registration->reg_no} created.");
    }

    public function show(Registration $registration): Response
    {
        Gate::authorize('view_students');
        $registration->load(['inquiry', 'documents']);

        return Inertia::render('Students/Registration/Show', [
            'registration' => $this->serialize($registration),
            'documents' => $this->documentsPayload($registration),
            'history' => $this->historyFor($registration),
            'can' => [
                'manage' => auth()->user()->can('manage_students'),
            ],
        ]);
    }

    public function edit(Registration $registration): Response
    {
        Gate::authorize('manage_students');
        $registration->load('documents');

        return Inertia::render('Students/Registration/Create', [
            'registration' => $this->serialize($registration),
            'prefill' => null,
            'inquiry_no' => $registration->inquiry?->enquiry_no,
            'documents' => $this->documentsPayload($registration),
            'options' => [
                'classes' => ClassSection::classesForBranch(),
                'session' => app(\App\Services\SettingsService::class)->schoolProp()['session'],
            ],
        ]);
    }

    public function update(Request $request, Registration $registration): RedirectResponse
    {
        Gate::authorize('manage_students');
        if (in_array($registration->status, ['admitted', 'rejected'], true)) {
            return redirect()->route('students.registration.show', $registration)
                ->with('error', 'A '.$registration->status.' registration can no longer be edited.');
        }

        $data = $request->validate($this->rules());
        $paths = $this->handleDocumentUploads($request);

        $registration->update(collect($data)->except(['documents', 'inquiry_id'])->all());
        $this->saveDocuments($registration, $request, $paths);
        AuditLog::record('registration_updated', "Registration {$registration->reg_no} updated", $registration->branch_id, $registration);

        return redirect()->route('students.registration.show', $registration)
            ->with('success', "Registration {$registration->reg_no} updated.");
    }

    public function destroy(Registration $registration): RedirectResponse
    {
        Gate::authorize('manage_students');
        AuditLog::record('registration_deleted', "Registration {$registration->reg_no} ({$registration->name}) deleted", $registration->branch_id, $registration);
        $registration->delete();

        return redirect()->route('students.registration.index')->with('success', 'Registration deleted.');
    }

    public function sendToAdmission(Registration $registration): RedirectResponse
    {
        Gate::authorize('manage_students');
        if ($registration->status !== 'registered') {
            return redirect()->route('students.registration.show', $registration)
                ->with('error', 'Only a registered application can be sent to Admission.');
        }
        $registration->update(['status' => 'pending_admission']);
        AuditLog::record('registration_sent_to_admission', "Registration {$registration->reg_no} sent to Admission", $registration->branch_id, $registration);

        return redirect()->route('students.admission.index')
            ->with('success', "Registration {$registration->reg_no} is now pending in Admission.");
    }

    /** Cancel / Reject — reason is required and shown on the record. */
    public function reject(Request $request, Registration $registration): RedirectResponse
    {
        Gate::authorize('manage_students');
        $data = $request->validate(['reject_reason' => 'required|string|max:1000']);
        $registration->update(['status' => 'rejected', 'reject_reason' => $data['reject_reason']]);
        AuditLog::record('registration_rejected', "Registration {$registration->reg_no} rejected — {$data['reject_reason']}", $registration->branch_id, $registration, ['reject_reason' => $data['reject_reason']]);

        return redirect()->route('students.registration.show', $registration)
            ->with('success', 'Registration rejected.');
    }

    public function downloadDocument(RegistrationDocument $document): StreamedResponse
    {
        Gate::authorize('view_students');
        abort_if(! $document->file_path || ! Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path);
    }
}
