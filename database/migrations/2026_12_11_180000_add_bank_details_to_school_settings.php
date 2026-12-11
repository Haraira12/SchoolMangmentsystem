<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee voucher bank details (per branch, white-label).
 *
 * The three-copy A4 landscape voucher prints the school's own bank
 * name + account number from Print Settings. Both stay nullable so
 * existing branches start blank and the voucher shows a clean blank
 * line until the school fills them in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_settings', function (Blueprint $table) {
            $table->string('bank_name')->nullable()->after('paper_size');
            $table->string('bank_account_number', 80)->nullable()->after('bank_name');
        });
    }

    public function down(): void
    {
        Schema::table('school_settings', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account_number']);
        });
    }
};
