<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('voucher_no', 30);
            $table->string('month', 7); // YYYY-MM, e.g. 2026-12
            $table->unsignedInteger('fee_amount'); // PKR
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total_due'); // fee_amount - discount (server-computed)
            $table->unsignedInteger('paid_amount')->default(0);
            $table->string('status', 20)->default('unpaid'); // paid | partial | unpaid
            $table->date('due_date')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'voucher_no']);
            $table->unique(['branch_id', 'student_id', 'month']);
            $table->index(['branch_id', 'month', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_vouchers');
    }
};
