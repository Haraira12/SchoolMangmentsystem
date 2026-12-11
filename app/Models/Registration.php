<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Registration extends Model
{
    use BelongsToBranch, HasFactory;

    public const STATUSES = ['registered', 'pending_admission', 'admitted', 'rejected'];

    protected $fillable = [
        'branch_id', 'reg_no', 'inquiry_id', 'student_id',
        'name', 'date_of_birth', 'gender', 'address', 'category',
        'religion', 'medium',
        'guardian_name', 'guardian_phone', 'guardian_cnic',
        'guardian_relation', 'guardian_occupation', 'whatsapp',
        'previous_school', 'class_applying', 'session', 'academic_year',
        'fee_type', 'status', 'reject_reason',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RegistrationDocument::class);
    }
}
