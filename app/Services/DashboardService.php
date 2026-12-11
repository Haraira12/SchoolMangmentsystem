<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\FollowUp;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Every dashboard number comes from the database — nothing is hardcoded.
 * Locked identities (a mismatch is a bug):
 *   paid + unpaid = total vouchers (for the month)
 *   collected + pending = total due
 */
class DashboardService
{
    public function currentMonth(): string
    {
        return now()->format('Y-m');
    }

    /** Month labels for the last 6 months, oldest first. */
    public function lastSixMonths(): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[] = now()->copy()->subMonths($i)->format('Y-m');
        }

        return $months;
    }

    public function summary(): array
    {
        $month = $this->currentMonth();
        $today = now()->toDateString();

        $students = Student::admitted();
        $totalStudents = (clone $students)->count();
        $male = (clone $students)->where('gender', 'male')->count();
        $female = (clone $students)->where('gender', 'female')->count();

        $vouchers = FeeVoucher::posted()->where('month', $month);
        $totalDue = (clone $vouchers)->sum('total_due');
        $collected = (clone $vouchers)->sum('paid_amount');
        $pending = $totalDue - $collected;
        $paidCount = (clone $vouchers)->where('status', 'paid')->count();
        $partialCount = (clone $vouchers)->where('status', 'partial')->count();
        $unpaidCount = (clone $vouchers)->where('status', 'unpaid')->count();
        // "Paid" for the card = students who paid something; "remaining" =
        // vouchers with anything still due. paid + remaining = total.
        $paidStudents = $paidCount + $partialCount;
        $remainingStudents = $unpaidCount + $partialCount;
        $voucherTotal = (clone $vouchers)->count();

        $staff = StaffMember::active();
        $totalStaff = (clone $staff)->count();
        $teaching = (clone $staff)->where('department', 'teaching')->count();
        $admin = (clone $staff)->where('department', 'admin')->count();
        $support = (clone $staff)->where('department', 'support')->count();
        $staffMale = (clone $staff)->where('gender', 'male')->count();
        $staffFemale = (clone $staff)->where('gender', 'female')->count();

        $att = StaffAttendance::whereDate('date', $today);
        $present = (clone $att)->whereIn('status', ['present', 'late'])->count();
        $absent = (clone $att)->where('status', 'absent')->count();
        $leave = (clone $att)->where('status', 'leave')->count();
        $late = (clone $att)->where('status', 'late')->count();
        $notMarked = $totalStaff - $present - $absent - $leave;

        return [
            'month' => $month,
            'month_label' => now()->format('F Y'),
            'students' => [
                'total' => $totalStudents,
                'male' => $male,
                'female' => $female,
            ],
            'fees' => [
                'collected' => (int) $collected,
                'pending' => (int) $pending,
                'total_due' => (int) $totalDue,
                'paid_count' => $paidCount,
                'partial_count' => $partialCount,
                'unpaid_count' => $unpaidCount,
                'paid_students' => $paidStudents,
                'remaining_students' => $remainingStudents,
                'voucher_total' => $voucherTotal,
            ],
            'staff' => [
                'total' => $totalStaff,
                'teaching' => $teaching,
                'admin' => $admin,
                'support' => $support,
                'male' => $staffMale,
                'female' => $staffFemale,
            ],
            'attendance' => [
                'date' => $today,
                'present' => $present,
                'absent' => $absent,
                'leave' => $leave,
                'late' => $late,
                'not_marked' => max(0, $notMarked),
            ],
        ];
    }

    public function graphs(): array
    {
        $s = $this->summary();
        $months = $this->lastSixMonths();

        // Monthly collection trend — from actual payments (paid_at month).
        $trend = [];
        foreach ($months as $m) {
            $start = Carbon::createFromFormat('Y-m', $m)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $trend[] = [
                'month' => $m,
                'label' => $start->format('M'),
                'collected' => (int) FeePayment::active()->whereBetween('paid_at', [$start, $end])->sum('amount'),
            ];
        }

        // Class-wise admitted students (unallocated students excluded —
        // they have no class yet).
        $classes = Student::admitted()
            ->whereNotNull('class')
            ->selectRaw('class, COUNT(*) as total')
            ->groupBy('class')
            ->orderByRaw('CAST(class AS INTEGER)')
            ->get()
            ->map(fn ($r) => ['class' => $r->class, 'total' => (int) $r->total])
            ->values()
            ->all();

        return [
            'gender' => [
                ['label' => 'Male', 'value' => $s['students']['male']],
                ['label' => 'Female', 'value' => $s['students']['female']],
            ],
            'fees' => [
                ['label' => 'Collected', 'value' => $s['fees']['collected']],
                ['label' => 'Pending', 'value' => $s['fees']['pending']],
            ],
            'trend' => $trend,
            'classes' => $classes,
        ];
    }

    public function tables(): array
    {
        $month = $this->currentMonth();
        $today = now()->toDateString();

        // Class-wise fee table (current month). Unallocated students
        // (class NULL — Step 5 Allocate) are excluded: they have no
        // class row to belong to.
        $classFee = FeeVoucher::posted()->with('student:id,class,section')
            ->where('month', $month)
            ->whereHas('student', fn ($s) => $s->whereNotNull('class'))
            ->get()
            ->groupBy(fn ($v) => $v->student->class.'-'.$v->student->section)
            ->map(function ($vouchers, $key) {
                [$class, $section] = explode('-', $key);
                $total = $vouchers->count();
                $paid = $vouchers->where('status', 'paid')->count();
                $partial = $vouchers->where('status', 'partial')->count();
                $unpaid = $vouchers->where('status', 'unpaid')->count();

                return [
                    'class' => $class,
                    'section' => $section,
                    'total' => $total,
                    'paid' => $paid,
                    'partial' => $partial,
                    'pending' => $unpaid + $partial,
                    'collected' => (int) $vouchers->sum('paid_amount'),
                    'pending_amount' => (int) $vouchers->sum(fn ($v) => $v->remaining),
                    'total_due' => (int) $vouchers->sum('total_due'),
                ];
            })
            ->sortBy(fn ($r) => [(int) $r['class'], $r['section']])
            ->values()
            ->all();

        // Today's attendance list.
        $attendance = StaffMember::active()
            ->with(['attendances' => fn ($q) => $q->whereDate('date', $today)])
            ->orderBy('name')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'staff_code' => $m->staff_code,
                'name' => $m->name,
                'designation' => $m->designation,
                'department' => $m->department,
                'status' => $m->attendances->first()?->status ?? 'not_marked',
            ])
            ->values()
            ->all();

        // Step 9: Notification Settings can turn follow-up alerts off
        // (honest empty list; dashboard totals are unaffected).
        $followUpAlerts = app(SettingsService::class)
            ->notificationSettingsProp()['followUpAlerts'];

        // Follow-ups due (pending, due today or overdue) — student
        // follow-ups plus pending inquiry follow-ups (type labelled).
        $followUps = FollowUp::pending()
            ->whereDate('due_date', '<=', $today)
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn ($f) => [
                'id' => 'fu-'.$f->id,
                'type' => 'Follow-up',
                'url' => route('dashboard.students', ['search' => $f->contact_name]),
                'contact_name' => $f->contact_name,
                'contact_phone' => $f->contact_phone,
                'title' => $f->title,
                'due_date' => $f->due_date->format('d M Y'),
                'due_sort' => $f->due_date->format('Y-m-d'),
                'is_overdue' => $f->due_date->lt(now()->startOfDay()),
            ])
            ->values()
            ->toBase();

        $inquiryFollowUps = \App\Models\InquiryFollowUp::with('inquiry:id,enquiry_no,student_name,phone,status')
            ->whereDate('due_date', '<=', $today)
            ->whereHas('inquiry', fn ($q) => $q->whereIn('status', ['new', 'contacted', 'visited']))
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn ($f) => [
                'id' => 'iq-'.$f->id,
                'type' => 'Inquiry',
                'url' => route('students.inquiry.show', $f->inquiry_id),
                'contact_name' => $f->inquiry->student_name.' ('.$f->inquiry->enquiry_no.')',
                'contact_phone' => $f->inquiry->phone,
                'title' => $f->note ?: 'Inquiry follow-up',
                'due_date' => $f->due_date->format('d M Y'),
                'due_sort' => $f->due_date->format('Y-m-d'),
                'is_overdue' => $f->due_date->lt(now()->startOfDay()),
            ])
            ->values()
            ->toBase();

        $followUps = $followUpAlerts
            ? $followUps->merge($inquiryFollowUps)
                ->sortBy('due_sort')->take(10)
                ->map(fn ($f) => collect($f)->except('due_sort')->all())
                ->values()->all()
            : [];

        // Recent activity (audit log, current branch).
        $activity = AuditLog::with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'description' => $a->description,
                'user' => $a->user?->name,
                'time' => $a->created_at->diffForHumans(),
            ])
            ->values()
            ->all();

        return [
            'class_fee' => $classFee,
            'attendance' => $attendance,
            'follow_ups' => $followUps,
            'activity' => $activity,
        ];
    }

    public function filterOptions(): array
    {
        return [
            'classes' => Student::admitted()->whereNotNull('class')->distinct()->orderByRaw('CAST(class AS INTEGER)')->pluck('class')->values()->all(),
            'sections' => Student::admitted()->whereNotNull('section')->distinct()->orderBy('section')->pluck('section')->values()->all(),
            'departments' => ['teaching', 'admin', 'support'],
            'months' => $this->lastSixMonths(),
        ];
    }

    // ---- Drill-down lists (paginated, server-side filtered) ----

    public function studentsList(array $filters): LengthAwarePaginator
    {
        $month = $this->currentMonth();
        $q = Student::admitted()->with(['feeVouchers' => fn ($v) => $v->where('month', $month)->where('lifecycle_status', 'posted')]);

        if (! empty($filters['gender'])) {
            $q->where('gender', $filters['gender']);
        }
        if (! empty($filters['class'])) {
            $q->where('class', $filters['class']);
        }
        if (! empty($filters['section'])) {
            $q->where('section', $filters['section']);
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('admission_no', 'like', $s)
                ->orWhere('roll_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s));
        }

        return $q->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')->orderBy('roll_no')
            ->paginate(15)
            ->through(fn ($st) => [
                'id' => $st->id,
                'admission_no' => $st->admission_no,
                'roll_no' => $st->roll_no,
                'name' => $st->name,
                'gender' => $st->gender,
                'class' => $st->class,
                'section' => $st->section,
                'guardian_phone' => $st->guardian_phone,
                'fee_status' => $st->feeVouchers->first()?->status,
                'fee_due' => $st->feeVouchers->first()?->total_due,
                'fee_paid' => $st->feeVouchers->first()?->paid_amount,
                'fee_remaining' => $st->feeVouchers->first()?->remaining,
            ]);
    }

    /** Returns ['rows' => paginator, 'summary' => [...]] — summary is computed from the same filtered set. */
    public function feesList(array $filters): array
    {
        $month = $filters['month'] ?? $this->currentMonth();
        $q = FeeVoucher::posted()->with('student:id,name,admission_no,roll_no,class,section,guardian_phone')
            ->where('month', $month);

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'paid') {
                $q->where('status', 'paid');
            } elseif ($filters['status'] === 'remaining') {
                $q->whereIn('status', ['unpaid', 'partial']);
            } else {
                $q->where('status', $filters['status']);
            }
        }
        if (! empty($filters['class'])) {
            $q->whereHas('student', fn ($s) => $s->where('class', $filters['class']));
        }
        if (! empty($filters['section'])) {
            $q->whereHas('student', fn ($s) => $s->where('section', $filters['section']));
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('voucher_no', 'like', $s)
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', $s)
                    ->orWhere('admission_no', 'like', $s)
                    ->orWhere('roll_no', 'like', $s)));
        }

        $p = $q->orderByRaw('CAST((SELECT class FROM students WHERE students.id = fee_vouchers.student_id) AS INTEGER)')
            ->orderBy('id')
            ->paginate(15);

        // Summary for the same filtered set (recomputed server-side).
        $base = FeeVoucher::posted()->where('month', $month);
        if (! empty($filters['class'])) {
            $base->whereHas('student', fn ($s) => $s->where('class', $filters['class']));
        }
        if (! empty($filters['section'])) {
            $base->whereHas('student', fn ($s) => $s->where('section', $filters['section']));
        }
        $totalDue = (clone $base)->sum('total_due');
        $collected = (clone $base)->sum('paid_amount');
        $paidCount = (clone $base)->where('status', 'paid')->count();
        $remainingCount = (clone $base)->whereIn('status', ['unpaid', 'partial'])->count();

        $p->through(fn ($v) => [
            'id' => $v->id,
            'voucher_no' => $v->voucher_no,
            'month' => $v->month,
            'student' => $v->student->name,
            'admission_no' => $v->student->admission_no,
            'roll_no' => $v->student->roll_no,
            'class' => $v->student->class,
            'section' => $v->student->section,
            'fee_amount' => $v->total_due,
            'paid' => $v->paid_amount,
            'remaining' => $v->remaining,
            'status' => $v->status,
            'due_date' => $v->due_date?->format('d M Y'),
        ]);

        $p->appends($filters);

        return [
            'rows' => $p,
            'summary' => [
                'total' => (int) $totalDue,
                'collected' => (int) $collected,
                'pending' => (int) ($totalDue - $collected),
                'paid_count' => $paidCount,
                'remaining_count' => $remainingCount,
                'voucher_total' => $paidCount + $remainingCount,
            ],
        ];
    }

    public function staffList(array $filters): LengthAwarePaginator
    {
        $q = StaffMember::active();

        if (! empty($filters['department'])) {
            $q->where('department', $filters['department']);
        }
        if (! empty($filters['gender'])) {
            $q->where('gender', $filters['gender']);
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('staff_code', 'like', $s)
                ->orWhere('phone', 'like', $s)
                ->orWhere('cnic', 'like', $s));
        }

        return $q->orderBy('name')
            ->paginate(15)
            ->through(fn ($m) => [
                'id' => $m->id,
                'staff_code' => $m->staff_code,
                'name' => $m->name,
                'designation' => $m->designation,
                'department' => $m->department,
                'gender' => $m->gender,
                'phone' => $m->phone,
                'cnic' => $m->cnic,
                'joining_date' => $m->joining_date?->format('d M Y'),
                'status' => $m->status,
            ]);
    }

    public function attendanceList(array $filters): LengthAwarePaginator
    {
        $date = $filters['date'] ?? now()->toDateString();
        $q = StaffMember::active()
            ->with(['attendances' => fn ($a) => $a->whereDate('date', $date)]);

        if (! empty($filters['department'])) {
            $q->where('department', $filters['department']);
        }
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'not_marked') {
                $q->whereDoesntHave('attendances', fn ($a) => $a->whereDate('date', $date));
            } else {
                $q->whereHas('attendances', fn ($a) => $a->whereDate('date', $date)->where('status', $filters['status']));
            }
        }

        return $q->orderBy('name')
            ->paginate(15)
            ->through(fn ($m) => [
                'id' => $m->id,
                'staff_code' => $m->staff_code,
                'name' => $m->name,
                'designation' => $m->designation,
                'department' => $m->department,
                'status' => $m->attendances->first()?->status ?? 'not_marked',
            ]);
    }

    public function search(string $term): array
    {
        $s = '%'.trim($term).'%';
        $month = $this->currentMonth();

        $students = Student::admitted()
            ->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('admission_no', 'like', $s)
                ->orWhere('roll_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s))
            ->limit(5)->get()
            ->map(fn ($st) => [
                'label' => $st->name.' — Class '.$st->class.'-'.$st->section.' • '.$st->admission_no,
                'url' => route('dashboard.students', ['search' => $st->admission_no]),
            ])->all();

        $staff = StaffMember::active()
            ->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('staff_code', 'like', $s)
                ->orWhere('phone', 'like', $s)
                ->orWhere('cnic', 'like', $s)
                ->orWhere('designation', 'like', $s))
            ->limit(5)->get()
            ->map(fn ($m) => [
                'label' => $m->name.' — '.$m->designation.' • '.$m->staff_code,
                'url' => route('staff.show', $m),
            ])->all();

        // Finance results only for roles that may view fees — a teacher
        // searching a voucher/receipt number gets empty groups, never
        // finance data (server-side, not just hidden in the UI).
        $canViewFees = (bool) auth()->user()?->can('view_fees');

        $vouchers = $canViewFees
            ? FeeVoucher::with('student:id,name')
                ->where('voucher_no', 'like', $s)
                ->limit(5)->get()
                ->map(fn ($v) => [
                    'label' => $v->voucher_no.' — '.$v->student->name.' • '.$v->month,
                    'url' => route('fees.vouchers.show', $v),
                ])->all()
            : [];

        $receipts = $canViewFees
            ? FeePayment::with('student:id,name')
                ->where('receipt_no', 'like', $s)
                ->limit(5)->get()
                ->map(fn ($p) => [
                    'label' => $p->receipt_no.' — '.$p->student->name.' • Rs '.number_format($p->amount),
                    'url' => route('fees.collection.receipt', $p),
                ])->all()
            : [];

        // Inquiries + registrations, grouped under Students.
        $inquiries = \App\Models\Inquiry::query()
            ->where(fn ($w) => $w->where('student_name', 'like', $s)
                ->orWhere('enquiry_no', 'like', $s)
                ->orWhere('phone', 'like', $s))
            ->limit(5)->get()
            ->map(fn ($i) => [
                'label' => $i->enquiry_no.' — '.$i->student_name.' • Inquiry ('.$i->status.')',
                'url' => route('students.inquiry.show', $i),
            ])->all();

        $registrations = \App\Models\Registration::query()
            ->where(fn ($w) => $w->where('name', 'like', $s)
                ->orWhere('reg_no', 'like', $s)
                ->orWhere('guardian_phone', 'like', $s))
            ->limit(5)->get()
            ->map(fn ($r) => [
                'label' => $r->reg_no.' — '.$r->name.' • Registration ('.$r->status.')',
                'url' => route('students.registration.show', $r),
            ])->all();

        return [
            'students' => $students,
            'inquiries' => $inquiries,
            'registrations' => $registrations,
            'staff' => $staff,
            'vouchers' => $vouchers,
            'receipts' => $receipts,
        ];
    }
}
