<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Later modules (Students, Staff, Fees, ...) route here for now so the
 * sidebar never has a dead link. Each placeholder names the step that
 * will build it — a real page replaces it in that module's milestone.
 */
class PlaceholderController extends Controller
{
    private const MODULES = [
        'students.inquiry' => ['title' => 'Student Inquiry', 'group' => 'Students', 'step' => 'Step 3 — Students', 'description' => 'Enquiry list, new inquiry form and follow-up detail. Inquiry converts into Registration.'],
        'students.registration' => ['title' => 'Student Registration', 'group' => 'Students', 'step' => 'Step 3 — Students', 'description' => 'Registration list, full profile form with documents, and detail tabs. Registration moves to Admission.'],
        'students.admission' => ['title' => 'Student Admission', 'group' => 'Students', 'step' => 'Step 3 — Students', 'description' => 'Pending approvals, admission detail with Admit / Reject, admitted students list and student profile.'],
        'staff.list' => ['title' => 'Staff List', 'group' => 'Staff', 'step' => 'Step 4 — Staff', 'description' => 'All staff with search and filters, Add Staff, and staff profiles.'],
        'staff.add' => ['title' => 'Add Staff', 'group' => 'Staff', 'step' => 'Step 4 — Staff', 'description' => 'Personal, qualification, job, teaching assignment and documents. Saving opens the staff profile.'],
        'staff.attendance' => ['title' => 'Staff Attendance', 'group' => 'Staff', 'step' => 'Step 4 — Staff', 'description' => 'Daily attendance marking, monthly report and per-staff history.'],
        'classes' => ['title' => 'Class & Section', 'group' => 'Class & Section', 'step' => 'Step 5 — Class & Section', 'description' => 'Classes and sections, student allocation, transfers and section strength.'],
        'communication.vouchers' => ['title' => 'WhatsApp Voucher Notifications', 'group' => 'Communication', 'step' => 'Step 7 — Communication', 'description' => 'Send vouchers to parents on WhatsApp after generation / posting, with a send log.'],
        'communication.payments' => ['title' => 'WhatsApp Payment Confirmations', 'group' => 'Communication', 'step' => 'Step 7 — Communication', 'description' => 'Automatic payment confirmations with amount, receipt number and remaining balance.'],
        'communication.parents' => ['title' => 'Parent Communication Centre', 'group' => 'Communication', 'step' => 'Step 7 — Communication', 'description' => 'Individual, class-wise and bulk messages to parents.'],
        'communication.templates' => ['title' => 'Message Templates', 'group' => 'Communication', 'step' => 'Step 7 — Communication', 'description' => 'Fee reminder, holiday, meeting, voucher and payment templates.'],
        'communication.history' => ['title' => 'Message History', 'group' => 'Communication', 'step' => 'Step 7 — Communication', 'description' => 'One history for all messages — voucher, payment and parent — with month, date, student and status filters.'],
        'reports' => ['title' => 'Reports & Student Fee Ledger', 'group' => 'Reports & Ledger', 'step' => 'Step 8 — Reports & Ledger', 'description' => 'Student fee ledger, collection summary, defaulters, class-wise and date-wise reports.'],
        'settings' => ['title' => 'General Settings', 'group' => 'General Settings', 'step' => 'Step 9 — General Settings', 'description' => 'School / campus settings, branch management, print settings, academic, fee, WhatsApp, roles & permissions, users and notifications.'],
    ];

    public function show(string $key): Response
    {
        $module = self::MODULES[$key] ?? null;
        abort_if(! $module, 404);

        return Inertia::render('Placeholder', [
            'module' => array_merge(['key' => $key], $module),
        ]);
    }

    public static function keys(): array
    {
        return array_keys(self::MODULES);
    }
}
