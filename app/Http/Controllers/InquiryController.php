<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClassSection;
use App\Models\Inquiry;
use App\Models\InquiryFollowUp;
use App\Services\NumberGenerator;
use App\Support\CurrentBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Inertia\Inertia;
use Inertia\Response;

class InquiryController extends Controller
{
    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    private function classRule(): Exists
    {
        return Rule::exists('class_sections', 'class')->where('branch_id', $this->branchId());
    }

    private function serialize(Inquiry $inquiry): array
    {
        return [
            'id' => $inquiry->id,
            'enquiry_no' => $inquiry->enquiry_no,
            'student_name' => $inquiry->student_name,
            'father_name' => $inquiry->father_name,
            'date_of_birth' => $inquiry->date_of_birth?->format('Y-m-d'),
            'gender' => $inquiry->gender,
            'class_applying' => $inquiry->class_applying,
            'previous_school' => $inquiry->previous_school,
            'phone' => $inquiry->phone,
            'whatsapp' => $inquiry->whatsapp,
            'email' => $inquiry->email,
            'address' => $inquiry->address,
            'source' => $inquiry->source,
            'remarks' => $inquiry->remarks,
            'follow_up_date' => $inquiry->follow_up_date?->format('Y-m-d'),
            'status' => $inquiry->status,
            'reject_reason' => $inquiry->reject_reason,
            'assigned_to' => $inquiry->assigned_to,
            'assigned_name' => $inquiry->assignedUser?->name,
            'converted_registration_id' => $inquiry->converted_registration_id,
            'created_at' => $inquiry->created_at->format('d M Y'),
        ];
    }

    private function historyFor(Inquiry $inquiry): array
    {
        return AuditLog::where('model_type', Inquiry::class)
            ->where('model_id', $inquiry->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'description' => $a->description,
                'user' => $a->user?->name,
                'changes' => $a->changes,
                'time' => $a->created_at->format('d M Y, h:i A'),
            ])->all();
    }

    public function index(Request $request): Response
    {
        Gate::authorize('view_students');
        $filters = $request->only(['search', 'status', 'source', 'class', 'date']);

        $q = Inquiry::query()->with('assignedUser:id,name');
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('student_name', 'like', $s)
                ->orWhere('enquiry_no', 'like', $s)
                ->orWhere('phone', 'like', $s)
                ->orWhere('father_name', 'like', $s));
        }
        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }
        if (! empty($filters['source'])) {
            $q->where('source', $filters['source']);
        }
        if (! empty($filters['class'])) {
            $q->where('class_applying', $filters['class']);
        }
        if (! empty($filters['date'])) {
            $q->whereDate('created_at', $filters['date']);
        }

        $rows = $q->orderByDesc('created_at')->paginate(20)->through(fn ($i) => $this->serialize($i));
        $rows->appends($filters);

        return Inertia::render('Students/Inquiry/Index', [
            'rows' => $rows,
            'filters' => $filters,
            'options' => [
                'statuses' => Inquiry::STATUSES,
                'sources' => Inquiry::SOURCES,
                'classes' => ClassSection::classesForBranch(),
            ],
            'can' => ['manage' => auth()->user()->can('manage_students')],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('manage_students');

        return Inertia::render('Students/Inquiry/Create', [
            'inquiry' => null,
            'options' => [
                'sources' => Inquiry::SOURCES,
                'classes' => ClassSection::classesForBranch(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage_students');

        $data = $request->validate([
            'student_name' => 'required|string|max:120',
            'father_name' => 'nullable|string|max:120',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'gender' => 'nullable|in:male,female',
            'class_applying' => ['required', 'string', $this->classRule()],
            'previous_school' => 'nullable|string|max:150',
            'phone' => 'required|string|max:30',
            'whatsapp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
            'source' => 'required|in:'.implode(',', Inquiry::SOURCES),
            'remarks' => 'nullable|string',
            'follow_up_date' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $inquiry = Inquiry::create(array_merge($data, [
            'branch_id' => $this->branchId(),
            'enquiry_no' => NumberGenerator::nextEnquiryNo($this->branchId()),
            'status' => 'new',
        ]));

        AuditLog::record('inquiry_created', "Inquiry {$inquiry->enquiry_no} created for {$inquiry->student_name}", $inquiry->branch_id, $inquiry);

        return redirect()->route('students.inquiry.show', $inquiry)
            ->with('success', "Inquiry {$inquiry->enquiry_no} created.");
    }

    public function show(Inquiry $inquiry): Response
    {
        Gate::authorize('view_students');
        $inquiry->load(['assignedUser:id,name', 'followUps.followUpByUser:id,name']);

        return Inertia::render('Students/Inquiry/Show', [
            'inquiry' => $this->serialize($inquiry),
            'follow_ups' => $inquiry->followUps->map(fn ($f) => [
                'id' => $f->id,
                'due_date' => $f->due_date->format('d M Y'),
                'next_date' => $f->next_date?->format('d M Y'),
                'response' => $f->response,
                'note' => $f->note,
                'by' => $f->followUpByUser?->name,
                'created_at' => $f->created_at->format('d M Y, h:i A'),
            ])->values()->all(),
            'history' => $this->historyFor($inquiry),
            'can' => [
                'manage' => auth()->user()->can('manage_students'),
            ],
        ]);
    }

    public function edit(Inquiry $inquiry): Response
    {
        Gate::authorize('manage_students');
        if (in_array($inquiry->status, ['converted', 'rejected'], true)) {
            return redirect()->route('students.inquiry.show', $inquiry)
                ->with('error', 'A '.$inquiry->status.' inquiry can no longer be edited.');
        }

        return Inertia::render('Students/Inquiry/Create', [
            'inquiry' => $this->serialize($inquiry),
            'options' => [
                'sources' => Inquiry::SOURCES,
                'classes' => ClassSection::classesForBranch(),
            ],
        ]);
    }

    public function update(Request $request, Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('manage_students');
        if (in_array($inquiry->status, ['converted', 'rejected'], true)) {
            return redirect()->route('students.inquiry.show', $inquiry)
                ->with('error', 'A '.$inquiry->status.' inquiry can no longer be edited.');
        }

        $data = $request->validate([
            'student_name' => 'required|string|max:120',
            'father_name' => 'nullable|string|max:120',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'gender' => 'nullable|in:male,female',
            'class_applying' => ['required', 'string', $this->classRule()],
            'previous_school' => 'nullable|string|max:150',
            'phone' => 'required|string|max:30',
            'whatsapp' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
            'source' => 'required|in:'.implode(',', Inquiry::SOURCES),
            'remarks' => 'nullable|string',
            'follow_up_date' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $inquiry->update($data);
        AuditLog::record('inquiry_updated', "Inquiry {$inquiry->enquiry_no} updated", $inquiry->branch_id, $inquiry);

        return redirect()->route('students.inquiry.show', $inquiry)
            ->with('success', "Inquiry {$inquiry->enquiry_no} updated.");
    }

    public function destroy(Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('manage_students');
        AuditLog::record('inquiry_deleted', "Inquiry {$inquiry->enquiry_no} ({$inquiry->student_name}) deleted", $inquiry->branch_id, $inquiry);
        $inquiry->delete();

        return redirect()->route('students.inquiry.index')->with('success', 'Inquiry deleted.');
    }

    /** Status change: Contacted / Visited; Reject requires a reason. */
    public function changeStatus(Request $request, Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('manage_students');

        $data = $request->validate([
            'status' => 'required|in:contacted,visited,rejected',
            'reject_reason' => 'required_if:status,rejected|nullable|string|max:1000',
        ]);

        $inquiry->update([
            'status' => $data['status'],
            'reject_reason' => $data['status'] === 'rejected' ? $data['reject_reason'] : $inquiry->reject_reason,
        ]);

        AuditLog::record(
            'inquiry_status_'.$data['status'],
            "Inquiry {$inquiry->enquiry_no} marked as {$data['status']}".($data['status'] === 'rejected' ? ' — '.$data['reject_reason'] : ''),
            $inquiry->branch_id, $inquiry,
            $data['status'] === 'rejected' ? ['reject_reason' => $data['reject_reason']] : null
        );

        return redirect()->route('students.inquiry.show', $inquiry)
            ->with('success', 'Inquiry marked as '.ucfirst($data['status']).'.');
    }

    public function storeFollowUp(Request $request, Inquiry $inquiry): RedirectResponse
    {
        Gate::authorize('manage_students');

        $data = $request->validate([
            'due_date' => 'required|date',
            'next_date' => 'nullable|date|after_or_equal:due_date',
            'response' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:1000',
        ]);

        $followUp = InquiryFollowUp::create(array_merge($data, [
            'branch_id' => $inquiry->branch_id,
            'inquiry_id' => $inquiry->id,
            'follow_up_by' => auth()->id(),
        ]));

        $inquiry->update(['follow_up_date' => $data['next_date'] ?? $data['due_date']]);
        AuditLog::record('inquiry_follow_up', "Follow-up added on inquiry {$inquiry->enquiry_no} (due {$followUp->due_date->format('d M Y')})", $inquiry->branch_id, $inquiry);

        return redirect()->route('students.inquiry.show', $inquiry)
            ->with('success', 'Follow-up added.');
    }
}
