<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inquiry extends Model
{
    use BelongsToBranch, HasFactory;

    public const STATUSES = ['new', 'contacted', 'visited', 'converted', 'rejected'];
    public const SOURCES = ['walk-in', 'phone', 'referral', 'online'];

    protected $fillable = [
        'branch_id', 'enquiry_no', 'student_name', 'father_name',
        'date_of_birth', 'gender', 'class_applying', 'previous_school',
        'phone', 'whatsapp', 'email', 'address', 'source', 'remarks',
        'follow_up_date', 'status', 'reject_reason', 'assigned_to',
        'converted_registration_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'follow_up_date' => 'date',
        ];
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(InquiryFollowUp::class)->orderBy('due_date');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function convertedRegistration(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'converted_registration_id');
    }

    public function scopeByStatus($query, ?string $status)
    {
        return $status ? $query->where('status', $status) : $query;
    }
}
