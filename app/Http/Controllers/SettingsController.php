<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SettingsGuard;
use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\MessageTemplate;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\Subject;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Step 9 — General Settings (school / print / academic / fees /
 * WhatsApp / notifications pages + private settings files).
 *
 * Reads need view_settings, writes manage_settings (route middleware
 * + Gate here). Everything is scoped to the current branch; a crafted
 * branch_id is ignored. Branch/Role/User settings live in their own
 * controllers.
 */
class SettingsController extends Controller
{
    use SettingsGuard;

    public function index(): RedirectResponse
    {
        Gate::authorize('view_settings');

        return redirect()->route('settings.school');
    }

    // ---- 1. School / Campus Settings ----

    public function school(): Response
    {
        Gate::authorize('view_settings');
        $branch = $this->branch();
        $s = $this->setting();

        return Inertia::render('Settings/School', [
            'settings' => [
                'branch_id' => $branch->id,
                'school_name' => $s->school_name,
                'logo_url' => $this->settings()->logoUrl($s),
                'address' => $s->address,
                'phone' => $s->phone,
                'email' => $s->email,
                'session' => $s->session,
                'timezone' => $s->timezone,
                'date_format' => $s->date_format,
                'currency' => $s->currency,
                'language' => $s->language,
            ],
            'branch' => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code],
            'options' => [
                'timezones' => $this->optionList(SettingsService::TIMEZONES),
                'date_formats' => $this->optionList(SettingsService::DATE_FORMATS),
                'currencies' => $this->optionList(SettingsService::CURRENCIES),
                'languages' => collect(SettingsService::LANGUAGES)
                    ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                    ->values()->all(),
            ],
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updateSchool(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:150'],
            'logo' => $this->imageRules(),
            'remove_logo' => ['sometimes', 'boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'session' => ['required', 'string', 'max:20'],
            'timezone' => ['required', Rule::in(array_merge(SettingsService::TIMEZONES, [$s->timezone]))],
            'date_format' => ['required', Rule::in(array_merge(SettingsService::DATE_FORMATS, [$s->date_format]))],
            'currency' => ['required', Rule::in(array_merge(SettingsService::CURRENCIES, [$s->currency]))],
            'language' => ['required', Rule::in(array_merge(array_keys(SettingsService::LANGUAGES), [$s->language]))],
        ]);

        $attrs = collect($data)->except(['logo', 'remove_logo'])->all();
        if ($request->hasFile('logo')) {
            $attrs['logo_path'] = $this->storeImage($request, 'logo', 'settings/logos', $s->logo_path);
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteImage($s->logo_path);
            $attrs['logo_path'] = null;
        }
        $s->update($attrs);

        // Keep the branch row in sync (header/session/currency source).
        $branch->update(collect($attrs)->only([
            'address', 'phone', 'email', 'session',
            'timezone', 'date_format', 'currency', 'language',
        ])->all());

        $this->audit('settings_school_updated', 'School settings updated for '.$branch->name, $branch->id, $s, [
            'school_name' => $s->school_name, 'session' => $s->session,
        ]);

        return redirect()->back()->with('success', 'School settings saved.');
    }

    // ---- 3. Print Settings ----

    public function print(): Response
    {
        Gate::authorize('view_settings');
        $branch = $this->branch();
        $s = $this->setting();
        $svc = $this->settings();

        return Inertia::render('Settings/Print', [
            'settings' => [
                'branch_id' => $branch->id,
                'print_logo_url' => $svc->fileUrl($s, 'print-logo'),
                'signature_url' => $svc->fileUrl($s, 'signature'),
                'header_text' => $s->header_text,
                'footer_text' => $s->footer_text,
                'accent_color' => $s->accent_color,
                'paper_size' => $s->paper_size,
                'bank_name' => $s->bank_name,
                'bank_account_number' => $s->bank_account_number,
                'copy_school' => (bool) $s->copy_school,
                'copy_student' => (bool) $s->copy_student,
                'copy_bank' => (bool) $s->copy_bank,
                'show_guardian_phone' => (bool) $s->show_guardian_phone,
                'show_admission_no' => (bool) $s->show_admission_no,
                'show_roll_no' => (bool) $s->show_roll_no,
                'show_due_date' => (bool) $s->show_due_date,
            ],
            'school' => [
                'name' => $s->school_name,
                'logo_url' => $svc->logoUrl($s),
                'address' => $s->address,
                'phone' => $s->phone,
                'email' => $s->email,
                'session' => $s->session,
            ],
            'branch' => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code],
            'options' => [
                'paper_sizes' => SettingsService::PAPER_SIZES,
                'accent_colors' => SettingsService::ACCENT_COLORS,
            ],
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updatePrint(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $request->validate([
            'print_logo' => $this->imageRules(),
            'signature' => $this->imageRules(),
            'remove_print_logo' => ['sometimes', 'boolean'],
            'remove_signature' => ['sometimes', 'boolean'],
            'header_text' => ['nullable', 'string', 'max:255'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'paper_size' => ['required', Rule::in(array_column(SettingsService::PAPER_SIZES, 'value'))],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:80'],
            'copy_school' => ['sometimes', 'boolean'],
            'copy_student' => ['sometimes', 'boolean'],
            'copy_bank' => ['sometimes', 'boolean'],
            'show_guardian_phone' => ['sometimes', 'boolean'],
            'show_admission_no' => ['sometimes', 'boolean'],
            'show_roll_no' => ['sometimes', 'boolean'],
            'show_due_date' => ['sometimes', 'boolean'],
        ]);

        $attrs = [
            'header_text' => $request->input('header_text'),
            'footer_text' => $request->input('footer_text'),
            'accent_color' => strtolower((string) $request->input('accent_color')),
            'paper_size' => $request->input('paper_size'),
            'bank_name' => trim((string) $request->input('bank_name')) ?: null,
            'bank_account_number' => trim((string) $request->input('bank_account_number')) ?: null,
        ];
        foreach (['copy_school', 'copy_student', 'copy_bank', 'show_guardian_phone',
            'show_admission_no', 'show_roll_no', 'show_due_date'] as $key) {
            $attrs[$key] = $this->boolInput($request, $key, (bool) $s->{$key});
        }
        if ($request->hasFile('print_logo')) {
            $attrs['print_logo_path'] = $this->storeImage($request, 'print_logo', 'settings/print-logos', $s->print_logo_path);
        } elseif ($request->boolean('remove_print_logo')) {
            $this->deleteImage($s->print_logo_path);
            $attrs['print_logo_path'] = null;
        }
        if ($request->hasFile('signature')) {
            $attrs['signature_path'] = $this->storeImage($request, 'signature', 'settings/signatures', $s->signature_path);
        } elseif ($request->boolean('remove_signature')) {
            $this->deleteImage($s->signature_path);
            $attrs['signature_path'] = null;
        }
        $s->update($attrs);

        $this->audit('settings_print_updated', 'Print settings updated for '.$branch->name, $branch->id, $s, [
            'accent_color' => $s->accent_color, 'paper_size' => $s->paper_size,
            'bank_name' => $s->bank_name,
            'bank_account_set' => filled($s->bank_account_number),
        ]);

        return redirect()->back()->with('success', 'Print settings saved.');
    }

    // ---- 4. Academic Settings ----

    public function academic(): Response
    {
        Gate::authorize('view_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $sections = ClassSection::withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->get()
            ->map(function (ClassSection $cs) use ($branch) {
                $filled = Student::withoutBranchScope()
                    ->where('branch_id', $branch->id)->admitted()
                    ->where('class', $cs->class)->where('section', $cs->section)
                    ->count();

                return [
                    'id' => $cs->id,
                    'class' => $cs->class,
                    'section' => $cs->section,
                    'capacity' => (int) $cs->capacity,
                    'filled' => $filled,
                    'remaining' => max(0, (int) $cs->capacity - $filled),
                ];
            })->values()->all();

        $classes = collect($sections)->groupBy('class')->map(fn ($rows, $class) => [
            'name' => (string) $class,
            'sections_count' => $rows->count(),
            'students_count' => (int) $rows->sum('filled'),
            'capacity' => (int) $rows->sum('capacity'),
        ])->values()->all();

        $subjects = Subject::withoutBranchScope()
            ->where('branch_id', $branch->id)
            ->orderBy('name')->get()
            ->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'name' => $subject->name,
                'is_active' => (bool) $subject->is_active,
                // Staff whose subjects JSON contains this subject name.
                'staff_count' => StaffMember::withoutBranchScope()
                    ->where('branch_id', $branch->id)
                    ->whereJsonContains('subjects', $subject->name)
                    ->count(),
            ])->values()->all();

        return Inertia::render('Settings/Academic', [
            'settings' => [
                'session' => $s->session,
                'session_start' => $s->session_start?->format('Y-m-d'),
                'session_end' => $s->session_end?->format('Y-m-d'),
            ],
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updateAcademic(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $data = $request->validate([
            'session' => ['required', 'string', 'max:20'],
            'session_start' => ['nullable', 'date'],
            'session_end' => ['nullable', 'date', 'after_or_equal:session_start'],
        ]);

        $s->update($data);
        $branch->update(['session' => $data['session']]);

        $this->audit('settings_academic_updated', 'Academic settings updated for '.$branch->name, $branch->id, $s, [
            'session' => $data['session'],
        ]);

        return redirect()->back()->with('success', 'Academic settings saved.');
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80',
                Rule::unique('subjects', 'name')->where('branch_id', $branch->id)],
        ]);

        $subject = Subject::withoutBranchScope()->create([
            'branch_id' => $branch->id,
            'name' => trim($data['name']),
            'is_active' => true,
        ]);

        $this->audit('settings_subject_created', 'Subject added: '.$subject->name, $branch->id, $subject);

        return redirect()->back()->with('success', 'Subject added.');
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        abort_if((int) $subject->branch_id !== (int) $branch->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80',
                Rule::unique('subjects', 'name')->where('branch_id', $branch->id)->ignore($subject->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $subject->update([
            'name' => trim($data['name']),
            'is_active' => $this->boolInput($request, 'is_active', (bool) $subject->is_active),
        ]);

        $this->audit('settings_subject_updated', 'Subject updated: '.$subject->name, $branch->id, $subject, [
            'is_active' => (bool) $subject->is_active,
        ]);

        return redirect()->back()->with('success', 'Subject saved.');
    }

    public function destroySubject(Subject $subject): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        abort_if((int) $subject->branch_id !== (int) $branch->id, 404);

        $name = $subject->name;
        $subject->delete();

        $this->audit('settings_subject_deleted', 'Subject deleted: '.$name, $branch->id, null, [
            'subject_id' => $subject->id, 'name' => $name,
        ]);

        return redirect()->back()->with('success', 'Subject deleted.');
    }

    // ---- 5. Fee Settings ----

    public function fees(): Response
    {
        Gate::authorize('view_settings');
        $branch = $this->branch();
        $s = $this->setting();

        return Inertia::render('Settings/Fees', [
            'settings' => [
                'late_fee_amount' => (int) $s->late_fee_amount,
                'late_fee_grace_days' => (int) $s->late_fee_grace_days,
                'voucher_due_day' => (int) $s->voucher_due_day,
                'currency' => $s->currency,
                'number_formats' => $this->settings()->numberFormats($branch->id),
            ],
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updateFees(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $rules = [
            'late_fee_amount' => ['required', 'integer', 'min:0', 'max:100000'],
            'late_fee_grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'voucher_due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'currency' => ['required', Rule::in(array_merge(SettingsService::CURRENCIES, [$s->currency]))],
            'number_formats' => ['sometimes', 'array'],
        ];
        foreach (SettingsService::NUMBER_KEYS as $key) {
            $rules["number_formats.{$key}.prefix"] = ['sometimes', 'string', 'regex:/^[A-Za-z0-9-]{1,10}$/'];
            $rules["number_formats.{$key}.digits"] = ['sometimes', 'integer', 'min:1', 'max:10'];
        }
        $data = $request->validate($rules);

        $formats = $this->settings()->numberFormats($branch->id);
        foreach (SettingsService::NUMBER_KEYS as $key) {
            if (isset($data['number_formats'][$key]['prefix'])) {
                $formats[$key]['prefix'] = strtoupper(trim($data['number_formats'][$key]['prefix']));
            }
            if (isset($data['number_formats'][$key]['digits'])) {
                $formats[$key]['digits'] = (int) $data['number_formats'][$key]['digits'];
            }
        }

        $s->update([
            'late_fee_amount' => (int) $data['late_fee_amount'],
            'late_fee_grace_days' => (int) $data['late_fee_grace_days'],
            'voucher_due_day' => (int) $data['voucher_due_day'],
            'currency' => $data['currency'],
            'number_formats' => $formats,
        ]);
        $branch->update(['currency' => $data['currency']]);

        $this->audit('settings_fees_updated', 'Fee settings updated for '.$branch->name, $branch->id, $s, [
            'late_fee_amount' => (int) $s->late_fee_amount,
            'voucher_due_day' => (int) $s->voucher_due_day,
        ]);

        return redirect()->back()->with('success', 'Fee settings saved.');
    }

    // ---- 6. WhatsApp Settings (templates only — NO provider/API) ----

    public function whatsapp(): Response
    {
        Gate::authorize('view_settings');
        $branch = $this->branch();
        $s = $this->setting();

        return Inertia::render('Settings/WhatsApp', [
            'settings' => [
                'voucher_template_id' => $s->voucher_template_id,
                'payment_template_id' => $s->payment_template_id,
                'reminder_template_id' => $s->reminder_template_id,
                'attach_pdf' => (bool) $s->attach_pdf,
                'include_message_text' => (bool) $s->include_message_text,
                'guardian_phone_format' => $s->guardian_phone_format,
            ],
            'templates' => MessageTemplate::withoutBranchScope()
                ->where('branch_id', $branch->id)
                ->orderBy('type')->orderBy('name')
                ->get(['id', 'name', 'type'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'type' => $t->type])
                ->values()->all(),
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updateWhatsapp(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $templateRule = fn (string $type) => ['nullable', 'integer',
            Rule::exists('message_templates', 'id')
                ->where('branch_id', $branch->id)->where('type', $type)];

        $data = $request->validate([
            'voucher_template_id' => $templateRule('voucher'),
            'payment_template_id' => $templateRule('payment'),
            'reminder_template_id' => $templateRule('reminder'),
            'attach_pdf' => ['sometimes', 'boolean'],
            'include_message_text' => ['sometimes', 'boolean'],
            'guardian_phone_format' => ['required', Rule::in(SettingsService::PHONE_FORMATS)],
        ]);

        $s->update([
            'voucher_template_id' => $data['voucher_template_id'] ?? null,
            'payment_template_id' => $data['payment_template_id'] ?? null,
            'reminder_template_id' => $data['reminder_template_id'] ?? null,
            'attach_pdf' => $this->boolInput($request, 'attach_pdf', (bool) $s->attach_pdf),
            'include_message_text' => $this->boolInput($request, 'include_message_text', (bool) $s->include_message_text),
            'guardian_phone_format' => $data['guardian_phone_format'],
        ]);

        $this->audit('settings_whatsapp_updated', 'WhatsApp settings updated for '.$branch->name, $branch->id, $s, [
            'voucher_template_id' => $s->voucher_template_id,
            'payment_template_id' => $s->payment_template_id,
            'reminder_template_id' => $s->reminder_template_id,
        ]);

        return redirect()->back()->with('success', 'WhatsApp settings saved.');
    }

    // ---- 9. Notification Settings ----

    public function notifications(): Response
    {
        Gate::authorize('view_settings');
        $s = $this->setting();

        return Inertia::render('Settings/Notifications', [
            'settings' => [
                'voucher_share_reminder' => (bool) $s->voucher_share_reminder,
                'payment_confirmation_share' => (bool) $s->payment_confirmation_share,
                'fee_reminder' => (bool) $s->fee_reminder,
                'follow_up_alerts' => (bool) $s->follow_up_alerts,
            ],
            'can' => ['manage' => $this->canManage()],
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        Gate::authorize('manage_settings');
        $branch = $this->branch();
        $s = $this->setting();

        $request->validate([
            'voucher_share_reminder' => ['sometimes', 'boolean'],
            'payment_confirmation_share' => ['sometimes', 'boolean'],
            'fee_reminder' => ['sometimes', 'boolean'],
            'follow_up_alerts' => ['sometimes', 'boolean'],
        ]);

        $attrs = [];
        foreach (['voucher_share_reminder', 'payment_confirmation_share',
            'fee_reminder', 'follow_up_alerts'] as $key) {
            $attrs[$key] = $this->boolInput($request, $key, (bool) $s->{$key});
        }
        $s->update($attrs);

        $this->audit('settings_notifications_updated', 'Notification settings updated for '.$branch->name, $branch->id, $s, $attrs);

        return redirect()->back()->with('success', 'Notification settings saved.');
    }

    // ---- Private settings files ----

    /**
     * Serve logo / print-logo / signature from the private disk.
     * The school logo is public branding (shown on the login page);
     * print logo + signature require auth and branch authorization
     * (Super Admin any branch, branch users only their own).
     */
    public function file(Request $request, Branch $branch, string $kind): BinaryFileResponse
    {
        abort_unless(in_array($kind, ['logo', 'print-logo', 'signature'], true), 404);

        if ($kind !== 'logo') {
            abort_unless($request->user(), 403);
            abort_if(
                $request->user()->branch_id
                    && (int) $request->user()->branch_id !== (int) $branch->id,
                404,
            );
        }

        $s = $this->settings()->forBranch($branch);
        $path = match ($kind) {
            'logo' => $s?->logo_path,
            'print-logo' => $s?->print_logo_path,
            'signature' => $s?->signature_path,
        };
        abort_if(! $path || ! Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => $kind === 'logo' ? 'public, max-age=3600' : 'private, max-age=3600',
        ]);
    }
}
