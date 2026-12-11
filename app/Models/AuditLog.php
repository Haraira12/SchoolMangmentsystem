<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = [
        'branch_id', 'user_id', 'action', 'description',
        'model_type', 'model_id', 'changes', 'ip',
    ];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, string $description, ?int $branchId = null, ?Model $model = null, ?array $changes = null): self
    {
        return static::withoutBranchScope()->create([
            'branch_id' => $branchId,
            'user_id' => auth()->id(),
            'action' => $action,
            'description' => $description,
            'model_type' => $model ? $model::class : null,
            'model_id' => $model?->getKey(),
            'changes' => $changes,
            'ip' => request()->ip(),
        ]);
    }
}
