<?php

namespace App\Support;

/**
 * Current branch for the request, resolved by SetCurrentBranch middleware.
 * Stored in the app container (rebuilt per request), never in a static —
 * so nothing leaks between requests on a long-running server.
 *
 * Rules (locked): branch users are locked to their own branch_id; Super
 * Admin (branch_id null) uses the session branch, defaulting to the parent
 * (Main Campus) branch. When nothing is bound (console / seeders), there
 * is no scoping — seeders and tests set it explicitly.
 */
class CurrentBranch
{
    public static function id(): ?int
    {
        if (! app()->bound('current_branch_id')) {
            return null;
        }

        $id = app('current_branch_id');

        return $id !== null ? (int) $id : null;
    }

    public static function set(?int $id): void
    {
        app()->instance('current_branch_id', $id);
    }
}
