<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 9 — General Settings.
 *
 * school_settings: exactly one row per branch (white-label identity,
 * print, academic, fee, WhatsApp-template and notification settings).
 * subjects: branch-scoped subject list (Staff form options).
 * users: is_active (deactivated users cannot sign in) + last_login_at.
 *
 * MySQL 8 safe: no SQLite-only constructs, json column, FK cascades.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();

            // School / Campus identity (per branch, white-label).
            $table->string('school_name')->default('School Name');
            $table->string('logo_path')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('session')->default('2026-27');
            $table->string('timezone')->default('Asia/Karachi');
            $table->string('date_format')->default('d M Y');
            $table->string('currency')->default('PKR');
            $table->string('language')->default('en');

            // Print settings (every print page / PDF).
            $table->string('print_logo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('header_text')->nullable();
            $table->string('footer_text')->nullable();
            $table->string('accent_color', 7)->default('#0f766e');
            $table->string('paper_size', 20)->default('a4');
            $table->boolean('copy_school')->default(true);
            $table->boolean('copy_student')->default(true);
            $table->boolean('copy_bank')->default(true);
            $table->boolean('show_guardian_phone')->default(true);
            $table->boolean('show_admission_no')->default(true);
            $table->boolean('show_roll_no')->default(true);
            $table->boolean('show_due_date')->default(true);

            // Academic settings.
            $table->date('session_start')->nullable();
            $table->date('session_end')->nullable();

            // Fee settings (defaults; allocation rules still override).
            $table->unsignedInteger('late_fee_amount')->default(200);
            $table->unsignedSmallInteger('late_fee_grace_days')->default(5);
            $table->unsignedTinyInteger('voucher_due_day')->default(10);
            $table->json('number_formats')->nullable();

            // WhatsApp settings — template selection only, NO provider/API.
            $table->foreignId('voucher_template_id')->nullable()
                ->constrained('message_templates')->nullOnDelete();
            $table->foreignId('payment_template_id')->nullable()
                ->constrained('message_templates')->nullOnDelete();
            $table->foreignId('reminder_template_id')->nullable()
                ->constrained('message_templates')->nullOnDelete();
            $table->boolean('attach_pdf')->default(true);
            $table->boolean('include_message_text')->default(true);
            $table->string('guardian_phone_format', 30)->default('international');

            // Notification settings.
            $table->boolean('voucher_share_reminder')->default(true);
            $table->boolean('payment_confirmation_share')->default(true);
            $table->boolean('fee_reminder')->default(true);
            $table->boolean('follow_up_alerts')->default(true);

            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
        });

        // Display label for roles (custom roles created in Settings).
        if (Schema::hasTable('roles') && ! Schema::hasColumn('roles', 'label')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->string('label')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'last_login_at']);
        });
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('school_settings');
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'label')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('label');
            });
        }
    }
};
