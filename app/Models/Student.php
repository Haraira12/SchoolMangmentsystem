<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'registration_id', 'admission_no', 'roll_no', 'name', 'gender',
        'date_of_birth', 'class', 'section', 'guardian_name',
        'guardian_phone', 'email', 'address', 'status', 'admission_date',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'admission_date' => 'date',
        ];
    }

    public function feeVouchers(): HasMany
    {
        return $this->hasMany(FeeVoucher::class);
    }

    public function feePayments(): HasMany
    {
        return $this->hasMany(FeePayment::class);
    }

    public function feeAllocations(): HasMany
    {
        return $this->hasMany(StudentFeeAllocation::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function scopeAdmitted($query)
    {
        return $query->where('status', 'admitted');
    }
}
