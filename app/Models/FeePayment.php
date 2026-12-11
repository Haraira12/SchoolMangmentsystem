<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A fee collection against a voucher. Cancelled payments stay on the
 * record (with reason) but never count toward paid totals or trends.
 * New collections accept cash | bank | card; legacy rows may carry
 * 'online' and are displayed as-is.
 */
class FeePayment extends Model
{
    use BelongsToBranch, HasFactory;

    public const METHODS = ['cash', 'bank', 'card'];

    protected $fillable = [
        'branch_id', 'fee_voucher_id', 'student_id', 'receipt_no',
        'amount', 'method', 'paid_at', 'collected_by',
        'status', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FeeVoucher::class, 'fee_voucher_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function collectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
