<?php

namespace App\Http\Controllers;

use App\Models\MessageLog;
use App\Models\User;
use App\Services\CommunicationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 7 — Message history: every share initiation in one list
 * (voucher / payment / parent). Status is always 'shared' — with no
 * provider, delivery can never be claimed. Read: view_communication.
 */
class MessageHistoryController extends Controller
{
    public function __construct(private CommunicationService $communication) {}

    public function index(Request $request): InertiaResponse
    {
        Gate::authorize('view_communication');
        $filters = [
            'month' => $request->query('month'),
            'date' => $request->query('date'),
            'type' => $request->query('type'),
            'search' => $request->query('search'),
            'shared_by' => $request->query('shared_by'),
        ];

        $q = MessageLog::query()
            ->where('branch_id', $this->communication->branchId())
            ->with(['student', 'sharedBy']);
        if (! empty($filters['month']) && preg_match('/^\d{4}-\d{2}$/', $filters['month'])) {
            [$year, $month] = explode('-', $filters['month']);
            $q->whereYear('shared_at', (int) $year)->whereMonth('shared_at', (int) $month);
        }
        if (! empty($filters['date'])) {
            $q->whereDate('shared_at', $filters['date']);
        }
        if (in_array($filters['type'], MessageLog::TYPES, true)) {
            $q->where('type', $filters['type']);
        }
        if (! empty($filters['shared_by'])) {
            $q->where('shared_by', (int) $filters['shared_by']);
        }
        if (! empty($filters['search'])) {
            $s = '%'.$filters['search'].'%';
            $q->where(fn ($w) => $w->where('guardian_phone', 'like', $s)
                ->orWhere('guardian_name', 'like', $s)
                ->orWhere('reference_no', 'like', $s)
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', $s)));
        }

        $logs = $q->orderByDesc('shared_at')->orderByDesc('id')->paginate(20)
            ->through(fn (MessageLog $log) => $this->communication->logRow($log));
        $logs->appends(array_filter($filters));

        $users = User::query()
            ->where(fn ($w) => $w->where('branch_id', $this->communication->branchId())
                ->orWhereNull('branch_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])
            ->all();

        return Inertia::render('Communication/History', [
            'logs' => $logs,
            'filters' => $filters,
            'options' => [
                'types' => MessageLog::TYPES,
                'users' => $users,
            ],
            'summary' => $this->communication->shareSummary(),
            'can' => $this->communication->can(),
        ]);
    }
}
