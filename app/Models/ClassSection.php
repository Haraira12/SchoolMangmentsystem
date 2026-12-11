<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassSection extends Model
{
    use BelongsToBranch, HasFactory;

    protected $fillable = ['branch_id', 'class', 'section', 'capacity'];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    /** Distinct classes offered in the current branch, numeric order. */
    public static function classesForBranch(): array
    {
        return static::query()->distinct()->orderByRaw('CAST(class AS INTEGER)')
            ->pluck('class')->values()->all();
    }

    public static function sectionsForClass(string $class): array
    {
        return static::query()->where('class', $class)->orderBy('section')
            ->pluck('section')->values()->all();
    }
}
