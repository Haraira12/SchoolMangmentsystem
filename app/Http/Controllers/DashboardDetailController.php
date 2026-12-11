<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Drill-down detail pages for every dashboard card / graph / table number.
 * Each page: summary on top + full list below, server-side filtered.
 * All queries are branch-scoped by the global BranchScope.
 */
class DashboardDetailController extends Controller
{
    public function students(Request $request, DashboardService $service): Response
    {
        Gate::authorize('view_students');
        $filters = $request->only(['gender', 'class', 'section', 'search']);
        $summary = $service->summary();

        return Inertia::render('Dashboard/Detail', [
            'type' => 'students',
            'title' => 'Admitted Students',
            'summary' => [
                ['label' => 'Total Students', 'value' => $summary['students']['total'], 'url' => route('dashboard.students')],
                ['label' => 'Male', 'value' => $summary['students']['male'], 'url' => route('dashboard.students', ['gender' => 'male'])],
                ['label' => 'Female', 'value' => $summary['students']['female'], 'url' => route('dashboard.students', ['gender' => 'female'])],
            ],
            'rows' => $service->studentsList($filters),
            'filters' => array_merge($filters, ['options' => $service->filterOptions()]),
            'month_label' => $summary['month_label'],
        ]);
    }

    public function fees(Request $request, DashboardService $service): Response
    {
        Gate::authorize('view_fees');
        $filters = $request->only(['status', 'month', 'class', 'section', 'search']);
        // Default to the current month so the month filter always shows a value.
        $filters['month'] = $filters['month'] ?? $service->currentMonth();
        $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $filters['month'])->format('F Y');
        $result = $service->feesList($filters);
        $s = $result['summary'];

        return Inertia::render('Dashboard/Detail', [
            'type' => 'fees',
            'title' => 'Fee Collection — '.$monthLabel,
            'summary' => [
                ['label' => 'Total Due', 'value' => 'Rs '.number_format($s['total']), 'url' => route('dashboard.fees', ['month' => $filters['month']])],
                ['label' => 'Collected', 'value' => 'Rs '.number_format($s['collected']).' ('.$s['paid_count'].' paid)', 'url' => route('dashboard.fees', ['status' => 'paid', 'month' => $filters['month']])],
                ['label' => 'Pending', 'value' => 'Rs '.number_format($s['pending']).' ('.$s['remaining_count'].' remaining)', 'url' => route('dashboard.fees', ['status' => 'remaining', 'month' => $filters['month']])],
                ['label' => 'Vouchers', 'value' => $s['voucher_total'], 'url' => route('dashboard.fees', ['month' => $filters['month']])],
            ],
            'rows' => $result['rows'],
            'filters' => array_merge($filters, ['options' => $service->filterOptions()]),
            'month_label' => $monthLabel,
        ]);
    }

    public function staff(Request $request, DashboardService $service): Response
    {
        Gate::authorize('view_staff');
        $filters = $request->only(['department', 'gender', 'search']);
        $summary = $service->summary();

        return Inertia::render('Dashboard/Detail', [
            'type' => 'staff',
            'title' => 'Staff',
            'summary' => [
                ['label' => 'Total Staff', 'value' => $summary['staff']['total'], 'url' => route('dashboard.staff')],
                ['label' => 'Teaching', 'value' => $summary['staff']['teaching'], 'url' => route('dashboard.staff', ['department' => 'teaching'])],
                ['label' => 'Admin', 'value' => $summary['staff']['admin'], 'url' => route('dashboard.staff', ['department' => 'admin'])],
                ['label' => 'Support', 'value' => $summary['staff']['support'], 'url' => route('dashboard.staff', ['department' => 'support'])],
                ['label' => 'Male', 'value' => $summary['staff']['male'], 'url' => route('dashboard.staff', ['gender' => 'male'])],
                ['label' => 'Female', 'value' => $summary['staff']['female'], 'url' => route('dashboard.staff', ['gender' => 'female'])],
            ],
            'rows' => $service->staffList($filters),
            'filters' => array_merge($filters, ['options' => $service->filterOptions()]),
            'month_label' => $summary['month_label'],
        ]);
    }

    public function attendance(Request $request, DashboardService $service): Response
    {
        Gate::authorize('view_staff');
        $filters = $request->only(['date', 'status', 'department']);
        $summary = $service->summary();
        $a = $summary['attendance'];

        return Inertia::render('Dashboard/Detail', [
            'type' => 'attendance',
            'title' => 'Staff Attendance — '.($filters['date'] ?? $a['date']),
            'summary' => [
                ['label' => 'Present', 'value' => $a['present'], 'url' => route('dashboard.attendance', ['status' => 'present', 'date' => $filters['date'] ?? null])],
                ['label' => 'Absent', 'value' => $a['absent'], 'url' => route('dashboard.attendance', ['status' => 'absent', 'date' => $filters['date'] ?? null])],
                ['label' => 'Leave', 'value' => $a['leave'], 'url' => route('dashboard.attendance', ['status' => 'leave', 'date' => $filters['date'] ?? null])],
                ['label' => 'Not Marked', 'value' => $a['not_marked'], 'url' => route('dashboard.attendance', ['status' => 'not_marked', 'date' => $filters['date'] ?? null])],
            ],
            'rows' => $service->attendanceList($filters),
            'filters' => array_merge($filters, ['options' => $service->filterOptions()]),
            'month_label' => $summary['month_label'],
        ]);
    }
}
