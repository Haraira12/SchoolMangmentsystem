<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffMember extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'staff_code', 'name', 'father_name', 'date_of_birth',
        'gender', 'cnic', 'phone', 'whatsapp', 'email', 'address',
        'emergency_contact', 'designation', 'department', 'joining_date',
        'employment_type', 'status', 'subjects', 'class_teacher_class',
        'class_teacher_section', 'classes_taught', 'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'subjects' => 'array',
            'classes_taught' => 'array',
        ];
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    /** Degrees, highest first by sort_order. */
    public function degrees(): HasMany
    {
        return $this->hasMany(StaffDegree::class)->orderBy('sort_order')->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StaffDocument::class)->orderBy('id');
    }

    public function attendanceOn(string $date): ?StaffAttendance
    {
        return $this->attendances()->whereDate('date', $date)->first();
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
