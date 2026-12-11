<?php

namespace App\Services;

use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\Inquiry;
use App\Models\MessageLog;
use App\Models\Registration;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Step 8 — Reports & Student Fee Ledger.
 *
 * Every number is a real query on the current branch (BranchScope
 * global scope + explicit branch_id on every query, so a crafted
 * branch_id parameter can never widen the result). Finance reports
 * reconcile with the dashboard identities:
 *   December posted vouchers: collected (paid_amount) + pending = due.
 * The collection report is payment-date based (active payments by
 * paid_at), which is a different cut of the same money.
 */
class ReportService
{
    public const KEYS = [
        'collection', 'defaulters', 'class-fee-summary',
        'staff-attendance', 'student-strength', 'inquiry-admission',
        'messages',
    ];

    /** Reports that also require view_fees on top of view_reports. */
    public const FINANCE_KEYS = ['collection', 'defaulters', 'class-fee-summary'];

    public const TITLES = [
        'collection' => 'Fee Collection Report',
        'defaulters' => 'Fee Defaulters Report',
        'class-fee-summary' => 'Class-wise Fee Summary',
        'staff-attendance' => 'Staff Attendance Report',
        'student-strength' => 'Student Strength Report',
        'inquiry-admission' => 'Inquiry & Admission Report',
        'messages' => 'Message Shares Report',
    ];

    public function __construct(private FeeService $fees) {}

    public function branchId(): int
    {
        return $this->fees->branchId();
    }

    public function assertInBranch(\Illuminate\Database\Eloquent\Model $model): void
    {
        $this->fees->assertInBranch($model);
    }

    public function isFinance(string $key): bool
    {
        return in_array($key, self::FINANCE_KEYS, true);
    }

    // ---- Shared option / filter helpers ----

    /** Last 12 months including current, newest first. */
    public function monthOptions(): array
    {
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $m = now()->copy()->subMonths($i);
            $months[] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
        }

        return $months;
    }

    private function baseOptions(array $extra = []): array
    {
        return array_merge([
            'classes' => $this->fees->classOptions(),
            'sections' => $this->fees->sectionOptions(),
            'months' => $this->monthOptions(),
        ], $extra);
    }

    private function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return ($value === null || $value === '') ? null : (string) $value;
    }

    private function validMonth(mixed $value, bool $allowAll = false): ?string
    {
        $value = $this->clean($value);
        if ($allowAll && $value === 'all') {
            return 'all';
        }

        return ($value && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) ? $value : null;
    }

    private function validDate(mixed $value): ?string
    {
        $value = $this->clean($value);
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value
                ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function card(string $label, int|string $value, ?string $sub = null): array
    {
        return ['label' => $label, 'value' => $value, 'sub' => $sub];
    }

    private function percent(int $part, int $whole): string
    {
        return ($whole > 0 ? number_format($part * 100 / $whole, 1) : '0.0').'%';
    }

    /** Sort key: numeric class first, 'Unallocated' last. */
    private function classSortKey(?string $class, ?string $section): array
    {
        return [
            $class === null ? PHP_INT_MAX : (is_numeric($class) ? (int) $class : PHP_INT_MAX - 1),
            (string) $class,
            (string) $section,
        ];
    }

    /**
     * One report by key. With $export the paginated reports return ALL
     * filtered rows as a plain array (same query, no page limit).
     */
    public function report(string $key, array $input, bool $export = false): array
    {
        return match ($key) {
            'collection' => $this->collection($input, $export),
            'defaulters' => $this->defaulters($input, $export),
            'class-fee-summary' => $this->classFeeSummary($input),
            'staff-attendance' => $this->staffAttendance($input),
            'student-strength' => $this->studentStrength($input),
            'inquiry-admission' => $this->inquiryAdmission($input),
            'messages' => $this->messages($input, $export),
            default => abort(404),
        };
    }

    // ---- a) Fee collection (payment-date based, active payments) ----

    private function collection(array $input, bool $export): array
    {
        $from = $this->validDate($input['from'] ?? null);
        $to = $this->validDate($input['to'] ?? null);
        // from/to override month; month defaults to the current month.
        $month = ($from || $to) ? null : ($this->validMonth($input['month'] ?? null) ?? now()->format('Y-m'));
        $class = $this->clean($input['class'] ?? null);
        $section = $this->clean($input['section'] ?? null);
        $method = $this->clean($input['method'] ?? null);
        $method = in_array($method, ['cash', 'bank', 'card', 'online'], true) ? $method : null;

        if ($month) {
            $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $periodFrom = $start->toDateString();
            $periodTo = $start->copy()->endOfMonth()->toDateString();
            $periodLabel = $start->format('F Y');
        } else {
            $periodFrom = $from ?? $to;
            $periodTo = $to ?? $from;
            if ($periodFrom > $periodTo) {
                [$periodFrom, $periodTo] = [$periodTo, $periodFrom];
            }
            $periodLabel = Carbon::parse($periodFrom)->format('d M Y')
                .' – '.Carbon::parse($periodTo)->format('d M Y');
        }

        $makeQuery = function () use ($periodFrom, $periodTo, $class, $section, $method) {
            $q = FeePayment::query()
                ->where('branch_id', $this->branchId())
                ->active()
                ->whereDate('paid_at', '>=', $periodFrom)
                ->whereDate('paid_at', '<=', $periodTo);
            if ($class) {
                $q->whereHas('student', fn ($s) => $s->where('class', $class));
            }
            if ($section) {
                $q->whereHas('student', fn ($s) => $s->where('section', $section));
            }
            if ($method) {
                $q->where('method', $method);
            }

            return $q;
        };

        $map = fn (FeePayment $p) => [
            'receipt_no' => $p->receipt_no,
            'student_name' => $p->student?->name,
            'admission_no' => $p->student?->admission_no,
            'class' => $p->student?->class,
            'section' => $p->student?->section,
            'roll_no' => $p->student?->roll_no,
            'voucher_no' => $p->voucher?->voucher_no,
            'amount' => (int) $p->amount,
            'method' => $p->method,
            'paid_at' => $p->paid_at?->format('Y-m-d'),
            'collected_by' => $p->collectedBy?->name,
        ];

        $rowsQuery = $makeQuery()->with(['student', 'voucher', 'collectedBy'])
            ->orderByDesc('paid_at')->orderByDesc('id');
        $rows = $export
            ? $rowsQuery->get()->map($map)->all()
            : $rowsQuery->paginate(20)->withQueryString()->through($map);

        $total = (int) $makeQuery()->sum('amount');
        $count = $makeQuery()->count();
        $byMethod = [];
        foreach (['cash', 'bank', 'card', 'online'] as $m) {
            $byMethod[$m] = (int) $makeQuery()->where('method', $m)->sum('amount');
        }
        $summary = [
            $this->card('Total Collected', $total, $periodLabel),
            $this->card('Payments', $count, $periodLabel),
            $this->card('Cash', $byMethod['cash']),
            $this->card('Bank', $byMethod['bank']),
            $this->card('Card', $byMethod['card']),
        ];
        // Legacy 'online' payments exist in seeded data — show the card
        // only when the filtered set actually contains some.
        if ($byMethod['online'] > 0) {
            $summary[] = $this->card('Online', $byMethod['online']);
        }

        // Daily collected totals across the selected period.
        $daily = [];
        foreach ($makeQuery()->get(['paid_at', 'amount']) as $p) {
            $day = $p->paid_at->format('Y-m-d');
            $daily[$day] = ($daily[$day] ?? 0) + (int) $p->amount;
        }
        $chart = [];
        $cursor = Carbon::parse($periodFrom);
        $end = Carbon::parse($periodTo);
        $fillZeros = $cursor->diffInDays($end) <= 92;
        if ($fillZeros) {
            while ($cursor->lte($end)) {
                $chart[] = ['label' => $cursor->format('d M'), 'value' => $daily[$cursor->format('Y-m-d')] ?? 0];
                $cursor->addDay();
            }
        } else {
            ksort($daily);
            foreach ($daily as $day => $value) {
                $chart[] = ['label' => Carbon::parse($day)->format('d M Y'), 'value' => $value];
            }
        }

        return [
            'title' => self::TITLES['collection'],
            'filters' => [
                'from' => $from, 'to' => $to, 'month' => $month,
                'class' => $class, 'section' => $section, 'method' => $method,
            ],
            'options' => $this->baseOptions(['methods' => ['cash', 'bank', 'card', 'online']]),
            'summary' => $summary,
            'chart' => $chart,
            'rows' => $rows,
            'columns' => [
                'receipt_no' => 'Receipt No', 'student_name' => 'Student',
                'admission_no' => 'Admission No', 'class' => 'Class',
                'section' => 'Section', 'roll_no' => 'Roll No',
                'voucher_no' => 'Voucher No', 'amount' => 'Amount (Rs)',
                'method' => 'Method', 'paid_at' => 'Paid At',
                'collected_by' => 'Collected By',
            ],
            'filters_line' => $this->filtersLine([
                'Period' => $periodLabel, 'Class' => $class,
                'Section' => $section, 'Method' => $method ? ucfirst($method) : null,
            ]),
        ];
    }

    // ---- b) Defaulters (posted vouchers with remaining > 0) ----

    private function defaulters(array $input, bool $export): array
    {
        $month = $this->validMonth($input['month'] ?? null, allowAll: true) ?? now()->format('Y-m');
        $class = $this->clean($input['class'] ?? null);
        $section = $this->clean($input['section'] ?? null);
        $search = $this->clean($input['search'] ?? null);

        $makeQuery = function () use ($month, $class, $section, $search) {
            $q = FeeVoucher::query()
                ->where('branch_id', $this->branchId())
                ->posted()
                ->whereRaw('total_due > paid_amount');
            if ($month !== 'all') {
                $q->where('month', $month);
            }
            if ($class) {
                $q->whereHas('student', fn ($s) => $s->where('class', $class));
            }
            if ($section) {
                $q->whereHas('student', fn ($s) => $s->where('section', $section));
            }
            if ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w->where('voucher_no', 'like', $like)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $like)
                        ->orWhere('admission_no', 'like', $like)
                        ->orWhere('guardian_name', 'like', $like)
                        ->orWhere('guardian_phone', 'like', $like)));
            }

            return $q;
        };

        $today = now()->startOfDay();
        $map = fn (FeeVoucher $v) => [
            'student_id' => $v->student_id,
            'student_name' => $v->student?->name,
            'admission_no' => $v->student?->admission_no,
            'class' => $v->student?->class,
            'section' => $v->student?->section,
            'roll_no' => $v->student?->roll_no,
            'guardian_name' => $v->student?->guardian_name,
            'guardian_phone' => $v->student?->guardian_phone,
            'voucher_no' => $v->voucher_no,
            'month' => $v->month,
            'total_due' => (int) $v->total_due,
            'paid_amount' => (int) $v->paid_amount,
            'remaining' => (int) $v->total_due - (int) $v->paid_amount,
            'due_date' => $v->due_date?->format('Y-m-d'),
            'days_overdue' => $v->due_date
                ? max(0, (int) round($v->due_date->copy()->startOfDay()->diffInDays($today, false)))
                : 0,
        ];

        $rowsQuery = $makeQuery()->with('student')
            ->orderBy('month')->orderBy('due_date')->orderBy('id');
        $rows = $export
            ? $rowsQuery->get()->map($map)->all()
            : $rowsQuery->paginate(20)->withQueryString()->through($map);

        $outstanding = (int) $makeQuery()
            ->selectRaw('COALESCE(SUM(total_due - paid_amount), 0) as total')
            ->value('total');
        $distinctStudents = (int) $makeQuery()
            ->selectRaw('COUNT(DISTINCT student_id) as total')
            ->value('total');
        $monthLabel = $month === 'all'
            ? 'All months'
            : Carbon::createFromFormat('Y-m', $month)->format('F Y');

        // Outstanding by class (Unallocated last, included so the chart
        // sums to Total Outstanding).
        $byClass = [];
        foreach ($makeQuery()->with('student:id,class')->get() as $v) {
            $label = $v->student?->class ? 'Class '.$v->student->class : 'Unallocated';
            $byClass[$label] = ($byClass[$label] ?? 0) + (int) $v->total_due - (int) $v->paid_amount;
        }
        uksort($byClass, fn ($a, $b) => $this->classSortKey(
            $a === 'Unallocated' ? null : str_replace('Class ', '', $a), null
        ) <=> $this->classSortKey(
            $b === 'Unallocated' ? null : str_replace('Class ', '', $b), null
        ));
        $chart = collect($byClass)
            ->map(fn ($value, $label) => ['label' => $label, 'value' => $value])
            ->values()->all();

        return [
            'title' => self::TITLES['defaulters'],
            'filters' => [
                'month' => $month, 'class' => $class,
                'section' => $section, 'search' => $search,
            ],
            'options' => $this->baseOptions(),
            'summary' => [
                $this->card('Defaulters', $distinctStudents, $monthLabel),
                $this->card('Unpaid Vouchers', $makeQuery()->count(), $monthLabel),
                $this->card('Total Outstanding', $outstanding, $monthLabel),
            ],
            'chart' => $chart,
            'rows' => $rows,
            'columns' => [
                'student_name' => 'Student', 'admission_no' => 'Admission No',
                'class' => 'Class', 'section' => 'Section', 'roll_no' => 'Roll No',
                'guardian_name' => 'Guardian', 'guardian_phone' => 'Guardian Phone',
                'voucher_no' => 'Voucher No', 'month' => 'Month',
                'total_due' => 'Total Due (Rs)', 'paid_amount' => 'Paid (Rs)',
                'remaining' => 'Remaining (Rs)', 'due_date' => 'Due Date',
                'days_overdue' => 'Days Overdue',
            ],
            'filters_line' => $this->filtersLine([
                'Month' => $monthLabel, 'Class' => $class,
                'Section' => $section, 'Search' => $search,
            ]),
        ];
    }

    // ---- c) Class-wise fee summary (must reconcile with dashboard) ----

    private function classFeeSummary(array $input): array
    {
        $month = $this->validMonth($input['month'] ?? null) ?? now()->format('Y-m');
        $monthLabel = Carbon::createFromFormat('Y-m', $month)->format('F Y');

        $vouchers = FeeVoucher::query()
            ->where('branch_id', $this->branchId())
            ->posted()
            ->where('month', $month)
            ->with('student:id,class,section')
            ->get();

        $groups = [];
        foreach ($vouchers as $v) {
            $class = $v->student?->class;
            $section = $v->student?->section;
            $key = ($class ?? '').'|'.($section ?? '');
            $groups[$key] ??= [
                'class' => $class ?? 'Unallocated',
                'section' => $section,
                '_class' => $class, '_section' => $section,
                '_students' => [],
                'total_due' => 0, 'collected' => 0,
            ];
            $groups[$key]['_students'][$v->student_id] = true;
            $groups[$key]['total_due'] += (int) $v->total_due;
            $groups[$key]['collected'] += (int) $v->paid_amount;
        }

        $rows = collect($groups)
            ->sortBy(fn ($g) => $this->classSortKey($g['_class'], $g['_section']))
            ->map(fn ($g) => [
                'class' => $g['class'],
                'section' => $g['section'],
                'students' => count($g['_students']),
                'total_due' => $g['total_due'],
                'collected' => $g['collected'],
                'pending' => $g['total_due'] - $g['collected'],
                'collection_percent' => $g['total_due'] > 0
                    ? round($g['collected'] * 100 / $g['total_due'], 1) : 0.0,
            ])
            ->values()->all();

        // Summary from the same voucher set — row sums equal these totals
        // exactly (Unallocated row absorbs null class/section students).
        $totalDue = (int) $vouchers->sum('total_due');
        $collected = (int) $vouchers->sum('paid_amount');
        $pending = $totalDue - $collected;

        $byClass = [];
        foreach ($rows as $row) {
            $label = $row['class'] === 'Unallocated' ? 'Unallocated' : 'Class '.$row['class'];
            $byClass[$label] = ($byClass[$label] ?? 0) + $row['collected'];
        }
        $chart = collect($byClass)
            ->map(fn ($value, $label) => ['label' => $label, 'value' => $value])
            ->values()->all();

        return [
            'title' => self::TITLES['class-fee-summary'],
            'filters' => ['month' => $month],
            'options' => $this->baseOptions(),
            'summary' => [
                $this->card('Total Due', $totalDue, $monthLabel),
                $this->card('Collected', $collected, $monthLabel),
                $this->card('Pending', $pending, $monthLabel),
                $this->card('Collection %', $this->percent($collected, $totalDue), $monthLabel),
            ],
            'chart' => $chart,
            'rows' => $rows,
            'columns' => [
                'class' => 'Class', 'section' => 'Section', 'students' => 'Students',
                'total_due' => 'Total Due (Rs)', 'collected' => 'Collected (Rs)',
                'pending' => 'Pending (Rs)', 'collection_percent' => 'Collection %',
            ],
            'filters_line' => $this->filtersLine(['Month' => $monthLabel]),
        ];
    }

    // ---- d) Staff attendance (daily or monthly) ----

    private function staffAttendance(array $input): array
    {
        $date = $this->validDate($input['date'] ?? null);
        $month = $this->validMonth($input['month'] ?? null)
            ?? ($date ? substr($date, 0, 7) : now()->format('Y-m'));
        $department = $this->clean($input['department'] ?? null);
        $monthLabel = Carbon::createFromFormat('Y-m', $month)->format('F Y');

        $departments = StaffMember::query()
            ->where('branch_id', $this->branchId())
            ->whereNotNull('department')
            ->distinct()->orderBy('department')
            ->pluck('department')->values()->all();
        if ($department && ! in_array($department, $departments, true)) {
            $department = null;
        }

        $staffQuery = StaffMember::query()
            ->where('branch_id', $this->branchId())
            ->active();
        if ($department) {
            $staffQuery->where('department', $department);
        }
        $staff = $staffQuery->orderBy('name')->get();

        if ($date) {
            $statusByStaff = StaffAttendance::query()
                ->where('branch_id', $this->branchId())
                ->whereDate('date', $date)
                ->whereIn('staff_member_id', $staff->pluck('id'))
                ->pluck('status', 'staff_member_id');

            $counts = ['present' => 0, 'absent' => 0, 'leave' => 0, 'late' => 0, 'not_marked' => 0];
            $rows = $staff->map(function (StaffMember $s) use ($statusByStaff, &$counts) {
                $status = $statusByStaff[$s->id] ?? null;
                $counts[$status && isset($counts[$status]) ? $status : 'not_marked']++;

                return [
                    'staff_name' => $s->name,
                    'staff_code' => $s->staff_code,
                    'designation' => $s->designation,
                    'department' => $s->department,
                    'status' => $status ? ucfirst($status) : 'Not Marked',
                ];
            })->all();

            $dateLabel = Carbon::parse($date)->format('d M Y');
            $summary = [
                $this->card('Present', $counts['present'], $dateLabel),
                $this->card('Absent', $counts['absent'], $dateLabel),
                $this->card('Leave', $counts['leave'], $dateLabel),
                $this->card('Late', $counts['late'], $dateLabel),
                $this->card('Not Marked', $counts['not_marked'], $dateLabel),
                $this->card('Total', $staff->count(), $dateLabel),
            ];
            $chart = [
                ['label' => 'Present', 'value' => $counts['present']],
                ['label' => 'Absent', 'value' => $counts['absent']],
                ['label' => 'Leave', 'value' => $counts['leave']],
                ['label' => 'Late', 'value' => $counts['late']],
                ['label' => 'Not Marked', 'value' => $counts['not_marked']],
            ];
            $columns = [
                'staff_name' => 'Staff', 'staff_code' => 'Staff Code',
                'designation' => 'Designation', 'department' => 'Department',
                'status' => 'Status',
            ];
            $mode = 'daily';
        } else {
            $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $attendance = StaffAttendance::query()
                ->where('branch_id', $this->branchId())
                ->whereDate('date', '>=', $start->toDateString())
                ->whereDate('date', '<=', $start->copy()->endOfMonth()->toDateString())
                ->whereIn('staff_member_id', $staff->pluck('id'))
                ->get(['staff_member_id', 'status']);

            $perStaff = [];
            foreach ($attendance as $a) {
                $perStaff[$a->staff_member_id][$a->status] =
                    ($perStaff[$a->staff_member_id][$a->status] ?? 0) + 1;
            }

            $totals = ['present' => 0, 'absent' => 0, 'leave' => 0, 'late' => 0];
            $rows = $staff->map(function (StaffMember $s) use ($perStaff, &$totals) {
                $c = $perStaff[$s->id] ?? [];
                $row = [
                    'staff_name' => $s->name,
                    'staff_code' => $s->staff_code,
                    'designation' => $s->designation,
                    'department' => $s->department,
                    'present' => $c['present'] ?? 0,
                    'absent' => $c['absent'] ?? 0,
                    'leave' => $c['leave'] ?? 0,
                    'late' => $c['late'] ?? 0,
                ];
                $row['total_days'] = $row['present'] + $row['absent'] + $row['leave'] + $row['late'];
                foreach ($totals as $k => $_) {
                    $totals[$k] += $row[$k];
                }

                return $row;
            })->all();

            $summary = [
                $this->card('Present', $totals['present'], $monthLabel),
                $this->card('Absent', $totals['absent'], $monthLabel),
                $this->card('Leave', $totals['leave'], $monthLabel),
                $this->card('Late', $totals['late'], $monthLabel),
                $this->card('Total Staff', $staff->count(), $monthLabel),
            ];
            $chart = [
                ['label' => 'Present', 'value' => $totals['present']],
                ['label' => 'Absent', 'value' => $totals['absent']],
                ['label' => 'Leave', 'value' => $totals['leave']],
                ['label' => 'Late', 'value' => $totals['late']],
            ];
            $columns = [
                'staff_name' => 'Staff', 'staff_code' => 'Staff Code',
                'designation' => 'Designation', 'department' => 'Department',
                'present' => 'Present', 'absent' => 'Absent',
                'leave' => 'Leave', 'late' => 'Late', 'total_days' => 'Total Days',
            ];
            $mode = 'monthly';
        }

        return [
            'title' => self::TITLES['staff-attendance'],
            'mode' => $mode,
            'filters' => ['month' => $month, 'date' => $date, 'department' => $department],
            'options' => [
                'months' => $this->monthOptions(),
                'departments' => $departments,
            ],
            'summary' => $summary,
            'chart' => $chart,
            'rows' => $rows,
            'columns' => $columns,
            'filters_line' => $this->filtersLine([
                'Period' => $date ? Carbon::parse($date)->format('d M Y') : $monthLabel,
                'Department' => $department ? ucfirst($department) : null,
            ]),
        ];
    }

    // ---- e) Student strength (admitted, class/section, gender) ----

    private function studentStrength(array $input = []): array
    {
        // No filter by default (summary = whole branch); class/section
        // filters are supported for the page's filter selects.
        $class = $this->clean($input['class'] ?? null);
        $section = $this->clean($input['section'] ?? null);

        $query = Student::query()
            ->where('branch_id', $this->branchId())
            ->admitted();
        if ($class) {
            $query->where('class', $class);
        }
        if ($section) {
            $query->where('section', $section);
        }
        $students = $query->get(['id', 'class', 'section', 'gender']);

        $groups = [];
        foreach ($students as $s) {
            $key = ($s->class ?? '').'|'.($s->section ?? '');
            $groups[$key] ??= [
                'class' => $s->class ?? 'Unallocated',
                'section' => $s->section,
                '_class' => $s->class, '_section' => $s->section,
                'male' => 0, 'female' => 0, 'total' => 0,
            ];
            if ($s->gender === 'male') {
                $groups[$key]['male']++;
            } elseif ($s->gender === 'female') {
                $groups[$key]['female']++;
            }
            $groups[$key]['total']++;
        }

        $rows = collect($groups)
            ->sortBy(fn ($g) => $this->classSortKey($g['_class'], $g['_section']))
            ->map(fn ($g) => [
                'class' => $g['class'], 'section' => $g['section'],
                'male' => $g['male'], 'female' => $g['female'], 'total' => $g['total'],
            ])
            ->values()->all();

        $total = $students->count();
        $male = $students->where('gender', 'male')->count();
        $female = $students->where('gender', 'female')->count();
        $classes = $students->whereNotNull('class')->pluck('class')->unique()->count();
        $sections = $students->whereNotNull('class')->whereNotNull('section')
            ->map(fn ($s) => $s->class.'|'.$s->section)->unique()->count();

        $byClass = [];
        foreach ($rows as $row) {
            $label = $row['class'] === 'Unallocated' ? 'Unallocated' : 'Class '.$row['class'];
            $byClass[$label] = ($byClass[$label] ?? 0) + $row['total'];
        }
        $chart = collect($byClass)
            ->map(fn ($value, $label) => ['label' => $label, 'value' => $value])
            ->values()->all();

        return [
            'title' => self::TITLES['student-strength'],
            'filters' => ['class' => $class, 'section' => $section],
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
            ],
            'summary' => [
                $this->card('Total Students', $total),
                $this->card('Male', $male),
                $this->card('Female', $female),
                $this->card('Classes', $classes),
                $this->card('Sections', $sections),
            ],
            'chart' => $chart,
            'rows' => $rows,
            'columns' => [
                'class' => 'Class', 'section' => 'Section',
                'male' => 'Male', 'female' => 'Female', 'total' => 'Total',
            ],
            'filters_line' => ($class || $section)
                ? $this->filtersLine(['Class' => $class, 'Section' => $section])
                : 'All admitted students',
        ];
    }

    // ---- f) Inquiry & admission funnel ----

    private function inquiryAdmission(array $input): array
    {
        $from = $this->validDate($input['from'] ?? null);
        $to = $this->validDate($input['to'] ?? null);
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $applyPeriod = function ($q) use ($from, $to) {
            if ($from) {
                $q->whereDate('created_at', '>=', $from);
            }
            if ($to) {
                $q->whereDate('created_at', '<=', $to);
            }

            return $q;
        };

        $inquiries = $applyPeriod(Inquiry::query()->where('branch_id', $this->branchId()))->get(['status', 'source', 'created_at']);
        $registrations = $applyPeriod(Registration::query()->where('branch_id', $this->branchId()))->get(['status', 'class_applying']);
        // Funnel admissions = registrations that reached 'admitted'
        // (admitted students overall are the Student Strength report).
        $admissions = $registrations->where('status', 'admitted');

        $byStatus = collect(Inquiry::STATUSES)->map(fn ($status) => [
            'status' => $status,
            'count' => $inquiries->where('status', $status)->count(),
        ])->all();
        $bySource = collect(Inquiry::SOURCES)->map(fn ($source) => [
            'source' => $source,
            'count' => $inquiries->where('source', $source)->count(),
        ])->all();
        $registrationsByStatus = collect(Registration::STATUSES)->map(fn ($status) => [
            'status' => $status,
            'count' => $registrations->where('status', $status)->count(),
        ])->all();
        $admissionsByClass = $admissions
            ->groupBy(fn ($r) => $r->class_applying ?? 'Unallocated')
            ->map(fn ($group, $class) => ['class' => (string) $class, 'count' => $group->count()])
            ->sortBy(fn ($row) => $this->classSortKey(
                $row['class'] === 'Unallocated' ? null : $row['class'], null))
            ->values()->all();

        // Inquiries by month, last 6 months including current.
        $chart = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->copy()->subMonths($i);
            $chart[] = [
                'label' => $m->format('M Y'),
                'value' => $inquiries
                    ->filter(fn ($inq) => $inq->created_at?->format('Y-m') === $m->format('Y-m'))
                    ->count(),
            ];
        }

        $periodLabel = ($from || $to)
            ? (($from ? Carbon::parse($from)->format('d M Y') : 'Start')
                .' – '.($to ? Carbon::parse($to)->format('d M Y') : 'Today'))
            : 'All time';

        return [
            'title' => self::TITLES['inquiry-admission'],
            'filters' => ['from' => $from, 'to' => $to],
            'options' => [
                'statuses' => Inquiry::STATUSES,
                'sources' => Inquiry::SOURCES,
            ],
            'summary' => [
                $this->card('Inquiries', $inquiries->count(), $periodLabel),
                $this->card('Registrations', $registrations->count(), $periodLabel),
                $this->card('Admissions', $admissions->count(), $periodLabel),
                $this->card('Conversion %', $this->percent($admissions->count(), $inquiries->count()), $periodLabel),
            ],
            'chart' => $chart,
            'rows' => $byStatus,
            'tables' => [
                'by_status' => $byStatus,
                'by_source' => $bySource,
                'registrations_by_status' => $registrationsByStatus,
                'admissions_by_class' => $admissionsByClass,
            ],
            'columns' => ['status' => 'Inquiry Status', 'count' => 'Count'],
            'filters_line' => $this->filtersLine(['Period' => $periodLabel]),
        ];
    }

    // ---- g) Message shares ----

    private function messages(array $input, bool $export): array
    {
        $month = $this->validMonth($input['month'] ?? null, allowAll: true) ?? now()->format('Y-m');
        $type = $this->clean($input['type'] ?? null);
        $type = in_array($type, MessageLog::TYPES, true) ? $type : null;
        $sharedBy = $input['shared_by'] ?? null;
        $sharedBy = is_numeric($sharedBy) ? (int) $sharedBy : null;
        $search = $this->clean($input['search'] ?? null);

        $makeQuery = function () use ($month, $type, $sharedBy, $search) {
            $q = MessageLog::query()->where('branch_id', $this->branchId());
            if ($month !== 'all') {
                $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
                $q->whereDate('shared_at', '>=', $start->toDateString())
                    ->whereDate('shared_at', '<=', $start->copy()->endOfMonth()->toDateString());
            }
            if ($type) {
                $q->where('type', $type);
            }
            if ($sharedBy) {
                $q->where('shared_by', $sharedBy);
            }
            if ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w->where('guardian_name', 'like', $like)
                    ->orWhere('guardian_phone', 'like', $like)
                    ->orWhere('reference_no', 'like', $like)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $like)
                        ->orWhere('admission_no', 'like', $like)));
            }

            return $q;
        };

        $map = fn (MessageLog $log) => [
            'shared_at' => $log->shared_at?->format('Y-m-d H:i'),
            'student_name' => $log->student?->name,
            'guardian_phone' => $log->guardian_phone,
            'type' => $log->type,
            'reference_no' => $log->reference_no,
            'shared_by' => $log->sharedBy?->name,
            'status' => $log->status,
        ];

        $rowsQuery = $makeQuery()->with(['student', 'sharedBy'])
            ->orderByDesc('shared_at')->orderByDesc('id');
        $rows = $export
            ? $rowsQuery->get()->map($map)->all()
            : $rowsQuery->paginate(20)->withQueryString()->through($map);

        $monthLabel = $month === 'all'
            ? 'All months'
            : Carbon::createFromFormat('Y-m', $month)->format('F Y');
        $summary = [$this->card('Total Shares', $makeQuery()->count(), $monthLabel)];
        $chart = [];
        foreach (MessageLog::TYPES as $t) {
            $count = $makeQuery()->where('type', $t)->count();
            $summary[] = $this->card(ucfirst($t), $count, $monthLabel);
            $chart[] = ['label' => ucfirst($t), 'value' => $count];
        }

        $sharerIds = MessageLog::query()
            ->where('branch_id', $this->branchId())
            ->whereNotNull('shared_by')
            ->distinct()->pluck('shared_by');
        $users = User::query()->whereIn('id', $sharerIds)
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])
            ->all();

        return [
            'title' => self::TITLES['messages'],
            'filters' => [
                'month' => $month, 'type' => $type,
                'shared_by' => $sharedBy, 'search' => $search,
            ],
            'options' => [
                'months' => $this->monthOptions(),
                'types' => MessageLog::TYPES,
                'users' => $users,
            ],
            'summary' => $summary,
            'chart' => $chart,
            'rows' => $rows,
            'columns' => [
                'shared_at' => 'Shared At', 'student_name' => 'Student',
                'guardian_phone' => 'Guardian Phone', 'type' => 'Type',
                'reference_no' => 'Reference No', 'shared_by' => 'Shared By',
                'status' => 'Status',
            ],
            'filters_line' => $this->filtersLine([
                'Month' => $monthLabel,
                'Type' => $type ? ucfirst($type) : null,
                'Search' => $search,
            ]),
        ];
    }

    private function filtersLine(array $parts): string
    {
        $line = collect($parts)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v, $k) => $k.': '.$v)
            ->implode('  |  ');

        return $line !== '' ? $line : 'All records';
    }

    // ---- Student Fee Ledger ----

    /** Admitted students of the branch with posted/active aggregates. */
    public function ledgerIndex(array $input): array
    {
        $search = $this->clean($input['search'] ?? null);
        $class = $this->clean($input['class'] ?? null);
        $section = $this->clean($input['section'] ?? null);

        $makeQuery = function () use ($search, $class, $section) {
            $q = Student::query()
                ->where('branch_id', $this->branchId())
                ->admitted();
            if ($class) {
                $q->where('class', $class);
            }
            if ($section) {
                $q->where('section', $section);
            }
            if ($search) {
                $like = '%'.$search.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('admission_no', 'like', $like)
                    ->orWhere('roll_no', 'like', $like)
                    ->orWhere('guardian_name', 'like', $like)
                    ->orWhere('guardian_phone', 'like', $like));
            }

            return $q;
        };

        $rows = $makeQuery()
            ->withSum(['feeVouchers as total_due' => fn ($q) => $q->posted()], 'total_due')
            ->withSum(['feePayments as total_paid' => fn ($q) => $q->active()], 'amount')
            ->orderBy('class')->orderBy('section')->orderBy('roll_no')->orderBy('name')
            ->paginate(20)->withQueryString()
            ->through(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'admission_no' => $s->admission_no,
                'roll_no' => $s->roll_no,
                'class' => $s->class,
                'section' => $s->section,
                'guardian_name' => $s->guardian_name,
                'guardian_phone' => $s->guardian_phone,
                'total_due' => (int) ($s->total_due ?? 0),
                'total_paid' => (int) ($s->total_paid ?? 0),
                'remaining' => (int) ($s->total_due ?? 0) - (int) ($s->total_paid ?? 0),
            ]);

        $studentIds = $makeQuery()->select('id');
        $totalDue = (int) FeeVoucher::query()
            ->where('branch_id', $this->branchId())->posted()
            ->whereIn('student_id', $studentIds)->sum('total_due');
        $totalPaid = (int) FeePayment::query()
            ->where('branch_id', $this->branchId())->active()
            ->whereIn('student_id', $makeQuery()->select('id'))->sum('amount');

        return [
            'filters' => ['search' => $search, 'class' => $class, 'section' => $section],
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
            ],
            'summary' => [
                $this->card('Students', $makeQuery()->count()),
                $this->card('Total Due', $totalDue),
                $this->card('Total Paid', $totalPaid),
                $this->card('Remaining', $totalDue - $totalPaid),
            ],
            'chart' => null,
            'rows' => $rows,
        ];
    }

    /**
     * Full ledger for one student. Posted vouchers debit, active
     * payments credit; draft/cancelled entries are shown for the record
     * but never move the running balance. Final balance = remaining.
     */
    public function ledgerDetail(Student $student): array
    {
        $vouchers = FeeVoucher::query()
            ->where('branch_id', $this->branchId())
            ->where('student_id', $student->id)
            ->with('items')
            ->orderBy('month')->orderBy('id')
            ->get();
        $payments = FeePayment::query()
            ->where('branch_id', $this->branchId())
            ->where('student_id', $student->id)
            ->with('voucher:id,voucher_no,month')
            ->orderBy('paid_at')->orderBy('id')
            ->get();

        $entries = [];
        foreach ($vouchers as $v) {
            $monthLabel = Carbon::createFromFormat('Y-m', $v->month)->format('F Y');
            $entries[] = [
                '_sort' => [$v->month.'-01', 0, $v->id],
                'date' => $v->month.'-01',
                'type' => 'voucher',
                'reference' => $v->voucher_no,
                'description' => $monthLabel.' fee voucher'
                    .($v->due_date ? ' (due '.$v->due_date->format('d M Y').')' : ''),
                'heads' => $v->items->map(fn ($item) => [
                    'name' => $item->head_name,
                    'amount' => (int) $item->amount,
                ])->all(),
                'discount' => (int) $v->discount,
                'late_fee' => (int) $v->late_fee,
                'debit' => (int) $v->total_due,
                'credit' => 0,
                'balance' => 0, // filled below
                'status' => $v->lifecycle_status,
                'method' => null,
                'cancel_reason' => $v->cancel_reason,
                '_applies' => $v->lifecycle_status === 'posted',
            ];
        }
        foreach ($payments as $p) {
            $voucherLabel = $p->voucher
                ? ' against '.$p->voucher->voucher_no
                    .' ('.Carbon::createFromFormat('Y-m', $p->voucher->month)->format('F Y').')'
                : '';
            $entries[] = [
                '_sort' => [$p->paid_at->format('Y-m-d'), 1, $p->id],
                'date' => $p->paid_at->format('Y-m-d'),
                'type' => 'payment',
                'reference' => $p->receipt_no,
                'description' => 'Payment received via '.ucfirst($p->method).$voucherLabel,
                'heads' => null,
                'discount' => 0,
                'late_fee' => 0,
                'debit' => 0,
                'credit' => (int) $p->amount,
                'balance' => 0,
                'status' => $p->status,
                'method' => $p->method,
                'cancel_reason' => $p->cancel_reason,
                '_applies' => $p->status === 'active',
            ];
        }

        usort($entries, fn ($a, $b) => $a['_sort'] <=> $b['_sort']);

        $balance = 0;
        foreach ($entries as &$entry) {
            if ($entry['_applies']) {
                $balance += $entry['debit'] - $entry['credit'];
            }
            $entry['balance'] = $balance;
            unset($entry['_sort'], $entry['_applies']);
        }
        unset($entry);

        $totalDue = (int) $vouchers->where('lifecycle_status', 'posted')->sum('total_due');
        $totalPaid = (int) $payments->where('status', 'active')->sum('amount');

        return [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'admission_no' => $student->admission_no,
                'roll_no' => $student->roll_no,
                'class' => $student->class,
                'section' => $student->section,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'status' => $student->status,
                'admission_date' => $student->admission_date?->format('Y-m-d'),
            ],
            'entries' => $entries,
            'summary' => [
                'total_due' => $totalDue,
                'total_paid' => $totalPaid,
                'remaining' => $totalDue - $totalPaid,
                'vouchers_count' => $vouchers->where('lifecycle_status', 'posted')->count(),
                'payments_count' => $payments->where('status', 'active')->count(),
            ],
        ];
    }
}
