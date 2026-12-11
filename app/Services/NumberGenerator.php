<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Sequential document numbers, per branch + year.
 *
 * Format is PREFIX-YEAR-0001 (e.g. ENQ-2026-0001, REG-2026-0001,
 * ADM-2026-0001). Prefixes/digits come from the branch Fee Settings
 * number formats (config/school.php fallback). The sequence is derived
 * from existing rows in the same branch+year — never hardcoded, never
 * guessed from the client.
 */
class NumberGenerator
{
    /**
     * @param  class-string  $model  Model class with the number column.
     */
    public static function next(string $model, string $column, string $prefix, int $branchId, int $digits = 4, ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $head = $prefix.'-'.$year.'-';

        return DB::transaction(function () use ($model, $column, $head, $branchId, $digits) {
            $max = 0;
            $numbers = $model::withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where($column, 'like', $head.'%')
                ->lockForUpdate()
                ->pluck($column);

            foreach ($numbers as $number) {
                $suffix = (int) substr((string) $number, strlen($head));
                if ($suffix > $max) {
                    $max = $suffix;
                }
            }

            return $head.str_pad($max + 1, $digits, '0', STR_PAD_LEFT);
        });
    }

    public static function nextEnquiryNo(int $branchId): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'inquiry');

        return static::next(\App\Models\Inquiry::class, 'enquiry_no', $cfg['prefix'], $branchId, $cfg['digits']);
    }

    public static function nextRegNo(int $branchId): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'registration');

        return static::next(\App\Models\Registration::class, 'reg_no', $cfg['prefix'], $branchId, $cfg['digits']);
    }

    public static function nextAdmissionNo(int $branchId): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'admission');

        return static::next(\App\Models\Student::class, 'admission_no', $cfg['prefix'], $branchId, $cfg['digits']);
    }

    /**
     * Next staff code for a branch: STF-{BRANCH_CODE}-001 (e.g. STF-MAIN-049).
     * Same pattern as the demo seed — sequence is derived from existing
     * rows in the branch, never hardcoded, never guessed from the client.
     */
    public static function nextStaffCode(int $branchId): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'staff');
        $code = \App\Models\Branch::where('id', $branchId)->value('code') ?? 'MAIN';
        $head = $cfg['prefix'].'-'.$code.'-';
        $digits = (int) $cfg['digits'];

        return DB::transaction(function () use ($branchId, $head, $digits) {
            $max = 0;
            $codes = \App\Models\StaffMember::withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('staff_code', 'like', $head.'%')
                ->lockForUpdate()
                ->pluck('staff_code');

            foreach ($codes as $c) {
                $suffix = (int) substr((string) $c, strlen($head));
                if ($suffix > $max) {
                    $max = $suffix;
                }
            }

            return $head.str_pad($max + 1, $digits, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Next voucher number for a branch + month (YYYY-MM):
     * VCH-{BRANCH_CODE}-{YYYYMM}-0001 — the same style as the existing
     * demo vouchers (VCH-MAIN-202612-0001). Prefix/digits come from
     * app(SettingsService::class)->numberFormat($branchId, 'voucher'). The sequence is derived from
     * existing rows under a row lock inside a transaction, so it never
     * collides with an existing number. Callers generating several
     * vouchers in one transaction should use voucherSequenceStart()
     * once and increment locally (still under the same lock).
     */
    public static function nextVoucherNo(int $branchId, string $month): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'voucher');
        $code = \App\Models\Branch::where('id', $branchId)->value('code') ?? 'MAIN';
        $head = $cfg['prefix'].'-'.$code.'-'.str_replace('-', '', $month).'-';
        $digits = (int) $cfg['digits'];

        return DB::transaction(function () use ($branchId, $head, $digits) {
            $seq = static::lockedSequence(\App\Models\FeeVoucher::class, 'voucher_no', $branchId, $head);

            return $head.str_pad($seq, $digits, '0', STR_PAD_LEFT);
        });
    }

    /**
     * First free voucher sequence for branch + month, with the matching
     * rows locked. Must be called inside a transaction; the caller then
     * formats numbers with formatVoucherNo() and increments locally.
     */
    public static function voucherSequenceStart(int $branchId, string $month): int
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'voucher');
        $code = \App\Models\Branch::where('id', $branchId)->value('code') ?? 'MAIN';
        $head = $cfg['prefix'].'-'.$code.'-'.str_replace('-', '', $month).'-';

        return static::lockedSequence(\App\Models\FeeVoucher::class, 'voucher_no', $branchId, $head);
    }

    public static function formatVoucherNo(int $branchId, string $month, int $sequence): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'voucher');
        $code = \App\Models\Branch::where('id', $branchId)->value('code') ?? 'MAIN';

        return $cfg['prefix'].'-'.$code.'-'.str_replace('-', '', $month).'-'
            .str_pad($sequence, (int) $cfg['digits'], '0', STR_PAD_LEFT);
    }

    /**
     * Next receipt number for a branch: RCP-{BRANCH_CODE}-0001 — the
     * same style as the existing demo receipts (RCP-MAIN-0001).
     * Prefix/digits from app(SettingsService::class)->numberFormat($branchId, 'receipt'); sequence
     * derived from existing rows under lock, never colliding.
     */
    public static function nextReceiptNo(int $branchId): string
    {
        $cfg = app(SettingsService::class)->numberFormat($branchId, 'receipt');
        $code = \App\Models\Branch::where('id', $branchId)->value('code') ?? 'MAIN';
        $head = $cfg['prefix'].'-'.$code.'-';
        $digits = (int) $cfg['digits'];

        return DB::transaction(function () use ($branchId, $head, $digits) {
            $seq = static::lockedSequence(\App\Models\FeePayment::class, 'receipt_no', $branchId, $head);

            return $head.str_pad($seq, $digits, '0', STR_PAD_LEFT);
        });
    }

    /** Max numeric suffix for $head + 1, rows locked (call in a transaction). */
    private static function lockedSequence(string $model, string $column, int $branchId, string $head): int
    {
        $max = 0;
        $numbers = $model::withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where($column, 'like', $head.'%')
            ->lockForUpdate()
            ->pluck($column);

        foreach ($numbers as $number) {
            $suffix = (int) substr((string) $number, strlen($head));
            if ($suffix > $max) {
                $max = $suffix;
            }
        }

        return $max + 1;
    }

    /** Next roll number in a class+section+branch (admitted students only). */
    public static function nextRollNo(int $branchId, string $class, string $section): string
    {
        $max = 0;
        $rolls = \App\Models\Student::withoutBranchScope()
            ->where('branch_id', $branchId)
            ->where('class', $class)
            ->where('section', $section)
            ->where('status', 'admitted')
            ->pluck('roll_no');

        foreach ($rolls as $roll) {
            $n = (int) $roll;
            if ($n > $max) {
                $max = $n;
            }
        }

        return str_pad($max + 1, 2, '0', STR_PAD_LEFT);
    }
}
