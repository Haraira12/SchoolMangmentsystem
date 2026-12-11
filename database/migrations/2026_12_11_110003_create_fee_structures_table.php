<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('class', 20);
            $table->string('fee_type', 40); // tuition | admission | annual | exam
            $table->unsignedInteger('amount'); // PKR, whole rupees
            $table->string('session', 20)->default('2026-27');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'class', 'fee_type', 'session']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_structures');
    }
};
