<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'staff_member_id', 'date', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }
}
