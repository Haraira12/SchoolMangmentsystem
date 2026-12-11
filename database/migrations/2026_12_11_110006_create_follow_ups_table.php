<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name', 120);
            $table->string('contact_phone', 30)->nullable();
            $table->string('title', 150);
            $table->date('due_date');
            $table->string('status', 20)->default('pending'); // pending | done | cancelled
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'due_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
