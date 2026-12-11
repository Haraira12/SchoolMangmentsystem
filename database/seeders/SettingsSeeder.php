<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Subject;
use App\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Step 9 — General Settings seed (idempotent, additive).
 *
 * One school_settings row per branch, created from the branch's own
 * fields + config defaults (visual defaults unchanged: "School Name"
 * placeholder, teal accent, A4, fee defaults from config), plus the
 * default subject list per branch. Existing rows are never touched,
 * so re-running never overwrites an admin's settings.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = app(SettingsService::class);

        foreach (Branch::all() as $branch) {
            $settings->forBranch($branch);

            foreach (SettingsService::DEFAULT_SUBJECTS as $name) {
                Subject::withoutBranchScope()->firstOrCreate(
                    ['branch_id' => $branch->id, 'name' => $name],
                    ['is_active' => true],
                );
            }
        }
    }
}
