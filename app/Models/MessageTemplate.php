<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Step 7 — a reusable parent-message template for one branch.
 * Body carries {placeholder} tokens rendered by TemplateRenderer.
 * One default per branch + type (enforced in the controller/seeder).
 */
class MessageTemplate extends Model
{
    use BelongsToBranch, HasFactory;

    public const TYPES = ['voucher', 'payment', 'general', 'reminder'];

    protected $fillable = [
        'branch_id', 'name', 'type', 'body', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }
}
