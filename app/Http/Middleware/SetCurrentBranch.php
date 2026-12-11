<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Support\CurrentBranch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentBranch
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            if ($user->branch_id) {
                // Branch users are locked to their own branch — they can
                // never switch into another branch's data.
                $branchId = (int) $user->branch_id;
            } else {
                // Super Admin: session branch, validated, else parent branch.
                $sessionBranch = $request->session()->get('branch_id');
                $branchId = $sessionBranch
                    && Branch::where('id', $sessionBranch)->where('is_active', true)->exists()
                    ? (int) $sessionBranch
                    : (int) (Branch::where('is_parent', true)->value('id')
                        ?? Branch::where('is_active', true)->orderBy('id')->value('id'));
            }

            CurrentBranch::set($branchId);
            $request->session()->put('branch_id', $branchId);
        }

        return $next($request);
    }
}
