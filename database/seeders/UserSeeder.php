<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Seeded Super Admin (demo credentials — change immediately after
        // first login; see README.md). branch_id is null: Super Admin
        // sees all branches and may switch between them.
        $admin = User::firstOrCreate(
            ['email' => 'admin@school.local'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('Admin@123'),
                'branch_id' => null,
                'email_verified_at' => now(),
            ],
        );

        $admin->assignRole('super_admin');

        $main = Branch::where('code', 'MAIN')->first();

        if ($main) {
            // Demo Branch Admin — locked to Main Campus, may not switch.
            $branchAdmin = User::firstOrCreate(
                ['email' => 'branchadmin@school.local'],
                [
                    'name' => 'Branch Admin',
                    'password' => Hash::make('Admin@123'),
                    'branch_id' => $main->id,
                    'email_verified_at' => now(),
                ],
            );
            $branchAdmin->assignRole('branch_admin');

            // Demo Accountant — fees only, locked to Main Campus.
            $accountant = User::firstOrCreate(
                ['email' => 'accountant@school.local'],
                [
                    'name' => 'Accountant',
                    'password' => Hash::make('Admin@123'),
                    'branch_id' => $main->id,
                    'email_verified_at' => now(),
                ],
            );
            $accountant->assignRole('accountant');
        }
    }
}
