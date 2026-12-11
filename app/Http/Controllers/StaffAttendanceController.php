<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Support\CurrentBranch;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 4 — Staff attendance.
 *
 * Daily marking is an upsert on the unique (branch, staff, date) key —
 * re-saving a day updates the row, never duplicates it. Cross-branch
 * staff ids in the payload 404 (BranchScope on the lookup).
 */
class StaffAttendanceController extends Controller
{
    public const STATUSES = ['present', 'absent', 'leave', 'late'];

    private function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()->branch_id);
    }

    public function index(Request $request): Response
    {
        Gate::authorize('view_staff');

        $date = $request->query('date', now()->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $date = now()->toDateString();
        }
        $filters = [
            'date' => $date,
            'department' => $request->query('department'),
            'status' => $request->query('status'),
        ];

        $q = StaffMember::active()
            ->with(['attendances' => fn ($a) => $a->whereDate('date', $date)])
            ->orderBy('name');
        if (! empty($filters['department'])) {
            $q->where('department', $filters['department']);
        }
        if (! empty($filters['status']) && $filters['status'] !== 'not_marked') {
            $q->whereHas('attendances', fn ($a) => $a->whereDate('date', $date)->where('status', $filters['status']));
        } elseif (($filters['status'] ?? null) === 'not_marked') {
            $q->whereDoesntHave('attendances', fn ($a) => $a->whereDate('date', $date));
        }

        $staff = $q->get();
        $rows = $staff->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'designation' => $m->designation,
            'department' => $m->department,
            'photo_url' => $m->photo_path ? route('staff.photo', $m) : null,
            'status' => $m->attendances->first()?->status,
        ])->values()->all();

        // Strict counts: present is ONLY status=present (late is separate),
        // so present + absent + leave + late + not_marked = total.
        // (DashboardService counts present+late together for its own strip
        // — that locked identity is untouched; see the test.)
        $marked = $staff->map(fn ($m) => $m->attendances->first()?->status);
        $summary = [
            'present' => $marked->where(fn ($s) => $s === 'present')->count(),
            'absent' => $marked->where(fn ($s) => $s === 'absent')->count(),
            'leave' => $marked->where(fn ($s) => $s === 'leave')->count(),
            'late' => $marked->where(fn ($s) => $s === 'late')->count(),
            'not_marked' => $marked->where(fn ($s) => $s === null)->count(),
            'total' => $staff->count(),
        ];

        return Inertia::render('Staff/Attendance/Index', [
            'date' => $date,
            'staff' => $rows,
            'summary' => $summary,
            'departments' => collect(StaffController::DEPARTMENTS)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('mark_attendance');

        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'statuses' => 'required|array',
            'statuses.*.staff_member_id' => 'required|integer',
            'statuses.*.status' => 'required|in:present,absent,leave,late',
            'statuses.*.remarks' => 'nullable|string|max:255',
        ]);

        $count = 0;
        foreach ($data['statuses'] as $row) {
            // Branch-scoped lookup: an id from another branch 404s.
            $member = StaffMember::findOrFail((int) $row['staff_member_id']);
            // whereDate, NOT updateOrCreate(['date' => ...]): Eloquent's
            // date cast stores 'Y-m-d 00:00:00', so a plain where('date',
            // 'Y-m-d') lookup misses the existing row and the upsert
            // would hit the unique (branch, staff, date) key instead of
            // updating. Explicit find-then-save is idempotent.
            $existing = StaffAttendance::where('branch_id', $this->branchId())
                ->where('staff_member_id', $member->id)
                ->whereDate('date', $data['date'])
                ->first();
            if ($existing) {
                $existing->update([
                    'status' => $row['status'],
                    'remarks' => $row['remarks'] ?? null,
                ]);
            } else {
                StaffAttendance::create([
                    'branch_id' => $this->branchId(),
                    'staff_member_id' => $member->id,
                    'date' => $data['date'],
                    'status' => $row['status'],
                    'remarks' => $row['remarks'] ?? null,
                ]);
            }
            $count++;
        }

        AuditLog::record(
            'staff_attendance_marked',
            "Staff attendance marked for {$count} staff on ".Carbon::parse($data['date'])->format('d M Y'),
            $this->branchId()
        );

        return redirect()->route('staff.attendance.index', ['date' => $data['date']])
            ->with('success', "Attendance saved for {$count} staff.");
    }

    public function monthly(Request $request): Response
    {
        Gate::authorize('view_staff');

        $month = $request->query('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', (string) $month)) {
            $month = now()->format('Y-m');
        }
        $department = $request->query('department');
        $selectedId = $request->query('staff_id');

        $q = StaffMember::active()->orderBy('name');
        if (! empty($department)) {
            $q->where('department', $department);
        }
        $staff = $q->get();

        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $rows = $staff->map(function ($m) use ($month) {
            $att = StaffAttendance::where('staff_member_id', $m->id)
                ->where('date', 'like', $month.'%')->get();

            return [
                'staff_id' => $m->id,
                'name' => $m->name,
                'designation' => $m->designation,
                'present' => $att->where('status', 'present')->count(),
                'absent' => $att->where('status', 'absent')->count(),
                'leave' => $att->where('status', 'leave')->count(),
                'late' => $att->where('status', 'late')->count(),
                'total_days' => $att->count(),
            ];
        })->values()->all();

        $selected = null;
        if ($selectedId) {
            $member = StaffMember::active()->find($selectedId);
            if ($member) {
                $att = StaffAttendance::where('staff_member_id', $member->id)
                    ->where('date', 'like', $month.'%')
                    ->get()->keyBy(fn ($a) => $a->date->format('Y-m-d'));
                $lastDay = $month === now()->format('Y-m') ? (int) now()->format('d') : (int) $end->format('d');
                $days = [];
                for ($d = 1; $d <= $lastDay; $d++) {
                    $date = $start->copy()->day($d);
                    $row = $att->get($date->format('Y-m-d'));
                    $days[] = [
                        'date' => $date->format('Y-m-d'),
                        'date_label' => $date->format('d M Y'),
                        'status' => $row?->status,
                    ];
                }
                $selected = [
                    'staff' => ['id' => $member->id, 'name' => $member->name],
                    'days' => $days,
                ];
            }
        }

        return Inertia::render('Staff/Attendance/Monthly', [
            'month' => $month,
            'departments' => collect(StaffController::DEPARTMENTS)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'rows' => $rows,
            'selected' => $selected,
        ]);
    }
}
