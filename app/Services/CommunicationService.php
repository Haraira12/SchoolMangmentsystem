<?php

namespace App\Services;

use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Student;
use App\Support\CurrentBranch;

/**
 * Step 7 — Communication shared rules + serializers.
 *
 * Sharing is device-native (Web Share API + generated PDF); there is
 * no provider, so history records share initiation only ('shared').
 * Every query is pinned to the current branch explicitly, on top of
 * the global BranchScope, and route-model-bound records from another
 * branch 404 (binding runs before SetCurrentBranch).
 */
class CommunicationService
{
    /** Used when a branch has no template of the type yet. */
    public const FALLBACK_BODIES = [
        'voucher' => "Assalam-o-Alaikum {guardian_name},\n\nThe fee voucher for {student_name} (Class {class}-{section}) for {month} is ready.\nVoucher No: {voucher_no}\nAmount: {amount}\nDue Date: {due_date}\n\nPlease pay by the due date. Thank you.\n{school_name}",
        'payment' => "Assalam-o-Alaikum {guardian_name},\n\nWe have received the fee payment for {student_name} (Class {class}-{section}).\nReceipt No: {receipt_no}\nAmount Paid: {amount}\nRemaining Balance: {remaining}\n\nThank you.\n{school_name}",
    ];

    public function __construct(
        private FeeService $fees,
        private TemplateRenderer $renderer,
    ) {}

    public function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()?->branch_id);
    }

    public function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_communication');
    }

    public function can(): array
    {
        return ['manage' => $this->canManage()];
    }

    /** Cross-branch guard for route-model-bound records: 404. */
    public function assertInBranch(\Illuminate\Database\Eloquent\Model $model): void
    {
        abort_if((int) $model->branch_id !== $this->branchId(), 404);
    }

    public function schoolName(): string
    {
        return app(SettingsService::class)->schoolProp()['name'];
    }

    /**
     * Template for a type: the one selected in WhatsApp Settings,
     * else the branch default template of that type (Step 7).
     */
    public function defaultTemplate(string $type): ?MessageTemplate
    {
        return app(SettingsService::class)->selectedTemplate($this->branchId(), $type);
    }

    public function templateProp(?MessageTemplate $template): ?array
    {
        return $template ? [
            'id' => $template->id,
            'name' => $template->name,
            'body' => $template->body,
        ] : null;
    }

    public function studentRow(?Student $student): ?array
    {
        if (! $student) {
            return null;
        }

        return [
            'id' => $student->id,
            'name' => $student->name,
            'class' => $student->class,
            'section' => $student->section,
            'roll_no' => $student->roll_no,
            'admission_no' => $student->admission_no,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
        ];
    }

    /** Placeholder data for a voucher message. */
    public function voucherData(FeeVoucher $voucher): array
    {
        $student = $voucher->student;

        return [
            'student_name' => $student?->name,
            'guardian_name' => $student?->guardian_name,
            'class' => $student?->class,
            'section' => $student?->section,
            'voucher_no' => $voucher->voucher_no,
            'amount' => (int) $voucher->total_due,
            'due_date' => $voucher->due_date?->format('Y-m-d'),
            'receipt_no' => null,
            'remaining' => $voucher->remaining,
            'school_name' => $this->schoolName(),
            'month' => $this->fees->monthLabel($voucher->month),
        ];
    }

    /** Placeholder data for a payment-confirmation message. */
    public function paymentData(FeePayment $payment): array
    {
        $student = $payment->student;
        $voucher = $payment->voucher;

        return [
            'student_name' => $student?->name,
            'guardian_name' => $student?->guardian_name,
            'class' => $student?->class,
            'section' => $student?->section,
            'voucher_no' => $voucher?->voucher_no,
            'amount' => (int) $payment->amount,
            'due_date' => $voucher?->due_date?->format('Y-m-d'),
            'receipt_no' => $payment->receipt_no,
            'remaining' => $voucher ? $voucher->remaining : 0,
            'school_name' => $this->schoolName(),
            'month' => $voucher ? $this->fees->monthLabel($voucher->month) : null,
        ];
    }

    public function voucherMessage(FeeVoucher $voucher, ?MessageTemplate $template): string
    {
        return $this->renderer->render(
            $template?->body ?? self::FALLBACK_BODIES['voucher'],
            $this->voucherData($voucher)
        );
    }

    public function paymentMessage(FeePayment $payment, ?MessageTemplate $template): string
    {
        return $this->renderer->render(
            $template?->body ?? self::FALLBACK_BODIES['payment'],
            $this->paymentData($payment)
        );
    }

    /** Share counts for the current branch (initiation only). */
    public function shareSummary(): array
    {
        $base = MessageLog::query()->where('branch_id', $this->branchId());

        return [
            'shares_today' => (clone $base)->whereDate('shared_at', now()->toDateString())->count(),
            'shares_this_month' => (clone $base)
                ->whereBetween('shared_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'total_shares' => (clone $base)->count(),
        ];
    }

    /** History / share-log row serializer (exact props contract). */
    public function logRow(MessageLog $log): array
    {
        return [
            'id' => $log->id,
            'shared_at' => $log->shared_at?->toIso8601String(),
            'shared_at_label' => $log->shared_at?->format('d M Y, h:i A'),
            'student_id' => $log->student_id,
            'student_name' => $log->relationLoaded('student') ? $log->student?->name : null,
            'guardian_name' => $log->guardian_name,
            'guardian_phone' => $log->guardian_phone,
            'type' => $log->type,
            'reference_no' => $log->reference_no,
            'fee_voucher_id' => $log->fee_voucher_id,
            'fee_payment_id' => $log->fee_payment_id,
            'message_text' => $log->message_text,
            'shared_by_name' => $log->relationLoaded('sharedBy') ? $log->sharedBy?->name : null,
            'status' => $log->status,
        ];
    }
}
