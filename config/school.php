<?php

return [
    /*
     * Display identity. These are placeholders until the school sets its
     * own name/logo in General Settings → School / Campus Settings
     * (per-branch, white-label). Never hardcode a person's name here.
     */
    'name' => env('SCHOOL_NAME', 'School Name'),
    'session' => env('SCHOOL_SESSION', '2026-27'),
    'currency' => env('SCHOOL_CURRENCY', 'PKR'),
    'timezone' => env('SCHOOL_TIMEZONE', 'Asia/Karachi'),
    'date_format' => env('SCHOOL_DATE_FORMAT', 'd M Y'),

    /*
     * Sequential document numbers (PREFIX-YEAR-0001). Change the prefix or
     * digit count here — controllers and views never hardcode a format.
     */
    'numbers' => [
        'inquiry' => ['prefix' => env('ENQUIRY_PREFIX', 'ENQ'), 'digits' => 4],
        'registration' => ['prefix' => env('REG_PREFIX', 'REG'), 'digits' => 4],
        'admission' => ['prefix' => env('ADMISSION_PREFIX', 'ADM'), 'digits' => 4],
        // Staff codes are STF-{BRANCH_CODE}-001 (3 digits, branch code in
        // the middle — see NumberGenerator::nextStaffCode). No year segment.
        'staff' => ['prefix' => env('STAFF_PREFIX', 'STF'), 'digits' => 3],
        // Step 6 — Fees. Voucher: VCH-{BRANCH_CODE}-{YYYYMM}-0001
        // (e.g. VCH-MAIN-202612-0001, same style as the existing demo
        // vouchers). Receipt: RCP-{BRANCH_CODE}-0001 (e.g. RCP-MAIN-0001).
        'voucher' => ['prefix' => env('VOUCHER_PREFIX', 'VCH'), 'digits' => 4],
        'receipt' => ['prefix' => env('RECEIPT_PREFIX', 'RCP'), 'digits' => 4],
    ],

    /*
     * Step 6 — Fee defaults. Monthly vouchers fall due on due_day of the
     * voucher month; the late fee is assessed once the due date plus the
     * grace days has passed. Per-student allocation rules override these.
     */
    'fees' => [
        'due_day' => (int) env('FEE_DUE_DAY', 10),
        'late_fee_amount' => (int) env('FEE_LATE_FEE_AMOUNT', 200),
        'late_fee_grace_days' => (int) env('FEE_LATE_FEE_GRACE_DAYS', 5),
    ],
];
