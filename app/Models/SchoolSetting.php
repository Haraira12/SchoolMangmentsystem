<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Step 9 — General Settings: exactly one row per branch.
 *
 * Holds the branch's white-label identity (school name/logo/contact),
 * print, academic, fee, WhatsApp-template and notification settings.
 * Always resolve through SettingsService::forBranch() so defaults are
 * applied consistently (branch fields + config fallbacks).
 */
class SchoolSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'school_name', 'logo_path', 'address', 'phone', 'email',
        'session', 'timezone', 'date_format', 'currency', 'language',
        'print_logo_path', 'signature_path', 'header_text', 'footer_text',
        'accent_color', 'paper_size', 'bank_name', 'bank_account_number',
        'copy_school', 'copy_student', 'copy_bank',
        'show_guardian_phone', 'show_admission_no', 'show_roll_no', 'show_due_date',
        'session_start', 'session_end',
        'late_fee_amount', 'late_fee_grace_days', 'voucher_due_day', 'number_formats',
        'voucher_template_id', 'payment_template_id', 'reminder_template_id',
        'attach_pdf', 'include_message_text', 'guardian_phone_format',
        'voucher_share_reminder', 'payment_confirmation_share',
        'fee_reminder', 'follow_up_alerts',
    ];

    protected function casts(): array
    {
        return [
            'copy_school' => 'boolean',
            'copy_student' => 'boolean',
            'copy_bank' => 'boolean',
            'show_guardian_phone' => 'boolean',
            'show_admission_no' => 'boolean',
            'show_roll_no' => 'boolean',
            'show_due_date' => 'boolean',
            'session_start' => 'date:Y-m-d',
            'session_end' => 'date:Y-m-d',
            'late_fee_amount' => 'integer',
            'late_fee_grace_days' => 'integer',
            'voucher_due_day' => 'integer',
            'number_formats' => 'array',
            'attach_pdf' => 'boolean',
            'include_message_text' => 'boolean',
            'voucher_share_reminder' => 'boolean',
            'payment_confirmation_share' => 'boolean',
            'fee_reminder' => 'boolean',
            'follow_up_alerts' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function voucherTemplate(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'voucher_template_id');
    }

    public function paymentTemplate(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'payment_template_id');
    }

    public function reminderTemplate(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'reminder_template_id');
    }
}
