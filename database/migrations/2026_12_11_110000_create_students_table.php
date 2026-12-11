<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('admission_no', 30);
            $table->string('roll_no', 20)->nullable();
            $table->string('name', 120);
            $table->string('gender', 10); // male | female
            $table->date('date_of_birth')->nullable();
            $table->string('class', 20);
            $table->string('section', 10)->default('A');
            $table->string('guardian_name', 120)->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('status', 20)->default('admitted'); // admitted | left | alumni
            $table->date('admission_date')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'admission_no']);
            $table->index(['branch_id', 'class', 'section']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
