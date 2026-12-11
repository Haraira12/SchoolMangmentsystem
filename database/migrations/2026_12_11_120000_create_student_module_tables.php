<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('class', 20);
            $table->string('section', 10);
            $table->unsignedInteger('capacity')->default(45);
            $table->timestamps();

            $table->unique(['branch_id', 'class', 'section']);
        });

        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('enquiry_no', 30);
            $table->string('student_name', 120);
            $table->string('father_name', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable(); // male | female
            $table->string('class_applying', 20);
            $table->string('previous_school', 150)->nullable();
            $table->string('phone', 30);
            $table->string('whatsapp', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('source', 20)->default('walk-in'); // walk-in | phone | referral | online
            $table->text('remarks')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->string('status', 20)->default('new'); // new | contacted | visited | converted | rejected
            $table->text('reject_reason')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('converted_registration_id')->nullable()->constrained('registrations')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'enquiry_no']);
            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'follow_up_date']);
        });

        Schema::create('inquiry_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->date('next_date')->nullable();
            $table->string('response', 50)->nullable(); // e.g. interested | not_interested | no_answer | will_visit
            $table->text('note')->nullable();
            $table->foreignId('follow_up_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'due_date']);
            $table->index(['inquiry_id', 'due_date']);
        });

        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('reg_no', 30);
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            // Personal
            $table->string('name', 120);
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10); // male | female
            $table->string('address', 255)->nullable();
            $table->string('category', 50)->nullable();
            $table->string('religion', 50)->nullable();
            $table->string('medium', 20)->nullable(); // english | urdu
            // Guardian
            $table->string('guardian_name', 120);
            $table->string('guardian_phone', 30);
            $table->string('guardian_cnic', 20)->nullable();
            $table->string('guardian_relation', 30)->nullable();
            $table->string('guardian_occupation', 100)->nullable();
            $table->string('whatsapp', 30)->nullable();
            // Academic
            $table->string('previous_school', 150)->nullable();
            $table->string('class_applying', 20);
            $table->string('session', 20)->default('2026-27');
            $table->string('academic_year', 20)->nullable();
            $table->string('fee_type', 30)->nullable();
            $table->string('status', 20)->default('registered'); // registered | pending_admission | admitted | rejected
            $table->text('reject_reason')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'reg_no']);
            $table->index(['branch_id', 'status']);
            $table->index(['branch_id', 'class_applying']);
        });

        Schema::create('registration_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // birth_certificate | cnic_copy | photo | previous_report | other
            $table->string('status', 20)->default('pending'); // received | pending
            $table->string('file_path', 255)->nullable();
            $table->timestamps();

            $table->unique(['registration_id', 'type']);
        });

        // Link admitted students back to their registration (profile tabs
        // read personal/guardian/academic detail from the registration).
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('registration_id')->nullable()->after('branch_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registration_id');
        });
        Schema::dropIfExists('registration_documents');
        Schema::dropIfExists('registrations');
        Schema::dropIfExists('inquiry_follow_ups');
        Schema::dropIfExists('inquiries');
        Schema::dropIfExists('class_sections');
    }
};
