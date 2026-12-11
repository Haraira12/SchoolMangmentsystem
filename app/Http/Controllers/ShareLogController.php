<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Student;
use App\Services\CommunicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Step 7 — POST /communication/share-log.
 *
 * Called right after the device share sheet is initiated. The client
 * sends only ids + the (possibly edited) message text; guardian
 * name/phone and reference_no are filled SERVER-side from the
 * records, shared_by is the auth user, status is 'shared' — delivery
 * is unknowable without a provider and is never faked. Records from
 * another branch 404. Requires manage_communication.
 */
class ShareLogController extends Controller
{
    public function __construct(private CommunicationService $communication) {}

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage_communication');

        $validator = Validator::make($request->all(), [
            'type' => ['required', Rule::in(MessageLog::TYPES)],
            'student_id' => ['required', 'integer'],
            'fee_voucher_id' => ['nullable', 'integer'],
            'fee_payment_id' => ['nullable', 'integer'],
            'message_template_id' => ['nullable', 'integer'],
            'message_text' => ['required', 'string', 'max:5000'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }
        $data = $validator->validated();
        $branchId = $this->communication->branchId();

        $student = Student::withoutBranchScope()->find($data['student_id']);
        abort_if(! $student || (int) $student->branch_id !== $branchId, 404);

        $voucher = null;
        if (! empty($data['fee_voucher_id'])) {
            $voucher = FeeVoucher::withoutBranchScope()->find($data['fee_voucher_id']);
            abort_if(! $voucher || (int) $voucher->branch_id !== $branchId, 404);
            if ((int) $voucher->student_id !== (int) $student->id) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Voucher does not belong to this student.',
                ], 422);
            }
        }

        $payment = null;
        if (! empty($data['fee_payment_id'])) {
            $payment = FeePayment::withoutBranchScope()->find($data['fee_payment_id']);
            abort_if(! $payment || (int) $payment->branch_id !== $branchId, 404);
            if ((int) $payment->student_id !== (int) $student->id) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Payment does not belong to this student.',
                ], 422);
            }
        }

        $template = null;
        if (! empty($data['message_template_id'])) {
            $template = MessageTemplate::withoutBranchScope()->find($data['message_template_id']);
            abort_if(! $template || (int) $template->branch_id !== $branchId, 404);
        }

        $log = MessageLog::withoutBranchScope()->create([
            'branch_id' => $branchId,
            'student_id' => $student->id,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
            'type' => $data['type'],
            'reference_no' => $voucher?->voucher_no ?? $payment?->receipt_no,
            'fee_voucher_id' => $voucher?->id,
            'fee_payment_id' => $payment?->id,
            'message_template_id' => $template?->id,
            'message_text' => $data['message_text'],
            'shared_by' => auth()->id(),
            'status' => 'shared',
            'shared_at' => now(),
        ]);
        $log->load(['student', 'sharedBy']);

        AuditLog::record('message_shared',
            "Shared {$log->type} message for {$student->name}"
                .($log->reference_no ? " ({$log->reference_no})" : '')
                ." to guardian {$student->guardian_name} ({$student->guardian_phone})",
            $branchId, $log);

        return response()->json([
            'ok' => true,
            'log' => $this->communication->logRow($log),
        ]);
    }
}
