<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeStructure extends Model
{
    use BelongsToBranch, HasFactory;

    public const FREQUENCIES = ['monthly', 'one_time', 'annual', 'term'];

    protected $fillable = [
        'branch_id', 'name', 'class', 'fee_type', 'amount', 'frequency',
        'description', 'session', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'amount' => 'integer',
        ];
    }

    public function allocations(): BelongsToMany
    {
        return $this->belongsToMany(
            StudentFeeAllocation::class,
            'student_fee_allocation_structures',
            'fee_structure_id',
            'student_fee_allocation_id'
        )->withTimestamps();
    }

    public function voucherItems(): HasMany
    {
        return $this->hasMany(FeeVoucherItem::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Display name — falls back to a label derived from fee_type. */
    public function getDisplayNameAttribute(): string
    {
        if ($this->name) {
            return $this->name;
        }

        return match ($this->fee_type) {
            'tuition' => 'Monthly Tuition',
            'admission' => 'Admission Fee',
            'annual' => 'Annual Fee',
            'exam' => 'Exam Fee',
            default => ucfirst(str_replace('_', ' ', (string) $this->fee_type)).' Fee',
        };
    }
}
