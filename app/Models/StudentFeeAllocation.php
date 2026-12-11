<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Per-student fee plan for one branch + session: which fee structures
 * apply, the discount rule and the late-fee rule. All money derived from
 * an allocation is recalculated server-side (see FeeService).
 */
class StudentFeeAllocation extends Model
{
    use BelongsToBranch, HasFactory;

    public const DISCOUNT_TYPES = ['none', 'percent', 'fixed'];

    protected $fillable = [
        'branch_id', 'student_id', 'session', 'discount_type',
        'discount_value', 'late_fee_amount', 'late_fee_grace_days', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'late_fee_amount' => 'integer',
            'late_fee_grace_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function structures(): BelongsToMany
    {
        return $this->belongsToMany(
            FeeStructure::class,
            'student_fee_allocation_structures',
            'student_fee_allocation_id',
            'fee_structure_id'
        )->withTimestamps();
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(FeeVoucher::class, 'student_fee_allocation_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
