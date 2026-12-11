<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One fee head on a voucher, snapshotted at generation time — later
 * structure edits never rewrite an already-generated voucher.
 */
class FeeVoucherItem extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'fee_voucher_id', 'fee_structure_id', 'head_name',
        'fee_type', 'frequency', 'amount',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FeeVoucher::class, 'fee_voucher_id');
    }

    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }
}
