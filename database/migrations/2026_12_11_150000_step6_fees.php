<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 6 — Fees. Purely additive: existing structures / vouchers /
 * payments are extended and backfilled, never recreated, so the locked
 * December dashboard totals (posted vouchers) do not change.
 *
 * - fee_structures gains name / frequency / description (backfilled
 *   from fee_type; admission = one_time, annual = annual, exam = term,
 *   everything else monthly).
 * - student_fee_allocations + pivot: per-student fee plan (structures,
 *   discount rule, late-fee rule) per branch + session.
 * - fee_voucher_items: the heads a voucher was generated from.
 * - fee_vouchers gains allocation link, late_fee and a lifecycle
 *   (draft | posted | cancelled) separate from the payment status
 *   (unpaid | partial | paid). Existing vouchers with posted_at are
 *   posted; without it they are drafts.
 * - fee_payments gains status (active | cancelled) + cancel audit fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- fee_structures: name / frequency / description ----
        Schema::table('fee_structures', function (Blueprint $table) {
            if (! Schema::hasColumn('fee_structures', 'name')) {
                $table->string('name', 120)->nullable();
            }
            if (! Schema::hasColumn('fee_structures', 'frequency')) {
                $table->string('frequency', 20)->default('monthly'); // monthly|one_time|annual|term
            }
            if (! Schema::hasColumn('fee_structures', 'description')) {
                $table->string('description', 255)->nullable();
            }
        });

        $names = [
            'tuition' => 'Monthly Tuition',
            'admission' => 'Admission Fee',
            'annual' => 'Annual Fee',
            'exam' => 'Exam Fee',
        ];
        $frequencies = [
            'admission' => 'one_time',
            'annual' => 'annual',
            'exam' => 'term',
        ];
        foreach (DB::table('fee_structures')->whereNull('name')->get(['id', 'fee_type']) as $row) {
            DB::table('fee_structures')->where('id', $row->id)->update([
                'name' => $names[$row->fee_type] ?? ucfirst(str_replace('_', ' ', $row->fee_type)).' Fee',
                'frequency' => $frequencies[$row->fee_type] ?? 'monthly',
            ]);
        }

        // ---- student_fee_allocations + pivot ----
        if (! Schema::hasTable('student_fee_allocations')) {
            Schema::create('student_fee_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('student_id')->constrained()->cascadeOnDelete();
                $table->string('session', 20)->default('2026-27');
                $table->string('discount_type', 20)->default('none'); // none|percent|fixed
                $table->unsignedInteger('discount_value')->default(0);
                $table->unsignedInteger('late_fee_amount')->default(200);
                $table->unsignedInteger('late_fee_grace_days')->default(5);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['branch_id', 'student_id', 'session']);
                $table->index(['branch_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('student_fee_allocation_structures')) {
            Schema::create('student_fee_allocation_structures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_fee_allocation_id')
                    ->constrained('student_fee_allocations')->cascadeOnDelete();
                $table->foreignId('fee_structure_id')->constrained()->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['student_fee_allocation_id', 'fee_structure_id'], 'sfa_structure_unique');
            });
        }

        // ---- fee_vouchers: allocation link, late fee, lifecycle ----
        Schema::table('fee_vouchers', function (Blueprint $table) {
            if (! Schema::hasColumn('fee_vouchers', 'student_fee_allocation_id')) {
                $table->foreignId('student_fee_allocation_id')->nullable()
                    ->constrained('student_fee_allocations')->nullOnDelete();
            }
            if (! Schema::hasColumn('fee_vouchers', 'late_fee')) {
                $table->unsignedInteger('late_fee')->default(0);
            }
            if (! Schema::hasColumn('fee_vouchers', 'lifecycle_status')) {
                $table->string('lifecycle_status', 20)->default('posted'); // draft|posted|cancelled
            }
            if (! Schema::hasColumn('fee_vouchers', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable();
            }
            if (! Schema::hasColumn('fee_vouchers', 'cancelled_by')) {
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('fee_vouchers', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable();
            }
        });

        // Backfill lifecycle: posted_at present = posted, else draft.
        DB::table('fee_vouchers')->whereNotNull('posted_at')
            ->update(['lifecycle_status' => 'posted']);
        DB::table('fee_vouchers')->whereNull('posted_at')
            ->update(['lifecycle_status' => 'draft']);

        Schema::table('fee_vouchers', function (Blueprint $table) {
            $table->index(['branch_id', 'month', 'lifecycle_status'], 'fee_vouchers_branch_month_lifecycle_idx');
        });

        // ---- fee_voucher_items ----
        if (! Schema::hasTable('fee_voucher_items')) {
            Schema::create('fee_voucher_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('fee_voucher_id')->constrained()->cascadeOnDelete();
                $table->foreignId('fee_structure_id')->nullable()->constrained()->nullOnDelete();
                $table->string('head_name', 120);
                $table->string('fee_type', 40)->nullable();
                $table->string('frequency', 20)->nullable();
                $table->unsignedInteger('amount')->default(0);
                $table->timestamps();

                $table->index(['branch_id', 'fee_voucher_id']);
            });
        }

        // ---- fee_payments: status + cancel audit ----
        Schema::table('fee_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('fee_payments', 'status')) {
                $table->string('status', 20)->default('active'); // active|cancelled
            }
            if (! Schema::hasColumn('fee_payments', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable();
            }
            if (! Schema::hasColumn('fee_payments', 'cancelled_by')) {
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('fee_payments', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable();
            }
        });

        Schema::table('fee_payments', function (Blueprint $table) {
            $table->index(['branch_id', 'status', 'paid_at'], 'fee_payments_branch_status_paid_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_voucher_items');

        Schema::table('fee_payments', function (Blueprint $table) {
            $table->dropIndex('fee_payments_branch_status_paid_idx');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['status', 'cancelled_at', 'cancel_reason']);
        });

        Schema::table('fee_vouchers', function (Blueprint $table) {
            $table->dropIndex('fee_vouchers_branch_month_lifecycle_idx');
            $table->dropConstrainedForeignId('student_fee_allocation_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['late_fee', 'lifecycle_status', 'cancelled_at', 'cancel_reason']);
        });

        Schema::dropIfExists('student_fee_allocation_structures');
        Schema::dropIfExists('student_fee_allocations');

        Schema::table('fee_structures', function (Blueprint $table) {
            $table->dropColumn(['name', 'frequency', 'description']);
        });
    }
};
