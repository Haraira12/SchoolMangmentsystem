<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\MessageTemplate;
use App\Models\SchoolSetting;
use App\Models\Subject;
use App\Support\CurrentBranch;
use Illuminate\Support\Facades\Schema;

/**
 * Step 9 — General Settings. Single source of truth for per-branch
 * settings: defaults, option lists, shared/print/communication props,
 * number formats, fee defaults, template selection and subject options.
 *
 * Every read goes through forBranch(), which creates the row on first
 * use from the branch's own fields + config defaults (so visual
 * defaults stay exactly as before Step 9: "School Name" placeholder,
 * teal accent, A4, all copies/fields shown, fee defaults from config).
 */
class SettingsService
{
    public const DEFAULT_SUBJECTS = [
        'English', 'Mathematics', 'Science', 'Urdu', 'Computer Science',
    ];

    public const TIMEZONES = [
        'Asia/Karachi', 'Asia/Dubai', 'Asia/Riyadh', 'Asia/Kolkata',
        'Asia/Dhaka', 'Asia/Kathmandu', 'Europe/London', 'UTC',
    ];

    public const DATE_FORMATS = ['d M Y', 'd/m/Y', 'm/d/Y', 'Y-m-d', 'd-m-Y'];

    public const CURRENCIES = ['PKR', 'USD', 'AED', 'SAR', 'EUR', 'GBP'];

    /** value => label; stored value is the code. */
    public const LANGUAGES = [
        'en' => 'English',
        'ur' => 'Urdu',
        'ar' => 'Arabic',
    ];

    public const PAPER_SIZES = [
        ['value' => 'a4', 'label' => 'A4'],
        ['value' => 'a5', 'label' => 'A5'],
        ['value' => 'letter', 'label' => 'Letter'],
        ['value' => 'thermal', 'label' => 'Thermal (80mm)'],
    ];

    public const ACCENT_COLORS = [
        ['value' => '#0f766e', 'label' => 'Teal'],
        ['value' => '#064e3b', 'label' => 'Emerald'],
        ['value' => '#1d4ed8', 'label' => 'Blue'],
        ['value' => '#7c3aed', 'label' => 'Purple'],
        ['value' => '#b45309', 'label' => 'Amber'],
        ['value' => '#be123c', 'label' => 'Rose'],
        ['value' => '#334155', 'label' => 'Slate'],
        ['value' => '#111827', 'label' => 'Black'],
    ];

    public const NUMBER_KEYS = [
        'inquiry', 'registration', 'admission', 'staff', 'voucher', 'receipt',
    ];

    public const PHONE_FORMATS = ['international', 'local'];

    /** Roles that ship with the system (cannot be deleted/renamed). */
    public const SYSTEM_ROLES = [
        'super_admin', 'branch_admin', 'principal',
        'teacher', 'accountant', 'front_desk',
    ];

    public const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'branch_admin' => 'Branch Admin',
        'principal' => 'Principal',
        'teacher' => 'Teacher',
        'accountant' => 'Accountant',
        'front_desk' => 'Front Desk',
    ];

    /** Permission matrix groups for Settings → Roles & Permissions. */
    public const PERMISSION_GROUPS = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'permissions' => [
            'view_dashboard' => 'View Dashboard',
        ]],
        ['key' => 'students', 'label' => 'Students', 'permissions' => [
            'view_students' => 'View Students',
            'manage_students' => 'Manage Students',
            'admit_students' => 'Admit Students',
        ]],
        ['key' => 'staff', 'label' => 'Staff', 'permissions' => [
            'view_staff' => 'View Staff',
            'manage_staff' => 'Manage Staff',
            'mark_attendance' => 'Mark Attendance',
        ]],
        ['key' => 'classes', 'label' => 'Classes & Sections', 'permissions' => [
            'view_classes' => 'View Classes',
            'manage_classes' => 'Manage Classes',
        ]],
        ['key' => 'fees', 'label' => 'Fees', 'permissions' => [
            'view_fees' => 'View Fees',
            'manage_fees' => 'Manage Fees',
        ]],
        ['key' => 'communication', 'label' => 'Communication', 'permissions' => [
            'view_communication' => 'View Communication',
            'manage_communication' => 'Manage Communication',
        ]],
        ['key' => 'reports', 'label' => 'Reports & Ledger', 'permissions' => [
            'view_reports' => 'View Reports',
        ]],
        ['key' => 'settings', 'label' => 'General Settings', 'permissions' => [
            'view_settings' => 'View Settings',
            'manage_settings' => 'Manage Settings',
            'manage_roles' => 'Manage Roles & Permissions',
            'manage_users' => 'Manage Users',
            'switch_branch' => 'Switch Branch',
        ]],
    ];

    public static function allPermissionNames(): array
    {
        $names = [];
        foreach (self::PERMISSION_GROUPS as $group) {
            $names = array_merge($names, array_keys($group['permissions']));
        }

        return $names;
    }

    public static function roleLabel(string $name): string
    {
        return self::ROLE_LABELS[$name]
            ?? ucwords(str_replace(['_', '-'], ' ', $name));
    }

    // ---- Branch / settings resolution ----

    public function currentBranch(): ?Branch
    {
        if (! Schema::hasTable('branches')) {
            return null;
        }
        $id = CurrentBranch::id() ?? auth()->user()?->branch_id;

        return $id ? Branch::find($id) : $this->defaultBranch();
    }

    /** Parent branch (login branding), else first active, else first. */
    public function defaultBranch(): ?Branch
    {
        if (! Schema::hasTable('branches')) {
            return null;
        }

        return Branch::where('is_parent', true)->first()
            ?? Branch::where('is_active', true)->orderBy('id')->first()
            ?? Branch::orderBy('id')->first();
    }

    /** Settings row for a branch, created from defaults on first use. */
    public function forBranch(Branch|int|null $branch): ?SchoolSetting
    {
        $branch = $branch instanceof Branch ? $branch : ($branch ? Branch::find($branch) : null);
        if (! $branch || ! Schema::hasTable('school_settings')) {
            return null;
        }

        return SchoolSetting::firstOrCreate(
            ['branch_id' => $branch->id],
            $this->defaultsFor($branch),
        );
    }

    public function current(): ?SchoolSetting
    {
        return $this->forBranch($this->currentBranch());
    }

    /** Defaults seeded from the branch row + config (visuals unchanged). */
    public function defaultsFor(Branch $branch): array
    {
        return [
            'school_name' => (string) config('school.name', 'School Name'),
            'address' => $branch->address,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'session' => $branch->session ?: (string) config('school.session', '2026-27'),
            'timezone' => $branch->timezone ?: (string) config('school.timezone', 'Asia/Karachi'),
            'date_format' => $branch->date_format ?: (string) config('school.date_format', 'd M Y'),
            'currency' => $branch->currency ?: (string) config('school.currency', 'PKR'),
            'language' => $branch->language ?: 'en',
            'accent_color' => '#0f766e',
            'paper_size' => 'a4',
            'bank_name' => null,
            'bank_account_number' => null,
            'late_fee_amount' => (int) config('school.fees.late_fee_amount', 200),
            'late_fee_grace_days' => (int) config('school.fees.late_fee_grace_days', 5),
            'voucher_due_day' => (int) config('school.fees.due_day', 10),
            'number_formats' => $this->configNumberFormats(),
        ];
    }

    /** Copy settings for a brand-new branch (own identity from the form). */
    public function seedForNewBranch(Branch $branch, ?SchoolSetting $source): SchoolSetting
    {
        $attrs = $this->defaultsFor($branch);
        if ($source) {
            // Operational/print/fee/template preferences carry over;
            // identity (name/logo/contact/session/...) stays the new
            // branch's own, and template ids belong to the source
            // branch so they are NOT copied.
            foreach ([
                'header_text', 'footer_text', 'accent_color', 'paper_size',
                'bank_name', 'bank_account_number',
                'copy_school', 'copy_student', 'copy_bank',
                'show_guardian_phone', 'show_admission_no', 'show_roll_no', 'show_due_date',
                'session_start', 'session_end',
                'late_fee_amount', 'late_fee_grace_days', 'voucher_due_day', 'number_formats',
                'attach_pdf', 'include_message_text', 'guardian_phone_format',
                'voucher_share_reminder', 'payment_confirmation_share',
                'fee_reminder', 'follow_up_alerts',
            ] as $key) {
                $attrs[$key] = $source->{$key};
            }
        }

        $setting = SchoolSetting::updateOrCreate(['branch_id' => $branch->id], $attrs);

        foreach (self::DEFAULT_SUBJECTS as $name) {
            Subject::withoutBranchScope()->firstOrCreate(
                ['branch_id' => $branch->id, 'name' => $name],
                ['is_active' => true],
            );
        }

        return $setting;
    }

    // ---- File URLs (authenticated route, private disk) ----

    public function fileUrl(?SchoolSetting $setting, string $kind): ?string
    {
        $path = match ($kind) {
            'logo' => $setting?->logo_path,
            'print-logo' => $setting?->print_logo_path,
            'signature' => $setting?->signature_path,
            default => null,
        };

        return $path && $setting
            ? route('settings.files', ['branch' => $setting->branch_id, 'kind' => $kind])
            : null;
    }

    public function logoUrl(?SchoolSetting $setting): ?string
    {
        return $this->fileUrl($setting, 'logo');
    }

    /** Absolute private-disk path for a settings image (PDF embedding). */
    public function imagePath(?Branch $branch, string $kind): ?string
    {
        $s = $this->forBranch($branch ?? $this->currentBranch());
        $path = match ($kind) {
            'logo' => $s?->logo_path,
            'print-logo' => $s?->print_logo_path ?? $s?->logo_path,
            'signature' => $s?->signature_path,
            default => null,
        };
        if (! $path) {
            return null;
        }
        $absolute = \Illuminate\Support\Facades\Storage::disk('local')->path($path);

        return is_file($absolute) ? $absolute : null;
    }

    // ---- Shared / page props ----

    /**
     * Shared `school` prop (authenticated current branch + login).
     * Keeps name/session/currency the existing frontend expects.
     */
    public function schoolProp(?Branch $branch = null): array
    {
        $branch ??= $this->currentBranch();
        $setting = $this->forBranch($branch);

        return [
            'name' => $setting?->school_name ?: (string) config('school.name', 'School Name'),
            'logo_url' => $this->logoUrl($setting),
            'session' => $setting?->session ?: $branch?->session ?: (string) config('school.session'),
            'currency' => $setting?->currency ?: $branch?->currency ?: (string) config('school.currency'),
            'address' => $setting?->address ?? $branch?->address,
            'phone' => $setting?->phone ?? $branch?->phone,
            'email' => $setting?->email ?? $branch?->email,
            'timezone' => $setting?->timezone ?: $branch?->timezone ?: (string) config('school.timezone'),
            'date_format' => $setting?->date_format ?: $branch?->date_format ?: (string) config('school.date_format'),
            'language' => $setting?->language ?: $branch?->language ?: 'en',
        ];
    }

    /** Shared `printSettings` prop (camelCase) for print/PDF pages. */
    public function printSettingsProp(?Branch $branch = null): array
    {
        $branch ??= $this->currentBranch();
        $s = $this->forBranch($branch);

        return [
            'accentColor' => $s?->accent_color ?: '#0f766e',
            'paperSize' => $s?->paper_size ?: 'a4',
            'bankName' => $s?->bank_name,
            'bankAccountNumber' => $s?->bank_account_number,
            'headerText' => $s?->header_text,
            'footerText' => $s?->footer_text,
            'logoUrl' => $this->logoUrl($s),
            'printLogoUrl' => $this->fileUrl($s, 'print-logo'),
            'signatureUrl' => $this->fileUrl($s, 'signature'),
            'copySchool' => (bool) ($s?->copy_school ?? true),
            'copyStudent' => (bool) ($s?->copy_student ?? true),
            'copyBank' => (bool) ($s?->copy_bank ?? true),
            'copies' => [
                'school' => (bool) ($s?->copy_school ?? true),
                'student' => (bool) ($s?->copy_student ?? true),
                'bank' => (bool) ($s?->copy_bank ?? true),
            ],
            'showGuardianPhone' => (bool) ($s?->show_guardian_phone ?? true),
            'showAdmissionNo' => (bool) ($s?->show_admission_no ?? true),
            'showRollNo' => (bool) ($s?->show_roll_no ?? true),
            'showDueDate' => (bool) ($s?->show_due_date ?? true),
        ];
    }

    /** Shared `communicationSettings` prop (camelCase). No provider. */
    public function communicationSettingsProp(?Branch $branch = null): array
    {
        $branch ??= $this->currentBranch();
        $s = $this->forBranch($branch);

        return [
            'voucherTemplateId' => $s?->voucher_template_id,
            'paymentTemplateId' => $s?->payment_template_id,
            'reminderTemplateId' => $s?->reminder_template_id,
            'attachPdf' => (bool) ($s?->attach_pdf ?? true),
            'includeMessageText' => (bool) ($s?->include_message_text ?? true),
            'guardianPhoneFormat' => $s?->guardian_phone_format ?: 'international',
        ];
    }

    /** Shared `notificationSettings` prop (camelCase). */
    public function notificationSettingsProp(?Branch $branch = null): array
    {
        $branch ??= $this->currentBranch();
        $s = $this->forBranch($branch);

        return [
            'voucherShareReminder' => (bool) ($s?->voucher_share_reminder ?? true),
            'paymentConfirmationShare' => (bool) ($s?->payment_confirmation_share ?? true),
            'feeReminder' => (bool) ($s?->fee_reminder ?? true),
            'followUpAlerts' => (bool) ($s?->follow_up_alerts ?? true),
        ];
    }

    // ---- Fee / number defaults (branch settings, config fallback) ----

    public function configNumberFormats(): array
    {
        $formats = [];
        foreach (self::NUMBER_KEYS as $key) {
            $cfg = (array) config('school.numbers.'.$key, []);
            $formats[$key] = [
                'prefix' => (string) ($cfg['prefix'] ?? strtoupper(substr($key, 0, 3))),
                'digits' => (int) ($cfg['digits'] ?? 4),
            ];
        }

        return $formats;
    }

    /** Number formats for a branch: stored values over config defaults. */
    public function numberFormats(?int $branchId = null): array
    {
        $formats = $this->configNumberFormats();
        $stored = $branchId ? $this->forBranch($branchId)?->number_formats : null;
        if (is_array($stored)) {
            foreach (self::NUMBER_KEYS as $key) {
                if (! empty($stored[$key]['prefix'])) {
                    $formats[$key]['prefix'] = (string) $stored[$key]['prefix'];
                }
                if (! empty($stored[$key]['digits'])) {
                    $formats[$key]['digits'] = max(1, min(10, (int) $stored[$key]['digits']));
                }
            }
        }

        return $formats;
    }

    public function numberFormat(int $branchId, string $key): array
    {
        return $this->numberFormats($branchId)[$key]
            ?? ['prefix' => strtoupper(substr($key, 0, 3)), 'digits' => 4];
    }

    /** Fee defaults for a branch (allocation rules still override). */
    public function feeDefaults(?int $branchId = null): array
    {
        $s = $branchId ? $this->forBranch($branchId) : $this->current();

        return [
            'late_fee_amount' => (int) ($s?->late_fee_amount
                ?? config('school.fees.late_fee_amount', 200)),
            'late_fee_grace_days' => (int) ($s?->late_fee_grace_days
                ?? config('school.fees.late_fee_grace_days', 5)),
            'voucher_due_day' => (int) ($s?->voucher_due_day
                ?? config('school.fees.due_day', 10)),
        ];
    }

    // ---- Templates / subjects ----

    /**
     * Template selected in WhatsApp Settings for a type; falls back to
     * the branch default template of that type (Step 7 behaviour).
     */
    public function selectedTemplate(int $branchId, string $type): ?MessageTemplate
    {
        $s = $this->forBranch($branchId);
        $id = match ($type) {
            'voucher' => $s?->voucher_template_id,
            'payment' => $s?->payment_template_id,
            'reminder' => $s?->reminder_template_id,
            default => null,
        };
        if ($id) {
            $template = MessageTemplate::withoutBranchScope()
                ->where('branch_id', $branchId)->where('type', $type)->find($id);
            if ($template) {
                return $template;
            }
        }

        return MessageTemplate::withoutBranchScope()
            ->where('branch_id', $branchId)->where('type', $type)
            ->orderByDesc('is_default')->orderBy('id')->first();
    }

    /** Active subject names for a branch (Staff form options). */
    public function subjectNames(int $branchId): array
    {
        if (! Schema::hasTable('subjects')) {
            return self::DEFAULT_SUBJECTS;
        }
        $names = Subject::withoutBranchScope()
            ->where('branch_id', $branchId)->where('is_active', true)
            ->orderBy('name')->pluck('name')->values()->all();

        return $names !== [] ? $names : self::DEFAULT_SUBJECTS;
    }

    /** Accent colour as PDF RGB triple [r,g,b] in 0..1. */
    public static function hexToRgb(?string $hex): array
    {
        if (! $hex || ! preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $m)) {
            return [0.059, 0.463, 0.431];
        }
        $int = hexdec($m[1]);

        return [
            round((($int >> 16) & 255) / 255, 3),
            round((($int >> 8) & 255) / 255, 3),
            round(($int & 255) / 255, 3),
        ];
    }
}
