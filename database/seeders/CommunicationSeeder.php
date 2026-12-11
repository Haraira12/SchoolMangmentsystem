<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Models\MessageLog;
use App\Models\MessageTemplate;
use App\Models\Student;
use App\Models\User;
use App\Services\TemplateRenderer;
use Illuminate\Database\Seeder;

/**
 * Step 7 — Communication defaults.
 *
 * Idempotent + additive: default templates per branch (firstOrCreate
 * on branch + name) and a few demo share-log rows on the Main branch
 * from real students/vouchers/payments so History is not empty.
 * Touches no fee/student data — dashboard totals unchanged. Status
 * is 'shared' (initiation only; no provider, delivery unknowable).
 */
class CommunicationSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'name' => 'Fee Voucher Notification',
                'type' => 'voucher',
                'is_default' => true,
                'body' => "Assalam-o-Alaikum {guardian_name},\n\nThe fee voucher for {student_name} (Class {class}-{section}) for {month} is ready.\nVoucher No: {voucher_no}\nAmount: {amount}\nDue Date: {due_date}\n\nThe voucher PDF is attached. Please pay by the due date to avoid a late fee. Thank you.\n{school_name}",
            ],
            [
                'name' => 'Payment Confirmation',
                'type' => 'payment',
                'is_default' => true,
                'body' => "Assalam-o-Alaikum {guardian_name},\n\nWe have received the fee payment for {student_name} (Class {class}-{section}) for {month}.\nReceipt No: {receipt_no}\nAmount Paid: {amount}\nRemaining Balance: {remaining}\n\nThe receipt PDF is attached. Thank you.\n{school_name}",
            ],
            [
                'name' => 'Fee Reminder',
                'type' => 'reminder',
                'is_default' => true,
                'body' => "Assalam-o-Alaikum {guardian_name},\n\nThis is a gentle reminder that the fee for {student_name} (Class {class}-{section}) for {month} is still pending.\nVoucher No: {voucher_no}\nRemaining Amount: {remaining}\nDue Date: {due_date}\n\nPlease clear the balance at your earliest convenience. Thank you.\n{school_name}",
            ],
            [
                'name' => 'Holiday Notice',
                'type' => 'general',
                'is_default' => true,
                'body' => "Assalam-o-Alaikum {guardian_name},\n\nThis is to inform you that the school will remain closed for a holiday. Classes for {student_name} (Class {class}-{section}) will resume as per the regular timetable after the holiday.\n\nThank you.\n{school_name}",
            ],
            [
                'name' => 'Parent Meeting Invitation',
                'type' => 'general',
                'is_default' => false,
                'body' => "Assalam-o-Alaikum {guardian_name},\n\nYou are invited to a parent meeting at the school regarding {student_name} (Class {class}-{section}). Your presence will help us discuss your child's progress together.\n\nPlease confirm your availability. Thank you.\n{school_name}",
            ],
        ];

        foreach (Branch::all() as $branch) {
            foreach ($templates as $template) {
                MessageTemplate::withoutBranchScope()->firstOrCreate(
                    ['branch_id' => $branch->id, 'name' => $template['name']],
                    [
                        'type' => $template['type'],
                        'body' => $template['body'],
                        'is_default' => $template['is_default'],
                    ]
                );
            }
        }

        $this->seedDemoLogs();
    }

    /** A few realistic share rows on Main, only if history is empty. */
    private function seedDemoLogs(): void
    {
        $main = Branch::where('code', 'MAIN')->first();
        $admin = User::where('email', 'admin@school.local')->first();
        if (! $main || ! $admin) {
            return;
        }
        if (MessageLog::withoutBranchScope()->where('branch_id', $main->id)->exists()) {
            return;
        }

        $renderer = app(TemplateRenderer::class);
        $schoolName = (string) config('school.name');
        $templateFor = fn (string $type) => MessageTemplate::withoutBranchScope()
            ->where('branch_id', $main->id)->where('type', $type)
            ->orderByDesc('is_default')->first();

        $dataFor = function (?Student $student, array $extra) use ($schoolName) {
            return array_merge([
                'student_name' => $student?->name,
                'guardian_name' => $student?->guardian_name,
                'class' => $student?->class,
                'section' => $student?->section,
                'school_name' => $schoolName,
            ], $extra);
        };

        // Voucher shares (posted vouchers, newest month first).
        $voucherTemplate = $templateFor('voucher');
        $vouchers = FeeVoucher::withoutBranchScope()
            ->where('branch_id', $main->id)->posted()
            ->with('student')
            ->orderByDesc('month')->orderBy('id')
            ->limit(3)->get();
        foreach ($vouchers as $i => $voucher) {
            $student = $voucher->student;
            if (! $student) {
                continue;
            }
            MessageLog::withoutBranchScope()->create([
                'branch_id' => $main->id,
                'student_id' => $student->id,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'type' => 'voucher',
                'reference_no' => $voucher->voucher_no,
                'fee_voucher_id' => $voucher->id,
                'message_template_id' => $voucherTemplate?->id,
                'message_text' => $renderer->render($voucherTemplate->body, $dataFor($student, [
                    'voucher_no' => $voucher->voucher_no,
                    'amount' => (int) $voucher->total_due,
                    'remaining' => $voucher->remaining,
                    'due_date' => $voucher->due_date?->format('Y-m-d'),
                    'month' => \Illuminate\Support\Carbon::createFromFormat('Y-m', $voucher->month)->format('F Y'),
                ])),
                'shared_by' => $admin->id,
                'status' => 'shared',
                'shared_at' => now()->subDays(2)->subHours($i * 3),
            ]);
        }

        // Payment confirmations (latest active payments).
        $paymentTemplate = $templateFor('payment');
        $payments = FeePayment::withoutBranchScope()
            ->where('branch_id', $main->id)->active()
            ->with(['student', 'voucher'])
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->limit(2)->get();
        foreach ($payments as $i => $payment) {
            $student = $payment->student;
            if (! $student) {
                continue;
            }
            MessageLog::withoutBranchScope()->create([
                'branch_id' => $main->id,
                'student_id' => $student->id,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'type' => 'payment',
                'reference_no' => $payment->receipt_no,
                'fee_voucher_id' => $payment->fee_voucher_id,
                'fee_payment_id' => $payment->id,
                'message_template_id' => $paymentTemplate?->id,
                'message_text' => $renderer->render($paymentTemplate->body, $dataFor($student, [
                    'voucher_no' => $payment->voucher?->voucher_no,
                    'receipt_no' => $payment->receipt_no,
                    'amount' => (int) $payment->amount,
                    'remaining' => $payment->voucher ? $payment->voucher->remaining : 0,
                    'month' => $payment->voucher
                        ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $payment->voucher->month)->format('F Y')
                        : null,
                ])),
                'shared_by' => $admin->id,
                'status' => 'shared',
                'shared_at' => now()->subDay()->subHours($i * 2),
            ]);
        }

        // One general parent message.
        $generalTemplate = $templateFor('general');
        $student = Student::withoutBranchScope()
            ->where('branch_id', $main->id)->admitted()
            ->whereNotNull('guardian_phone')->orderBy('id')->first();
        if ($student && $generalTemplate) {
            MessageLog::withoutBranchScope()->create([
                'branch_id' => $main->id,
                'student_id' => $student->id,
                'guardian_name' => $student->guardian_name,
                'guardian_phone' => $student->guardian_phone,
                'type' => 'general',
                'reference_no' => null,
                'message_template_id' => $generalTemplate->id,
                'message_text' => $renderer->render($generalTemplate->body, $dataFor($student, [])),
                'shared_by' => $admin->id,
                'status' => 'shared',
                'shared_at' => now()->subHours(5),
            ]);
        }
    }
}
