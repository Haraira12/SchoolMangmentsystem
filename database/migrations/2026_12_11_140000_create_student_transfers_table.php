<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // "From" is null when the student had no allocation yet
            // (kept nullable for history completeness).
            $table->string('from_class', 20)->nullable();
            $table->string('from_section', 10)->nullable();
            $table->string('from_roll_no', 20)->nullable();
            $table->string('to_class', 20);
            $table->string('to_section', 10);
            $table->string('to_roll_no', 20);
            $table->text('reason');
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'student_id']);
            $table->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_transfers');
    }
};
