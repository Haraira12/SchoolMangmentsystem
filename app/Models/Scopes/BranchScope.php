<?php

namespace App\Models\Scopes;

use App\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global branch scope: when a current branch is bound for the request,
 * every query on a branch-owned table is restricted to that branch.
 * This is the server-side guarantee against cross-branch leaks — no
 * controller may rely on the UI to hide another branch's data.
 */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $branchId = CurrentBranch::id();

        if ($branchId !== null) {
            $builder->where($model->qualifyColumn('branch_id'), $branchId);
        }
    }
}
