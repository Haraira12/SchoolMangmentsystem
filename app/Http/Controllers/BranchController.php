<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    /** Switch the current branch. Super Admin only — branch users are locked to their own branch. */
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->branch_id) {
            abort(403, 'Your account is locked to its own branch.');
        }

        $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
        ]);

        $branch = Branch::where('id', $request->integer('branch_id'))
            ->where('is_active', true)
            ->firstOrFail();

        $request->session()->put('branch_id', $branch->id);

        AuditLog::record('branch_switch', 'Switched to branch '.$branch->name, $branch->id);

        return redirect()->back()->with('success', 'Switched to '.$branch->name.'.');
    }
}
