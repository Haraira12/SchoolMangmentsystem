<?php

namespace App\Http\Controllers;

use App\Models\MessageTemplate;
use App\Models\Student;
use App\Services\CommunicationService;
use App\Services\FeeService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Step 7 — Parent communication: individual / class-wise / bulk
 * messages to guardians of admitted students. The page only lists
 * parents + templates; each share is logged via ShareLogController.
 * Teachers hold no communication permission at all, so bulk parent
 * messaging is impossible for them — enforced server-side.
 */
class ParentCommunicationController extends Controller
{
    public function __construct(
        private CommunicationService $communication,
        private FeeService $fees,
    ) {}

    public function index(): InertiaResponse
    {
        Gate::authorize('view_communication');

        $students = Student::query()
            ->where('branch_id', $this->communication->branchId())
            ->admitted()
            ->whereNotNull('guardian_phone')
            ->where('guardian_phone', '!=', '')
            ->orderByRaw('CAST(class AS UNSIGNED)')
            ->orderBy('section')
            ->orderByRaw('CAST(roll_no AS UNSIGNED)')
            ->orderBy('name')
            ->get()
            ->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'class' => $s->class,
                'section' => $s->section,
                'roll_no' => $s->roll_no,
                'guardian_name' => $s->guardian_name,
                'guardian_phone' => $s->guardian_phone,
            ])
            ->all();

        $templates = MessageTemplate::query()
            ->where('branch_id', $this->communication->branchId())
            ->orderBy('type')->orderBy('name')
            ->get()
            ->map(fn (MessageTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'type' => $t->type,
                'body' => $t->body,
            ])
            ->all();

        $shares = $this->communication->shareSummary();

        return Inertia::render('Communication/Parents', [
            'students' => $students,
            'templates' => $templates,
            'options' => [
                'classes' => $this->fees->classOptions(),
                'sections' => $this->fees->sectionOptions(),
            ],
            'summary' => [
                'shares_today' => $shares['shares_today'],
                'shares_this_month' => $shares['shares_this_month'],
                'total_parents' => count($students),
            ],
            'can' => $this->communication->can(),
        ]);
    }
}
