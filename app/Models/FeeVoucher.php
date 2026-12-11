<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A monthly fee voucher. Two independent statuses:
 *  - lifecycle_status: draft | posted | cancelled (only posted counts
 *    as official dues on the dashboard / collection).
 *  - status: unpaid | partial | paid (derived from active payments).
 *
 * total_due = fee_amount - discount + late_fee, always server-computed.
 */
class FeeVoucher extends Model
{
    use BelongsToBranch, HasFactory;

    public const LIFECYCLES = ['draft', 'posted', 'cancelled'];

    protected $fillable = [
        'branch_id', 'student_id', 'student_fee_allocation_id', 'voucher_no',
        'month', 'fee_amount', 'discount', 'late_fee', 'total_due',
        'paid_amount', 'status', 'lifecycle_status', 'due_date', 'posted_at',
        'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'fee_amount' => 'integer',
            'discount' => 'integer',
            'late_fee' => 'integer',
            'total_due' => 'integer',
            'paid_amount' => 'integer',
            'due_date' => 'date',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(StudentFeeAllocation::class, 'student_fee_allocation_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeVoucherItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function activePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class)->where('status', 'active');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopePosted($query)
    {
        return $query->where('lifecycle_status', 'posted');
    }

    public function scopeDraft($query)
    {
        return $query->where('lifecycle_status', 'draft');
    }

    public function isPosted(): bool
    {
        return $this->lifecycle_status === 'posted';
    }

    public function isDraft(): bool
    {
        return $this->lifecycle_status === 'draft';
    }

    public function isCancelled(): bool
    {
        return $this->lifecycle_status === 'cancelled';
    }

    /** Remaining amount — always computed server-side, never trusted from the client. */
    public function getRemainingAttribute(): int
    {
        if ($this->isCancelled()) {
            return 0;
        }

        return max(0, $this->total_due - $this->paid_amount);
    }

    /**
     * Recompute paid_amount from ACTIVE payments only (cancelled
     * payments never count), re-derive the payment status, and save.
     * Call inside a transaction with the voucher row locked.
     */
    public function recalculatePaid(): void
    {
        $paid = (int) $this->payments()
            ->withoutGlobalScope(\App\Models\Scopes\BranchScope::class)
            ->where('status', 'active')
            ->sum('amount');

        $this->paid_amount = $paid;
        $this->status = $paid <= 0
            ? 'unpaid'
            : ($paid >= $this->total_due ? 'paid' : 'partial');
        $this->save();
    }

    /** Derive status from paid vs due. Call after any payment change. */
    public function refreshStatus(): void
    {
        $this->recalculatePaid();
    }
}
