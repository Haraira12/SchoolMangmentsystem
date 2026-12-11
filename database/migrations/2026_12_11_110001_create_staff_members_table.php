<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('staff_code', 30);
            $table->string('name', 120);
            $table->string('father_name', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10); // male | female
            $table->string('cnic', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('whatsapp', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('emergency_contact', 30)->nullable();
            $table->string('designation', 80);
            $table->string('department', 20); // teaching | admin | support
            $table->date('joining_date')->nullable();
            $table->string('employment_type', 20)->default('full_time');
            $table->string('status', 20)->default('active'); // active | on_leave | left
            $table->json('subjects')->nullable();
            $table->string('class_teacher_class', 20)->nullable();
            $table->string('class_teacher_section', 10)->nullable();
            $table->json('classes_taught')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'staff_code']);
            $table->index(['branch_id', 'department']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
    }
};
