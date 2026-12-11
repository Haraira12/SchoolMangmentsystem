<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(DashboardService $service): Response
    {
        $user = auth()->user();
        $canViewFees = $user->can('view_fees');

        $summary = $service->summary();

        // Role-based visibility: roles without fee permission never receive
        // finance numbers (server-side, not just hidden in the UI).
        if (! $canViewFees) {
            $summary['fees'] = [
                'collected' => null, 'pending' => null, 'total_due' => null,
                'paid_count' => null, 'partial_count' => null, 'unpaid_count' => null,
                'paid_students' => null, 'remaining_students' => null, 'voucher_total' => null,
            ];
        }

        $graphs = $service->graphs();
        if (! $canViewFees) {
            $graphs['fees'] = [
                ['label' => 'Collected', 'value' => null],
                ['label' => 'Pending', 'value' => null],
            ];
            $graphs['trend'] = array_map(fn ($t) => ['month' => $t['month'], 'label' => $t['label'], 'collected' => null], $graphs['trend']);
        }

        $tables = $service->tables();
        if (! $canViewFees) {
            $tables['class_fee'] = [];
        }

        return Inertia::render('Dashboard/Index', [
            'summary' => $summary,
            'graphs' => $graphs,
            'tables' => $tables,
            'can' => [
                'view_fees' => $canViewFees,
                'view_students' => $user->can('view_students'),
                'view_staff' => $user->can('view_staff'),
            ],
        ]);
    }
}
