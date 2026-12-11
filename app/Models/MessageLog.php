<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Step 7 — one share action from the device native share sheet.
 *
 * Locked design: there is no WhatsApp provider/API, so the system
 * cannot know delivery. Status is always 'shared' (initiation only) —
 * never faked delivered/read. Guardian name/phone and reference_no are
 * filled server-side from the student / voucher / payment records.
 */
class MessageLog extends Model
{
    use BelongsToBranch, HasFactory;

    public const TYPES = ['voucher', 'payment', 'general', 'reminder'];

    protected $fillable = [
        'branch_id', 'student_id', 'guardian_name', 'guardian_phone',
        'type', 'reference_no', 'fee_voucher_id', 'fee_payment_id',
        'message_template_id', 'message_text', 'shared_by', 'status',
        'shared_at',
    ];

    protected function casts(): array
    {
        return ['shared_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FeeVoucher::class, 'fee_voucher_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class, 'fee_payment_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    public function sharedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }
}
