<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Branches + roles/permissions + users first (UserSeeder assigns
     * roles), then the full demo dataset (students, staff, fees,
     * attendance, follow-ups, activity) for the Dashboard milestone.
     */
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            RolePermissionSeeder::class,
            UserSeeder::class,
            DemoDataSeeder::class,
            StudentModuleSeeder::class,
            // After StudentModuleSeeder: it creates the class_sections this
            // seeder uses for class-teacher assignments.
            StaffModuleSeeder::class,
            // Step 5: unallocates 6 existing Main students (no new rows,
            // dashboard totals unchanged) for the Allocate demo.
            ClassSectionSeeder::class,
            // Step 6: fee structures/allocations/items + next-month draft
            // vouchers (idempotent, additive — December totals unchanged).
            FeeModuleSeeder::class,
            // Step 7: communication templates per branch + demo share
            // history on Main (idempotent, additive — totals unchanged).
            CommunicationSeeder::class,
            // Step 9: per-branch school_settings + default subjects
            // (idempotent — never overwrites admin changes).
            SettingsSeeder::class,
        ]);
    }
}
