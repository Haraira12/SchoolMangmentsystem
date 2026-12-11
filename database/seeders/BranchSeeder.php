<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        Branch::firstOrCreate(
            ['code' => 'MAIN'],
            [
                'name' => 'Main Campus',
                'is_parent' => true,
                'phone' => '042-0000000',
                'address' => 'Lahore',
                'email' => 'info@school.local',
                'session' => '2026-27',
                'timezone' => 'Asia/Karachi',
                'date_format' => 'd M Y',
                'currency' => 'PKR',
                'language' => 'en',
                'is_active' => true,
            ],
        );

        Branch::firstOrCreate(
            ['code' => 'SUB-01'],
            [
                'name' => 'Sub Campus 1',
                'is_parent' => false,
                'phone' => '042-0000001',
                'address' => 'Lahore',
                'email' => 'sub1@school.local',
                'session' => '2026-27',
                'timezone' => 'Asia/Karachi',
                'date_format' => 'd M Y',
                'currency' => 'PKR',
                'language' => 'en',
                'is_active' => true,
            ],
        );
    }
}
