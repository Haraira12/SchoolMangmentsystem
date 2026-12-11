<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffDocument extends Model
{
    use HasFactory;

    public const TYPES = [
        'cnic' => 'CNIC Copy',
        'degree' => 'Degree / Certificate',
        'experience' => 'Experience Letter',
        'other' => 'Other Document',
    ];

    protected $fillable = [
        'staff_member_id', 'type', 'original_name', 'stored_path', 'mime', 'size',
    ];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function staffMember(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
