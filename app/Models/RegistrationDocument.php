<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationDocument extends Model
{
    use BelongsToBranch, HasFactory;

    public const TYPES = [
        'birth_certificate' => 'Birth Certificate',
        'cnic_copy' => 'Guardian CNIC Copy',
        'photo' => 'Student Photo',
        'previous_report' => 'Previous School Report',
        'other' => 'Other Document',
    ];

    protected $fillable = ['branch_id', 'registration_id', 'type', 'status', 'file_path'];

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
