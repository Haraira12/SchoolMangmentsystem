<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InquiryFollowUp extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'inquiry_id', 'due_date', 'next_date',
        'response', 'note', 'follow_up_by',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'next_date' => 'date',
        ];
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function followUpByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follow_up_by');
    }
}
