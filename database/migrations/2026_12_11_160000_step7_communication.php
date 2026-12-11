<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 7 — Communication.
 *
 * No WhatsApp provider / API / gateway (locked decision): sharing uses
 * the device native share sheet with a generated PDF attached, so the
 * system can only log share INITIATION. message_logs.status is always
 * 'shared' — never a faked delivered/read state.
 *
 * - message_templates: per-branch reusable message bodies with
 *   {placeholder} tokens (voucher | payment | general | reminder).
 * - message_logs: one row per share action, guardian + reference
 *   filled server-side from the student / voucher / payment records.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('message_templates')) {
            Schema::create('message_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('type', 20)->default('general'); // voucher|payment|general|reminder
                $table->text('body');
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['branch_id', 'type']);
            });
        }

        if (! Schema::hasTable('message_logs')) {
            Schema::create('message_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
                $table->string('guardian_name', 120)->nullable();
                $table->string('guardian_phone', 30)->nullable();
                $table->string('type', 20)->default('general'); // voucher|payment|general|reminder
                $table->string('reference_no', 60)->nullable(); // voucher_no / receipt_no
                $table->foreignId('fee_voucher_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('fee_payment_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('message_template_id')->nullable()
                    ->constrained('message_templates')->nullOnDelete();
                $table->text('message_text');
                $table->foreignId('shared_by')->nullable()->constrained('users')->nullOnDelete();
                // Share initiation only — delivery is unknowable by design.
                $table->string('status', 20)->default('shared');
                $table->timestamp('shared_at')->nullable();
                $table->timestamps();

                $table->index(['branch_id', 'shared_at']);
                $table->index(['branch_id', 'type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
        Schema::dropIfExists('message_templates');
    }
};
