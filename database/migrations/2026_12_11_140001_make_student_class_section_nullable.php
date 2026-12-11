<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 5 — an admitted student can exist WITHOUT a class/section until
 * allocated (Allocate page). class/section become nullable; roll_no was
 * already nullable. Students keep their admitted status, so dashboard
 * totals do not change.
 *
 * Driver-aware: SQLite (local dev) supports ->change() natively in
 * Laravel 13, but MySQL needs doctrine/dbal for ->change() — which is
 * not installed — so MySQL gets plain ALTER TABLE statements instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE students MODIFY `class` VARCHAR(20) NULL, MODIFY `section` VARCHAR(10) NULL');
        } else {
            Schema::table('students', function (Blueprint $table) {
                $table->string('class', 20)->nullable()->change();
                $table->string('section', 10)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE students MODIFY `class` VARCHAR(20) NOT NULL, MODIFY `section` VARCHAR(10) NOT NULL');
        } else {
            Schema::table('students', function (Blueprint $table) {
                $table->string('class', 20)->nullable(false)->change();
                $table->string('section', 10)->nullable(false)->change();
            });
        }
    }
};
