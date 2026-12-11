<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffDegree extends Model
{
    use HasFactory;

    protected $fillable = [
        'staff_member_id', 'level', 'degree_name', 'university',
        'passing_year', 'marks_grade', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'passing_year' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
