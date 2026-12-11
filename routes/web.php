<?php

use App\Http\Controllers\AdmissionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\ClassSectionController;
use App\Http\Controllers\CommunicationPaymentController;
use App\Http\Controllers\CommunicationVoucherController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardDetailController;
use App\Http\Controllers\FeeAllocationController;
use App\Http\Controllers\FeeCollectionController;
use App\Http\Controllers\FeeGenerationController;
use App\Http\Controllers\FeePostingController;
use App\Http\Controllers\FeePrintingController;
use App\Http\Controllers\FeeStructureController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\MessageHistoryController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\ParentCommunicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsBranchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SettingsRoleController;
use App\Http\Controllers\SettingsUserController;
use App\Http\Controllers\ShareLogController;
use App\Http\Controllers\StaffAttendanceController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard.index')
        : redirect()->route('login');
});

// Step 0 — Login (guest only)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Step 1 — Branch switching (Super Admin only; branch users are
    // locked to their own branch — enforced in the controller too).
    Route::post('/branch/switch', [BranchController::class, 'switch'])
        ->middleware('permission:switch_branch')->name('branch.switch');

    // Step 1 — Global Search (header).
    Route::get('/search', [SearchController::class, 'search'])->name('search');

    // Step 2 — Dashboard + drill-down detail pages.
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:view_dashboard')->name('dashboard.index');
    Route::get('/dashboard/students', [DashboardDetailController::class, 'students'])->name('dashboard.students');
    Route::get('/dashboard/fees', [DashboardDetailController::class, 'fees'])->name('dashboard.fees');
    Route::get('/dashboard/staff', [DashboardDetailController::class, 'staff'])->name('dashboard.staff');
    Route::get('/dashboard/attendance', [DashboardDetailController::class, 'attendance'])->name('dashboard.attendance');

    // My Profile / Change Password (avatar popup).
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Step 3 — Students: Inquiry / Registration / Admission.
    // (Sidebar has only these three — the admitted list and the student
    // profile live inside Admission, not as sidebar items.)
    Route::prefix('students')->name('students.')->group(function () {
        // Inquiry
        Route::get('/inquiry', [InquiryController::class, 'index'])
            ->middleware('permission:view_students')->name('inquiry.index');
        Route::get('/inquiry/create', [InquiryController::class, 'create'])
            ->middleware('permission:manage_students')->name('inquiry.create');
        Route::post('/inquiry', [InquiryController::class, 'store'])
            ->middleware('permission:manage_students')->name('inquiry.store');
        Route::get('/inquiry/{inquiry}', [InquiryController::class, 'show'])
            ->middleware('permission:view_students')->name('inquiry.show');
        Route::get('/inquiry/{inquiry}/edit', [InquiryController::class, 'edit'])
            ->middleware('permission:manage_students')->name('inquiry.edit');
        Route::put('/inquiry/{inquiry}', [InquiryController::class, 'update'])
            ->middleware('permission:manage_students')->name('inquiry.update');
        Route::delete('/inquiry/{inquiry}', [InquiryController::class, 'destroy'])
            ->middleware('permission:manage_students')->name('inquiry.destroy');
        Route::post('/inquiry/{inquiry}/status', [InquiryController::class, 'changeStatus'])
            ->middleware('permission:manage_students')->name('inquiry.status');
        Route::post('/inquiry/{inquiry}/follow-ups', [InquiryController::class, 'storeFollowUp'])
            ->middleware('permission:manage_students')->name('inquiry.follow-ups.store');

        // Registration
        Route::get('/registration', [RegistrationController::class, 'index'])
            ->middleware('permission:view_students')->name('registration.index');
        Route::get('/registration/create', [RegistrationController::class, 'create'])
            ->middleware('permission:manage_students')->name('registration.create');
        Route::post('/registration', [RegistrationController::class, 'store'])
            ->middleware('permission:manage_students')->name('registration.store');
        Route::get('/registration/{registration}', [RegistrationController::class, 'show'])
            ->middleware('permission:view_students')->name('registration.show');
        Route::get('/registration/{registration}/edit', [RegistrationController::class, 'edit'])
            ->middleware('permission:manage_students')->name('registration.edit');
        Route::put('/registration/{registration}', [RegistrationController::class, 'update'])
            ->middleware('permission:manage_students')->name('registration.update');
        Route::delete('/registration/{registration}', [RegistrationController::class, 'destroy'])
            ->middleware('permission:manage_students')->name('registration.destroy');
        Route::post('/registration/{registration}/send-to-admission', [RegistrationController::class, 'sendToAdmission'])
            ->middleware('permission:manage_students')->name('registration.send-to-admission');
        Route::post('/registration/{registration}/reject', [RegistrationController::class, 'reject'])
            ->middleware('permission:manage_students')->name('registration.reject');
        Route::get('/registration/documents/{document}/download', [RegistrationController::class, 'downloadDocument'])
            ->middleware('permission:view_students')->name('registration.documents.download');

        // Admission
        Route::get('/admission', [AdmissionController::class, 'index'])
            ->middleware('permission:view_students')->name('admission.index');
        Route::get('/admission/admitted', [AdmissionController::class, 'admitted'])
            ->middleware('permission:view_students')->name('admission.admitted');
        Route::get('/admission/students/{student}', [AdmissionController::class, 'profile'])
            ->middleware('permission:view_students')->name('admission.profile');
        Route::get('/admission/students/{student}/edit', [AdmissionController::class, 'editStudent'])
            ->middleware('permission:manage_students')->name('admission.profile.edit');
        Route::put('/admission/students/{student}', [AdmissionController::class, 'updateStudent'])
            ->middleware('permission:manage_students')->name('admission.profile.update');
        Route::delete('/admission/students/{student}', [AdmissionController::class, 'destroyStudent'])
            ->middleware('permission:manage_students')->name('admission.profile.destroy');
        Route::post('/admission/students/{student}/cancel', [AdmissionController::class, 'cancelAdmission'])
            ->middleware('permission:manage_students')->name('admission.profile.cancel');
        Route::get('/admission/{registration}', [AdmissionController::class, 'show'])
            ->middleware('permission:view_students')->name('admission.show');
        Route::post('/admission/{registration}/admit', [AdmissionController::class, 'admit'])
            ->middleware('permission:admit_students')->name('admission.admit');
        Route::post('/admission/{registration}/reject', [AdmissionController::class, 'reject'])
            ->middleware('permission:admit_students')->name('admission.reject');
    });

    // Step 4 — Staff. Order matters: /staff/attendance, /staff/attendance/monthly,
    // /staff/profile and /staff/create must come BEFORE /staff/{staff}.
    Route::get('/staff', [StaffController::class, 'index'])
        ->middleware('permission:view_staff')->name('staff.index');
    Route::get('/staff/attendance', [StaffAttendanceController::class, 'index'])
        ->middleware('permission:view_staff')->name('staff.attendance.index');
    Route::post('/staff/attendance', [StaffAttendanceController::class, 'store'])
        ->middleware('permission:mark_attendance')->name('staff.attendance.store');
    Route::get('/staff/attendance/monthly', [StaffAttendanceController::class, 'monthly'])
        ->middleware('permission:view_staff')->name('staff.attendance.monthly');
    Route::get('/staff/profile', [StaffController::class, 'profile'])->name('staff.profile');
    Route::get('/staff/create', [StaffController::class, 'create'])
        ->middleware('permission:manage_staff')->name('staff.create');
    Route::post('/staff', [StaffController::class, 'store'])
        ->middleware('permission:manage_staff')->name('staff.store');
    // show() has NO permission middleware on purpose: the teacher
    // own-profile rule (staff.email == user.email) lives in the controller.
    Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('staff.show');
    Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])
        ->middleware('permission:manage_staff')->name('staff.edit');
    Route::put('/staff/{staff}', [StaffController::class, 'update'])
        ->middleware('permission:manage_staff')->name('staff.update');
    Route::delete('/staff/{staff}', [StaffController::class, 'destroy'])
        ->middleware('permission:manage_staff')->name('staff.destroy');
    Route::post('/staff/{staff}/cancel', [StaffController::class, 'cancel'])
        ->middleware('permission:manage_staff')->name('staff.cancel');
    Route::get('/staff/{staff}/documents/{document}/download', [StaffController::class, 'downloadDocument'])
        ->middleware('permission:view_staff')->name('staff.documents.download');
    // Additive helper: storage/app photos are not web-accessible, so the
    // photo_url in the staff contract is served through this route.
    Route::get('/staff/{staff}/photo', [StaffController::class, 'photo'])->name('staff.photo');

    // Step 5 — Class & Section Allocation. Order matters: the static
    // segments (/sections, /allocate, /transfer, /strength) must come
    // BEFORE /classes/{class}.
    Route::prefix('classes')->name('classes.')->group(function () {
        Route::get('/', [ClassSectionController::class, 'classes'])
            ->middleware('permission:view_classes')->name('index');
        Route::post('/', [ClassSectionController::class, 'storeClass'])
            ->middleware('permission:manage_classes')->name('store');
        Route::get('/sections', [ClassSectionController::class, 'sections'])
            ->middleware('permission:view_classes')->name('sections.index');
        Route::post('/sections', [ClassSectionController::class, 'storeSection'])
            ->middleware('permission:manage_classes')->name('sections.store');
        Route::put('/sections/{classSection}', [ClassSectionController::class, 'updateSection'])
            ->middleware('permission:manage_classes')->name('sections.update');
        Route::delete('/sections/{classSection}', [ClassSectionController::class, 'destroySection'])
            ->middleware('permission:manage_classes')->name('sections.destroy');
        Route::get('/allocate', [ClassSectionController::class, 'allocate'])
            ->middleware('permission:view_classes')->name('allocate.index');
        Route::post('/allocate', [ClassSectionController::class, 'storeAllocate'])
            ->middleware('permission:manage_classes')->name('allocate.store');
        Route::get('/transfer', [ClassSectionController::class, 'transfer'])
            ->middleware('permission:view_classes')->name('transfer.index');
        Route::post('/transfer', [ClassSectionController::class, 'storeTransfer'])
            ->middleware('permission:manage_classes')->name('transfer.store');
        Route::get('/strength', [ClassSectionController::class, 'strength'])
            ->middleware('permission:view_classes')->name('strength.index');
        Route::get('/strength/{class}/{section}', [ClassSectionController::class, 'sectionStudents'])
            ->middleware('permission:view_classes')->name('strength.students');
        Route::put('/{class}', [ClassSectionController::class, 'updateClass'])
            ->middleware('permission:manage_classes')->name('update');
        Route::delete('/{class}', [ClassSectionController::class, 'destroyClass'])
            ->middleware('permission:manage_classes')->name('destroy');
    });

    // Step 6 — Fees. Reads view_fees, writes manage_fees (teacher has
    // neither — 403, and no finance data reaches dashboard/search/profile).
    // Order matters: static segments (printing/bulk, posting/bulk,
    // collection/receipt/...) before parameterised ones.
    Route::prefix('fees')->name('fees.')->group(function () {
        // Fee Structure
        Route::get('/structure', [FeeStructureController::class, 'index'])
            ->middleware('permission:view_fees')->name('structure.index');
        Route::post('/structure', [FeeStructureController::class, 'store'])
            ->middleware('permission:manage_fees')->name('structure.store');
        Route::put('/structure/{feeStructure}', [FeeStructureController::class, 'update'])
            ->middleware('permission:manage_fees')->name('structure.update');
        Route::delete('/structure/{feeStructure}', [FeeStructureController::class, 'destroy'])
            ->middleware('permission:manage_fees')->name('structure.destroy');

        // Student Fee Allocation
        Route::get('/allocation', [FeeAllocationController::class, 'index'])
            ->middleware('permission:view_fees')->name('allocation.index');
        Route::post('/allocation', [FeeAllocationController::class, 'store'])
            ->middleware('permission:manage_fees')->name('allocation.store');
        Route::put('/allocation/{allocation}', [FeeAllocationController::class, 'update'])
            ->middleware('permission:manage_fees')->name('allocation.update');
        Route::delete('/allocation/{allocation}', [FeeAllocationController::class, 'destroy'])
            ->middleware('permission:manage_fees')->name('allocation.destroy');

        // Voucher Generation (creates drafts)
        Route::get('/generation', [FeeGenerationController::class, 'index'])
            ->middleware('permission:view_fees')->name('generation.index');
        Route::post('/generation', [FeeGenerationController::class, 'store'])
            ->middleware('permission:manage_fees')->name('generation.store');

        // Voucher Printing
        Route::get('/printing', [FeePrintingController::class, 'index'])
            ->middleware('permission:view_fees')->name('printing.index');
        Route::get('/printing/bulk', [FeePrintingController::class, 'bulk'])
            ->middleware('permission:view_fees')->name('printing.bulk');
        Route::get('/printing/voucher/{feeVoucher}', [FeePrintingController::class, 'voucher'])
            ->middleware('permission:view_fees')->name('printing.voucher');

        // Voucher Posting + lifecycle
        Route::get('/posting', [FeePostingController::class, 'index'])
            ->middleware('permission:view_fees')->name('posting.index');
        Route::post('/posting/bulk', [FeePostingController::class, 'bulkPost'])
            ->middleware('permission:manage_fees')->name('posting.bulk');
        Route::post('/posting/{feeVoucher}/post', [FeePostingController::class, 'post'])
            ->middleware('permission:manage_fees')->name('posting.post');
        Route::post('/posting/{feeVoucher}/cancel', [FeePostingController::class, 'cancel'])
            ->middleware('permission:manage_fees')->name('posting.cancel');
        Route::put('/posting/{feeVoucher}', [FeePostingController::class, 'update'])
            ->middleware('permission:manage_fees')->name('posting.update');
        Route::delete('/posting/{feeVoucher}', [FeePostingController::class, 'destroy'])
            ->middleware('permission:manage_fees')->name('posting.destroy');

        // Voucher detail
        Route::get('/vouchers/{feeVoucher}', [FeePostingController::class, 'show'])
            ->middleware('permission:view_fees')->name('vouchers.show');

        // Fee Collection & Receipts
        Route::get('/collection', [FeeCollectionController::class, 'index'])
            ->middleware('permission:view_fees')->name('collection.index');
        Route::post('/collection', [FeeCollectionController::class, 'store'])
            ->middleware('permission:manage_fees')->name('collection.store');
        Route::get('/collection/receipt/{feePayment}', [FeeCollectionController::class, 'receipt'])
            ->middleware('permission:view_fees')->name('collection.receipt');
        Route::post('/collection/payments/{feePayment}/cancel', [FeeCollectionController::class, 'cancelPayment'])
            ->middleware('permission:manage_fees')->name('collection.payments.cancel');
    });

    // Step 7 — Communication. No WhatsApp provider/API (locked):
    // sharing is the device native share sheet with a generated PDF;
    // history logs share initiation only (status 'shared').
    Route::prefix('communication')->name('communication.')->group(function () {
        Route::get('/vouchers', [CommunicationVoucherController::class, 'index'])
            ->middleware('permission:view_communication')->name('vouchers');
        Route::get('/vouchers/{feeVoucher}/pdf', [CommunicationVoucherController::class, 'pdf'])
            ->middleware('permission:view_communication')->name('vouchers.pdf');
        Route::get('/payments', [CommunicationPaymentController::class, 'index'])
            ->middleware('permission:view_communication')->name('payments');
        Route::get('/payments/{feePayment}/pdf', [CommunicationPaymentController::class, 'pdf'])
            ->middleware('permission:view_communication')->name('payments.pdf');
        Route::get('/parents', [ParentCommunicationController::class, 'index'])
            ->middleware('permission:view_communication')->name('parents');
        Route::get('/templates', [MessageTemplateController::class, 'index'])
            ->middleware('permission:view_communication')->name('templates');
        Route::post('/templates', [MessageTemplateController::class, 'store'])
            ->middleware('permission:manage_communication')->name('templates.store');
        Route::put('/templates/{messageTemplate}', [MessageTemplateController::class, 'update'])
            ->middleware('permission:manage_communication')->name('templates.update');
        Route::delete('/templates/{messageTemplate}', [MessageTemplateController::class, 'destroy'])
            ->middleware('permission:manage_communication')->name('templates.destroy');
        Route::get('/history', [MessageHistoryController::class, 'index'])
            ->middleware('permission:view_communication')->name('history');
        Route::post('/share-log', [ShareLogController::class, 'store'])
            ->middleware('permission:manage_communication')->name('share-log');
    });

    // Step 8 — Reports & Student Fee Ledger. All routes need
    // view_reports; finance reports + ledger additionally need
    // view_fees (enforced in the controllers via Gate::authorize).
    // Order matters: /reports/ledger/... and the static report
    // segments must come BEFORE /reports/{key}/export.
    Route::prefix('reports')->name('reports.')->middleware('permission:view_reports')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/collection', [ReportController::class, 'collection'])->name('collection');
        Route::get('/defaulters', [ReportController::class, 'defaulters'])->name('defaulters');
        Route::get('/class-fee-summary', [ReportController::class, 'classFeeSummary'])->name('class-fee-summary');
        Route::get('/staff-attendance', [ReportController::class, 'staffAttendance'])->name('staff-attendance');
        Route::get('/student-strength', [ReportController::class, 'studentStrength'])->name('student-strength');
        Route::get('/inquiry-admission', [ReportController::class, 'inquiryAdmission'])->name('inquiry-admission');
        Route::get('/messages', [ReportController::class, 'messages'])->name('messages');
        Route::get('/ledger', [LedgerController::class, 'index'])->name('ledger');
        Route::get('/ledger/{student}', [LedgerController::class, 'show'])->name('ledger.show');
        Route::get('/ledger/{student}/print', [LedgerController::class, 'print'])->name('ledger.print');
        Route::get('/ledger/{student}/pdf', [LedgerController::class, 'pdf'])->name('ledger.pdf');
        Route::get('/{key}/export', [ReportController::class, 'export'])->name('export');
    });

    // Administration — Branch Management, Roles & Permissions and
    // Users live here (moved out of General Settings on Haraira's
    // order; same pages, same permissions). Reads view_settings,
    // writes manage_settings; Roles manage_roles only; Users
    // manage_users. Branch users stay locked to their own branch
    // (enforced in the controllers too).
    Route::prefix('administration')->name('administration.')->group(function () {
        Route::get('/', [SettingsBranchController::class, 'index'])
            ->middleware('permission:view_settings')->name('index');

        // 1. Branch Management
        Route::get('/branches', [SettingsBranchController::class, 'index'])
            ->middleware('permission:view_settings')->name('branches');
        Route::post('/branches', [SettingsBranchController::class, 'store'])
            ->middleware('permission:manage_settings')->name('branches.store');
        Route::put('/branches/{branch}', [SettingsBranchController::class, 'update'])
            ->middleware('permission:manage_settings')->name('branches.update');
        Route::patch('/branches/{branch}/status', [SettingsBranchController::class, 'status'])
            ->middleware('permission:manage_settings')->name('branches.status');

        // 2. Roles & Permissions (manage_roles only)
        Route::get('/roles', [SettingsRoleController::class, 'index'])
            ->middleware('permission:manage_roles')->name('roles');
        Route::post('/roles', [SettingsRoleController::class, 'store'])
            ->middleware('permission:manage_roles')->name('roles.store');
        Route::put('/roles/{role}', [SettingsRoleController::class, 'update'])
            ->middleware('permission:manage_roles')->name('roles.update');
        Route::delete('/roles/{role}', [SettingsRoleController::class, 'destroy'])
            ->middleware('permission:manage_roles')->name('roles.destroy');

        // 3. Users (manage_users)
        Route::get('/users', [SettingsUserController::class, 'index'])
            ->middleware('permission:manage_users')->name('users');
        Route::post('/users', [SettingsUserController::class, 'store'])
            ->middleware('permission:manage_users')->name('users.store');
        Route::put('/users/{user}', [SettingsUserController::class, 'update'])
            ->middleware('permission:manage_users')->name('users.update');
        Route::post('/users/{user}/password', [SettingsUserController::class, 'password'])
            ->middleware('permission:manage_users')->name('users.password');
        Route::patch('/users/{user}/status', [SettingsUserController::class, 'status'])
            ->middleware('permission:manage_users')->name('users.status');
        Route::get('/users/{user}/photo', [SettingsUserController::class, 'photo'])
            ->name('users.photo');
    });

    // Step 9 — General Settings. Reads view_settings, writes
    // manage_settings. All settings act on the current branch
    // (branch users locked to their own — enforced in the
    // controllers too).
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])
            ->middleware('permission:view_settings')->name('index');

        // 1. School / Campus Settings
        Route::get('/school', [SettingsController::class, 'school'])
            ->middleware('permission:view_settings')->name('school');
        Route::put('/school', [SettingsController::class, 'updateSchool'])
            ->middleware('permission:manage_settings')->name('school.update');

        // 2. Print Settings
        Route::get('/print', [SettingsController::class, 'print'])
            ->middleware('permission:view_settings')->name('print');
        Route::put('/print', [SettingsController::class, 'updatePrint'])
            ->middleware('permission:manage_settings')->name('print.update');

        // 3. Academic Settings (+ subjects)
        Route::get('/academic', [SettingsController::class, 'academic'])
            ->middleware('permission:view_settings')->name('academic');
        Route::put('/academic', [SettingsController::class, 'updateAcademic'])
            ->middleware('permission:manage_settings')->name('academic.update');
        Route::post('/academic/subjects', [SettingsController::class, 'storeSubject'])
            ->middleware('permission:manage_settings')->name('academic.subjects.store');
        Route::put('/academic/subjects/{subject}', [SettingsController::class, 'updateSubject'])
            ->middleware('permission:manage_settings')->name('academic.subjects.update');
        Route::delete('/academic/subjects/{subject}', [SettingsController::class, 'destroySubject'])
            ->middleware('permission:manage_settings')->name('academic.subjects.destroy');

        // 4. Fee Settings
        Route::get('/fees', [SettingsController::class, 'fees'])
            ->middleware('permission:view_settings')->name('fees');
        Route::put('/fees', [SettingsController::class, 'updateFees'])
            ->middleware('permission:manage_settings')->name('fees.update');

        // 5. WhatsApp Settings (template selection only, no provider)
        Route::get('/whatsapp', [SettingsController::class, 'whatsapp'])
            ->middleware('permission:view_settings')->name('whatsapp');
        Route::put('/whatsapp', [SettingsController::class, 'updateWhatsapp'])
            ->middleware('permission:manage_settings')->name('whatsapp.update');

        // 6. Notification Settings
        Route::get('/notifications', [SettingsController::class, 'notifications'])
            ->middleware('permission:view_settings')->name('notifications');
        Route::put('/notifications', [SettingsController::class, 'updateNotifications'])
            ->middleware('permission:manage_settings')->name('notifications.update');

        // Moved to Administration — old URLs redirect (307 keeps the
        // method) so bookmarks and saved links never break.
        Route::redirect('/branches', '/administration/branches', 307);
        Route::redirect('/branches/{branch}', '/administration/branches/{branch}', 307);
        Route::redirect('/branches/{branch}/status', '/administration/branches/{branch}/status', 307);
        Route::redirect('/roles', '/administration/roles', 307);
        Route::redirect('/roles/{role}', '/administration/roles/{role}', 307);
        Route::redirect('/users', '/administration/users', 307);
        Route::redirect('/users/{user}', '/administration/users/{user}', 307);
        Route::redirect('/users/{user}/password', '/administration/users/{user}/password', 307);
        Route::redirect('/users/{user}/status', '/administration/users/{user}/status', 307);
        Route::redirect('/users/{user}/photo', '/administration/users/{user}/photo', 307);
    });
});

// Settings files (logo / print-logo / signature) live on the private
// disk. The school logo is public branding (login page); print logo
// and signature are authorized in the controller (auth + branch).
Route::get('/settings/files/{branch}/{kind}', [SettingsController::class, 'file'])
    ->name('settings.files');
