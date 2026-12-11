<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeeVoucher;
use App\Models\FollowUp;
use App\Models\MessageTemplate;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\FeeService;
use App\Services\NumberGenerator;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Step 9 — General Settings backend contract + security.
 */
class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $branchAdmin;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, RolePermissionSeeder::class, SettingsSeeder::class]);

        $this->main = Branch::where('code', 'MAIN')->firstOrFail();
        $this->sub = Branch::where('code', 'SUB-01')->firstOrFail();

        $make = function (string $name, string $email, ?Branch $branch, string $role): User {
            $user = User::create([
                'name' => $name, 'email' => $email,
                'password' => Hash::make('Admin@123'), 'branch_id' => $branch?->id,
                'is_active' => true,
            ]);
            $user->assignRole($role);

            return $user;
        };
        $this->admin = $make('Super Admin', 'admin@school.local', null, 'super_admin');
        $this->branchAdmin = $make('Branch Admin', 'branchadmin@school.local', $this->main, 'branch_admin');
        $this->teacher = $make('Teacher', 'teacher@school.local', $this->main, 'teacher');
    }

    private function asAdmin()
    {
        return $this->actingAs($this->admin)->withSession(['branch_id' => $this->main->id]);
    }

    private function asBranchAdmin()
    {
        return $this->actingAs($this->branchAdmin)->withSession(['branch_id' => $this->main->id]);
    }

    private function props($response, ?string $key = null)
    {
        $props = $response->getOriginalContent()->getData()['page']['props'];

        return $key === null ? $props : ($props[$key] ?? null);
    }

    private function pageComponent($response): string
    {
        return $response->getOriginalContent()->getData()['page']['component'];
    }

    private function schoolPayload(array $overrides = []): array
    {
        return array_merge([
            'school_name' => 'Bright Future School',
            'address' => 'Main Road, Lahore',
            'phone' => '042-1234567',
            'email' => 'info@bright.local',
            'session' => '2026-27',
            'timezone' => 'Asia/Karachi',
            'date_format' => 'd M Y',
            'currency' => 'PKR',
            'language' => 'en',
        ], $overrides);
    }

    private function makeStudent(Branch $branch, array $overrides = []): Student
    {
        static $seq = 0;
        $seq++;

        return Student::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'admission_no' => 'ADM-T'.$seq,
            'roll_no' => str_pad($seq, 2, '0', STR_PAD_LEFT),
            'name' => 'Test Student '.$seq,
            'gender' => 'male', 'class' => '5', 'section' => 'A',
            'status' => 'admitted', 'admission_date' => now()->toDateString(),
            'guardian_name' => 'Guardian '.$seq, 'guardian_phone' => '0300-1234567',
        ], $overrides));
    }

    private function makeVoucher(Student $student): FeeVoucher
    {
        return FeeVoucher::withoutBranchScope()->create([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'voucher_no' => 'VCH-MAIN-'.now()->format('Ym').'-0001',
            'month' => now()->format('Y-m'),
            'fee_amount' => 5000, 'discount' => 0, 'late_fee' => 0,
            'total_due' => 5000, 'paid_amount' => 0, 'status' => 'unpaid',
            'lifecycle_status' => 'posted',
            'due_date' => now()->addDays(5)->toDateString(),
            'posted_at' => now(),
        ]);
    }

    // ---- Contract pages ----

    public function test_settings_index_redirects_and_all_pages_render_with_contract_props(): void
    {
        $this->asAdmin()->get('/settings')->assertRedirect('/settings/school');

        $pages = [
            '/settings/school' => ['Settings/School', ['settings', 'branch', 'options', 'can']],
            '/administration/branches' => ['Settings/Branches', ['branches', 'can', 'current_branch_id']],
            '/settings/print' => ['Settings/Print', ['settings', 'school', 'branch', 'options', 'can']],
            '/settings/academic' => ['Settings/Academic', ['settings', 'classes', 'sections', 'subjects', 'can']],
            '/settings/fees' => ['Settings/Fees', ['settings', 'can']],
            '/settings/whatsapp' => ['Settings/WhatsApp', ['settings', 'templates', 'can']],
            '/administration/roles' => ['Settings/Roles', ['roles', 'permission_groups', 'can']],
            '/administration/users' => ['Settings/Users', ['users', 'roles', 'branches', 'can', 'current_user_id']],
            '/settings/notifications' => ['Settings/Notifications', ['settings', 'can']],
        ];
        foreach ($pages as $url => [$component, $keys]) {
            $response = $this->asAdmin()->get($url);
            $response->assertOk();
            $this->assertSame($component, $this->pageComponent($response), $url);
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $this->props($response), "{$url} missing {$key}");
            }
        }

        // Seeded defaults: visual identity unchanged.
        $school = $this->props($this->asAdmin()->get('/settings/school'), 'settings');
        $this->assertSame('School Name', $school['school_name']);
        $this->assertSame($this->main->id, $school['branch_id']);
        $fees = $this->props($this->asAdmin()->get('/settings/fees'), 'settings');
        $this->assertSame(200, $fees['late_fee_amount']);
        $this->assertSame(['prefix' => 'VCH', 'digits' => 4], $fees['number_formats']['voucher']);

        // Teacher has no settings access at all.
        $this->actingAs($this->teacher)->get('/settings/school')->assertForbidden();
        $this->actingAs($this->teacher)->put('/settings/school', $this->schoolPayload())->assertForbidden();
    }

    public function test_administration_module_routes_and_old_settings_urls_redirect(): void
    {
        // Administration landing + the three moved pages render for admin.
        $this->asAdmin()->get('/administration')->assertOk();
        foreach (['/administration/branches', '/administration/roles', '/administration/users'] as $url) {
            $this->asAdmin()->get($url)->assertOk();
        }

        // Old General Settings URLs redirect to Administration (307).
        $redirects = [
            '/settings/branches' => '/administration/branches',
            "/settings/branches/{$this->main->id}" => "/administration/branches/{$this->main->id}",
            "/settings/branches/{$this->main->id}/status" => "/administration/branches/{$this->main->id}/status",
            '/settings/roles' => '/administration/roles',
            '/settings/users' => '/administration/users',
            "/settings/users/{$this->teacher->id}" => "/administration/users/{$this->teacher->id}",
            "/settings/users/{$this->teacher->id}/password" => "/administration/users/{$this->teacher->id}/password",
            "/settings/users/{$this->teacher->id}/status" => "/administration/users/{$this->teacher->id}/status",
            "/settings/users/{$this->teacher->id}/photo" => "/administration/users/{$this->teacher->id}/photo",
        ];
        foreach ($redirects as $old => $new) {
            $this->asAdmin()->get($old)->assertStatus(307)->assertRedirect($new);
        }

        // Permissions unchanged by the move: teacher gets nothing,
        // branch admin keeps branches/users but never roles.
        foreach (['/administration/branches', '/administration/roles', '/administration/users'] as $url) {
            $this->actingAs($this->teacher)->get($url)->assertForbidden();
        }
        $this->asBranchAdmin()->get('/administration/branches')->assertOk();
        $this->asBranchAdmin()->get('/administration/users')->assertOk();
        $this->asBranchAdmin()->get('/administration/roles')->assertForbidden();
    }

    public function test_school_update_reflected_in_shared_login_and_print_props(): void
    {
        Storage::fake('local');
        $this->asAdmin()->put('/settings/school', $this->schoolPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 120, 120),
        ]))->assertSessionHasNoErrors();

        $setting = SchoolSetting::where('branch_id', $this->main->id)->firstOrFail();
        $this->assertSame('Bright Future School', $setting->school_name);
        $this->assertNotNull($setting->logo_path);
        Storage::disk('local')->assertExists($setting->logo_path);

        // Shared school prop (authenticated).
        $shared = $this->props($this->asAdmin()->get('/settings/school'), 'school');
        $this->assertSame('Bright Future School', $shared['name']);
        $this->assertNotNull($shared['logo_url']);
        $this->assertSame('2026-27', $shared['session']);
        $this->assertSame('PKR', $shared['currency']);

        // Print page school prop.
        $printSchool = $this->props($this->asAdmin()->get('/settings/print'), 'school');
        $this->assertSame('Bright Future School', $printSchool['name']);
        $this->assertNotNull($printSchool['logo_url']);

        // Login branding (guest) + public logo file.
        $this->post('/logout');
        $login = $this->get('/login');
        $login->assertOk();
        $this->assertSame('Bright Future School', $this->props($login, 'school')['name']);
        $this->assertNotNull($this->props($login, 'school')['logo_url']);
        $this->get($this->props($login, 'school')['logo_url'])->assertOk();

        // Audit recorded.
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings_school_updated']);
    }

    public function test_logo_upload_rejects_non_images_and_remove_works(): void
    {
        Storage::fake('local');
        $evil = tempnam(sys_get_temp_dir(), 'evil');
        file_put_contents($evil, '<?php echo 1;');
        $this->asAdmin()->put('/settings/school', $this->schoolPayload([
            'logo' => new UploadedFile($evil, 'evil.jpg', null, null, true),
        ]))->assertSessionHasErrors('logo');
        @unlink($evil);
        $this->assertNull(SchoolSetting::where('branch_id', $this->main->id)->value('logo_path'));

        $this->asAdmin()->put('/settings/school', $this->schoolPayload([
            'logo' => UploadedFile::fake()->image('logo.png', 80, 80),
        ]))->assertSessionHasNoErrors();
        $path = SchoolSetting::where('branch_id', $this->main->id)->value('logo_path');
        $this->assertNotNull($path);

        $this->asAdmin()->put('/settings/school', $this->schoolPayload(['remove_logo' => 1]))
            ->assertSessionHasNoErrors();
        $this->assertNull(SchoolSetting::where('branch_id', $this->main->id)->value('logo_path'));
        Storage::disk('local')->assertMissing($path);
    }

    // ---- Branches ----

    public function test_branch_create_copies_settings_is_isolated_and_appears_in_selector(): void
    {
        // Customise Main print settings first — new branch copies them.
        $this->asAdmin()->put('/settings/print', [
            'accent_color' => '#1d4ed8', 'paper_size' => 'a5',
            'header_text' => 'Main Header', 'footer_text' => 'Main Footer',
            'copy_school' => 1, 'copy_student' => 1, 'copy_bank' => 0,
            'show_guardian_phone' => 1, 'show_admission_no' => 1,
            'show_roll_no' => 1, 'show_due_date' => 1,
        ])->assertSessionHasNoErrors();

        $this->asAdmin()->post('/administration/branches', [
            'name' => 'North Campus', 'code' => 'north-1',
            'address' => 'North Road', 'phone' => '042-999', 'email' => 'north@school.local',
            'session' => '2026-27', 'timezone' => 'Asia/Karachi',
            'date_format' => 'd M Y', 'currency' => 'PKR', 'language' => 'en',
        ])->assertSessionHasNoErrors();

        $branch = Branch::where('code', 'NORTH-1')->firstOrFail();
        $setting = SchoolSetting::where('branch_id', $branch->id)->firstOrFail();
        $this->assertSame('#1d4ed8', $setting->accent_color);
        $this->assertSame('North Road', $setting->address); // own identity
        $this->assertFalse((bool) $setting->copy_bank);
        $this->assertSame(5, Subject::withoutBranchScope()->where('branch_id', $branch->id)->count());

        // Listed with zero operational data + in the super-admin selector.
        $response = $this->asAdmin()->get('/administration/branches');
        $row = collect($this->props($response, 'branches'))->firstWhere('code', 'NORTH-1');
        $this->assertSame(0, $row['students_count']);
        $this->assertSame(0, $row['staff_count']);
        $this->assertContains('NORTH-1', collect($this->props($response, 'branches'))->pluck('code')->all());

        // Settings are separate per branch.
        $this->actingAs($this->admin)->withSession(['branch_id' => $branch->id])
            ->put('/settings/school', $this->schoolPayload(['school_name' => 'North School']))
            ->assertSessionHasNoErrors();
        $this->assertSame('North School', SchoolSetting::where('branch_id', $branch->id)->value('school_name'));
        $this->assertSame('School Name', SchoolSetting::where('branch_id', $this->main->id)->value('school_name'));
    }

    public function test_branch_admin_only_own_branch_and_cannot_create_or_deactivate(): void
    {
        $response = $this->asBranchAdmin()->get('/administration/branches');
        $response->assertOk();
        $this->assertCount(1, $this->props($response, 'branches'));
        $this->assertFalse($this->props($response, 'can')['create']);
        $this->assertFalse($this->props($response, 'can')['manage_all']);

        $payload = [
            'name' => 'Sub Campus 1', 'code' => 'SUB-01', 'session' => '2026-27',
            'timezone' => 'Asia/Karachi', 'date_format' => 'd M Y',
            'currency' => 'PKR', 'language' => 'en',
        ];
        $this->asBranchAdmin()->post('/administration/branches', $payload)->assertForbidden();
        $this->asBranchAdmin()->put("/administration/branches/{$this->sub->id}", $payload)->assertNotFound();
        $this->asBranchAdmin()->patch("/administration/branches/{$this->main->id}/status", ['is_active' => 0])
            ->assertForbidden();

        // Crafted branch_id in a settings payload cannot reach Sub.
        $this->asBranchAdmin()->put('/settings/school', $this->schoolPayload([
            'branch_id' => $this->sub->id, 'school_name' => 'Main Only School',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Main Only School', SchoolSetting::where('branch_id', $this->main->id)->value('school_name'));
        $this->assertSame('School Name', SchoolSetting::where('branch_id', $this->sub->id)->value('school_name'));
    }

    // ---- Print ----

    public function test_print_settings_flow_into_voucher_print_props_and_pdf(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        Storage::fake('local');
        $this->asAdmin()->put('/settings/school', $this->schoolPayload())->assertSessionHasNoErrors();
        $this->asAdmin()->put('/settings/print', [
            'print_logo' => UploadedFile::fake()->image('print-logo.png', 100, 100),
            'signature' => UploadedFile::fake()->image('signature.png', 160, 60),
            'accent_color' => '#be123c', 'paper_size' => 'thermal',
            'bank_name' => 'Demo Bank', 'bank_account_number' => 'PK00-DEMO-1234',
            'header_text' => 'Custom Header XYZ', 'footer_text' => 'Custom Footer XYZ',
            'copy_school' => 1, 'copy_student' => 0, 'copy_bank' => 1,
            'show_guardian_phone' => 0, 'show_admission_no' => 1,
            'show_roll_no' => 0, 'show_due_date' => 1,
        ])->assertSessionHasNoErrors();

        $response = $this->asAdmin()->get("/fees/printing/voucher/{$voucher->id}");
        $response->assertOk();
        $this->assertSame('Bright Future School', $this->props($response, 'school')['name']);
        $printSettings = $this->props($response, 'printSettings');
        $this->assertSame('#be123c', $printSettings['accentColor']);
        $this->assertSame('thermal', $printSettings['paperSize']);
        $this->assertSame('Demo Bank', $printSettings['bankName']);
        $this->assertSame('PK00-DEMO-1234', $printSettings['bankAccountNumber']);
        $this->assertFalse($printSettings['copyStudent']);
        $this->assertFalse($printSettings['showRollNo']);
        $print = $this->props($response, 'print');
        $this->assertSame('thermal', $print['paper']);
        $this->assertSame(['School Copy', 'Bank Copy'], $print['copies']);

        // Communication PDF carries branding + header/footer text and
        // honours show-field toggles (roll no / guardian phone hidden).
        $pdf = $this->asAdmin()->get("/communication/vouchers/{$voucher->id}/pdf");
        $pdf->assertOk();
        $content = $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $content);
        $this->assertStringContainsString('Bright Future School', $content);
        $this->assertStringContainsString('Custom Header XYZ', $content);
        $this->assertStringContainsString('Custom Footer XYZ', $content);
        // Copy toggles drive the PDF columns: School + Bank only here.
        $this->assertSame(1, substr_count($content, 'SCHOOL COPY'));
        $this->assertSame(0, substr_count($content, 'STUDENT COPY'));
        $this->assertSame(1, substr_count($content, 'BANK COPY'));
        $this->assertSame(2, substr_count($content, 'PK00-DEMO-1234'));
        $this->assertSame(2, substr_count($content, 'Demo Bank'));
        $this->assertStringNotContainsString('Roll No.', $content);
        $this->assertStringNotContainsString('Guardian Phone', $content);
        // Print logo + signature images are embedded in the PDF.
        $this->assertStringContainsString('/Subtype /Image', $content);
    }

    public function test_bank_settings_save_and_voucher_pdf_is_one_landscape_page_with_three_copies(): void
    {
        $student = $this->makeStudent($this->main);
        $voucher = $this->makeVoucher($student);

        // Seeded demo values stay blank — no reference bank/account data.
        $setting = SchoolSetting::where('branch_id', $this->main->id)->firstOrFail();
        $this->assertNull($setting->bank_name);
        $this->assertNull($setting->bank_account_number);

        $this->asAdmin()->put('/settings/print', [
            'accent_color' => '#be123c', 'paper_size' => 'a4',
            'bank_name' => 'Demo Bank', 'bank_account_number' => 'PK00-DEMO-1234',
            'copy_school' => 1, 'copy_student' => 1, 'copy_bank' => 1,
            'show_guardian_phone' => 1, 'show_admission_no' => 1,
            'show_roll_no' => 1, 'show_due_date' => 1,
        ])->assertSessionHasNoErrors();

        $setting->refresh();
        $this->assertSame('Demo Bank', $setting->bank_name);
        $this->assertSame('PK00-DEMO-1234', $setting->bank_account_number);

        $response = $this->asAdmin()->get("/fees/printing/voucher/{$voucher->id}?paper=a4");
        $response->assertOk();
        $this->assertSame(
            ['School Copy', 'Student Copy', 'Bank Copy'],
            $this->props($response, 'print')['copies'],
        );
        $this->assertSame('Demo Bank', $this->props($response, 'printSettings')['bankName']);
        $this->assertSame('PK00-DEMO-1234', $this->props($response, 'printSettings')['bankAccountNumber']);
        $this->assertNotEmpty($this->props($response, 'vouchers')[0]['issue_date']);

        $pdf = $this->asAdmin()->get("/communication/vouchers/{$voucher->id}/pdf");
        $pdf->assertOk();
        $content = $pdf->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        // Exactly one A4 landscape page.
        $this->assertStringContainsString('/Count 1', $content);
        $this->assertStringContainsString('/MediaBox [0 0 841.89 595.28]', $content);
        // Three copies side by side, each with account + bank details.
        foreach (['SCHOOL COPY', 'STUDENT COPY', 'BANK COPY'] as $label) {
            $this->assertSame(1, substr_count($content, $label), $label);
        }
        $this->assertSame(3, substr_count($content, 'Account No.'));
        $this->assertSame(3, substr_count($content, 'PK00-DEMO-1234'));
        $this->assertSame(3, substr_count($content, 'Demo Bank'));
        $this->assertSame(3, substr_count($content, 'Invoice No:-'));
        $this->assertSame(3, substr_count($content, 'Particulars'));
        $this->assertSame(3, substr_count($content, 'Total Amount:-'));

        // Clearing the fields stores nulls; labels still print with a
        // blank handwriting line instead of stale values.
        $this->asAdmin()->put('/settings/print', [
            'accent_color' => '#be123c', 'paper_size' => 'a4',
            'bank_name' => '', 'bank_account_number' => '',
            'copy_school' => 1, 'copy_student' => 1, 'copy_bank' => 1,
            'show_guardian_phone' => 1, 'show_admission_no' => 1,
            'show_roll_no' => 1, 'show_due_date' => 1,
        ])->assertSessionHasNoErrors();
        $setting->refresh();
        $this->assertNull($setting->bank_name);
        $this->assertNull($setting->bank_account_number);
        $blankPdf = $this->asAdmin()->get("/communication/vouchers/{$voucher->id}/pdf")->getContent();
        $this->assertSame(3, substr_count($blankPdf, 'Account No.'));
        $this->assertStringNotContainsString('PK00-DEMO-1234', $blankPdf);
    }

    // ---- Academic / subjects ----

    public function test_academic_subjects_drive_staff_options(): void
    {
        ClassSection::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'class' => '5', 'section' => 'A', 'capacity' => 30,
        ]);
        $this->makeStudent($this->main);

        $academic = $this->asAdmin()->get('/settings/academic');
        $this->assertSame('5', $this->props($academic, 'classes')[0]['name']);
        $this->assertSame(1, $this->props($academic, 'sections')[0]['filled']);
        $this->assertSame(29, $this->props($academic, 'sections')[0]['remaining']);
        $this->assertContains('English', collect($this->props($academic, 'subjects'))->pluck('name')->all());

        $this->asAdmin()->post('/settings/academic/subjects', ['name' => 'Robotics'])
            ->assertSessionHasNoErrors();
        $staffCreate = $this->asAdmin()->get('/staff/create');
        $this->assertContains('Robotics', $this->props($staffCreate, 'subjects'));

        $subject = Subject::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('name', 'Robotics')->firstOrFail();
        $this->asAdmin()->put("/settings/academic/subjects/{$subject->id}", [
            'name' => 'Robotics', 'is_active' => 0,
        ])->assertSessionHasNoErrors();
        $staffCreate = $this->asAdmin()->get('/staff/create');
        $this->assertNotContains('Robotics', $this->props($staffCreate, 'subjects'));

        // Session syncs to the branch row.
        $this->asAdmin()->put('/settings/academic', [
            'session' => '2027-28', 'session_start' => '2027-04-01', 'session_end' => '2028-03-31',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2027-28', $this->main->fresh()->session);
    }

    // ---- Fees / numbers ----

    public function test_fee_settings_and_number_formats_drive_new_numbers_and_defaults(): void
    {
        $formats = [];
        foreach (['inquiry', 'registration', 'admission', 'staff', 'voucher', 'receipt'] as $key) {
            $formats[$key] = ['prefix' => strtoupper(substr($key, 0, 3)), 'digits' => 4];
        }
        $formats['voucher'] = ['prefix' => 'INV', 'digits' => 6];
        $formats['inquiry'] = ['prefix' => 'ENQX', 'digits' => 2];

        $this->asAdmin()->put('/settings/fees', [
            'late_fee_amount' => 350, 'late_fee_grace_days' => 3,
            'voucher_due_day' => 15, 'currency' => 'PKR',
            'number_formats' => $formats,
        ])->assertSessionHasNoErrors();

        $month = now()->format('Y-m');
        $this->assertSame(
            'INV-MAIN-'.str_replace('-', '', $month).'-000001',
            NumberGenerator::nextVoucherNo($this->main->id, $month),
        );
        $this->assertSame('ENQX-'.now()->format('Y').'-01', NumberGenerator::nextEnquiryNo($this->main->id));

        $fees = app(FeeService::class);
        $this->assertSame(15, (int) $fees->dueDateFor($month, $this->main->id)->format('d'));
        // Late fee default from settings (no allocation rule).
        $this->assertSame(350, $fees->lateFeeFor(now()->subDays(30), null));

        // Other branch keeps config defaults.
        $this->assertSame(
            'VCH-SUB-01-'.str_replace('-', '', $month).'-0001',
            NumberGenerator::nextVoucherNo($this->sub->id, $month),
        );
    }

    // ---- WhatsApp ----

    public function test_whatsapp_template_selection_validation_and_no_provider_fields(): void
    {
        $make = fn (Branch $b, string $name, string $type) => MessageTemplate::withoutBranchScope()->create([
            'branch_id' => $b->id, 'name' => $name, 'type' => $type,
            'body' => 'Hello {student_name} from {school_name}', 'is_default' => true,
        ]);
        $voucherT = $make($this->main, 'Voucher Custom', 'voucher');
        $paymentT = $make($this->main, 'Payment Custom', 'payment');
        $reminderT = $make($this->main, 'Reminder Custom', 'reminder');
        $subVoucherT = $make($this->sub, 'Sub Voucher', 'voucher');

        $page = $this->asAdmin()->get('/settings/whatsapp');
        $keys = array_keys($this->props($page, 'settings'));
        $this->assertSame(
            ['voucher_template_id', 'payment_template_id', 'reminder_template_id',
                'attach_pdf', 'include_message_text', 'guardian_phone_format'],
            $keys,
        );

        // Wrong type in a slot + other branch's template: rejected.
        $this->asAdmin()->put('/settings/whatsapp', [
            'voucher_template_id' => $paymentT->id,
            'guardian_phone_format' => 'international',
        ])->assertSessionHasErrors('voucher_template_id');
        $this->asAdmin()->put('/settings/whatsapp', [
            'voucher_template_id' => $subVoucherT->id,
            'guardian_phone_format' => 'international',
        ])->assertSessionHasErrors('voucher_template_id');

        $this->asAdmin()->put('/settings/whatsapp', [
            'voucher_template_id' => $voucherT->id,
            'payment_template_id' => $paymentT->id,
            'reminder_template_id' => $reminderT->id,
            'attach_pdf' => 1, 'include_message_text' => 0,
            'guardian_phone_format' => 'local',
        ])->assertSessionHasNoErrors();

        // Communication page receives the selected template + settings.
        $comm = $this->asAdmin()->get('/communication/vouchers');
        $this->assertSame($voucherT->id, $this->props($comm, 'template')['id']);
        $this->assertSame($voucherT->id, $this->props($comm, 'communicationSettings')['voucherTemplateId']);
        $this->assertFalse($this->props($comm, 'communicationSettings')['includeMessageText']);
    }

    // ---- Roles ----

    public function test_role_matrix_grant_revoke_immediate_super_locked_delete_rules(): void
    {
        // Branch Admin cannot manage roles.
        $this->asBranchAdmin()->get('/administration/roles')->assertForbidden();

        $this->asAdmin()->post('/administration/roles', [
            'name' => 'Exam Coordinator', 'label' => 'Exam Coordinator',
            'permissions' => ['view_dashboard', 'view_students'],
        ])->assertSessionHasNoErrors();
        $role = Role::findByName('exam_coordinator');
        $this->assertSame('Exam Coordinator', $role->getAttribute('label'));

        $user = User::create([
            'name' => 'Exam User', 'email' => 'exam@school.local',
            'password' => Hash::make('Admin@123'), 'branch_id' => $this->main->id, 'is_active' => true,
        ]);
        $user->assignRole('exam_coordinator');
        $this->assertTrue($user->fresh()->can('view_students'));

        // Revoke applies immediately.
        $this->asAdmin()->put("/administration/roles/{$role->id}", [
            'permissions' => ['view_dashboard'],
        ])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->can('view_students'));
        $this->assertTrue($user->fresh()->can('view_dashboard'));

        // Delete with users blocked; super admin locked.
        $this->asAdmin()->delete("/administration/roles/{$role->id}")->assertSessionHasErrors('role');
        $super = Role::findByName('super_admin');
        $this->asAdmin()->put("/administration/roles/{$super->id}", ['permissions' => []])
            ->assertSessionHasErrors('permissions');
        $this->asAdmin()->delete("/administration/roles/{$super->id}")->assertSessionHasErrors('role');
        $this->assertTrue($this->admin->fresh()->can('manage_roles'));

        // Empty custom role can be deleted.
        $this->asAdmin()->post('/administration/roles', ['name' => 'Temp Role', 'permissions' => []])
            ->assertSessionHasNoErrors();
        $temp = Role::findByName('temp_role');
        $this->asAdmin()->delete("/administration/roles/{$temp->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('roles', ['name' => 'temp_role']);
    }

    public function test_role_seeder_rerun_preserves_customisations(): void
    {
        $teacher = Role::findByName('teacher');
        $teacher->syncPermissions(['view_dashboard']);

        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(['view_dashboard'], Role::findByName('teacher')->permissions->pluck('name')->all());
        // Super admin always complete; branch admin keeps manage_users.
        $this->assertTrue(Role::findByName('super_admin')->hasPermissionTo('manage_users'));
        $this->assertTrue(Role::findByName('branch_admin')->hasPermissionTo('manage_users'));
        $this->assertFalse(Role::findByName('branch_admin')->hasPermissionTo('manage_roles'));
    }

    // ---- Users ----

    public function test_user_create_login_and_branch_admin_restrictions(): void
    {
        // Branch Admin creates a user in own branch; they can log in.
        $this->asBranchAdmin()->post('/administration/users', [
            'name' => 'New Accountant', 'email' => 'newacc@school.local',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'role' => 'accountant', 'branch_id' => $this->main->id,
        ])->assertSessionHasNoErrors();
        $created = User::where('email', 'newacc@school.local')->firstOrFail();
        $this->assertSame($this->main->id, $created->branch_id);
        $this->assertTrue($created->hasRole('accountant'));

        $this->post('/logout');
        $this->post('/login', ['email' => 'newacc@school.local', 'password' => 'Secret@123'])
            ->assertRedirect('/dashboard');
        $this->assertNotNull($created->fresh()->last_login_at);
        $this->post('/logout');

        // Branch Admin cannot create Super Admin or other-branch users.
        $this->asBranchAdmin()->post('/administration/users', [
            'name' => 'Evil', 'email' => 'evil@school.local',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'role' => 'super_admin', 'branch_id' => null,
        ])->assertForbidden();
        $this->asBranchAdmin()->post('/administration/users', [
            'name' => 'Other Branch', 'email' => 'other@school.local',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'role' => 'teacher', 'branch_id' => $this->sub->id,
        ])->assertSessionHasErrors('branch_id');

        // Branch Admin cannot edit Super Admin or another branch's user.
        $subUser = User::create([
            'name' => 'Sub Teacher', 'email' => 'subteacher@school.local',
            'password' => Hash::make('Admin@123'), 'branch_id' => $this->sub->id, 'is_active' => true,
        ]);
        $subUser->assignRole('teacher');
        $payload = ['name' => 'X', 'email' => 'x@school.local', 'role' => 'teacher', 'branch_id' => $this->main->id];
        $this->asBranchAdmin()->put("/administration/users/{$this->admin->id}", $payload)->assertNotFound();
        $this->asBranchAdmin()->put("/administration/users/{$subUser->id}", $payload)->assertNotFound();

        // Users list for Branch Admin: own branch only, no super_admin role option.
        $page = $this->asBranchAdmin()->get('/administration/users');
        $emails = collect($this->props($page, 'users'))->pluck('email')->all();
        $this->assertNotContains('admin@school.local', $emails);
        $this->assertNotContains('subteacher@school.local', $emails);
        $this->assertNotContains('super_admin', collect($this->props($page, 'roles'))->pluck('name')->all());
        $this->assertFalse($this->props($page, 'can')['create_super_admin']);
    }

    public function test_no_self_escalation_deactivation_blocks_login_password_reset(): void
    {
        // Cannot change own role or deactivate self.
        $this->asBranchAdmin()->put("/administration/users/{$this->branchAdmin->id}", [
            'name' => 'Branch Admin', 'email' => 'branchadmin@school.local',
            'role' => 'super_admin', 'branch_id' => null,
        ])->assertSessionHasErrors('role');
        $this->asBranchAdmin()->patch("/administration/users/{$this->branchAdmin->id}/status", ['is_active' => 0])
            ->assertSessionHasErrors('is_active');
        $this->assertTrue($this->branchAdmin->fresh()->hasRole('branch_admin'));

        // Super Admin can create another Super Admin (branch null).
        $this->asAdmin()->post('/administration/users', [
            'name' => 'Second Admin', 'email' => 'admin2@school.local',
            'password' => 'Secret@123', 'password_confirmation' => 'Secret@123',
            'role' => 'super_admin', 'branch_id' => null,
        ])->assertSessionHasNoErrors();
        $this->assertNull(User::where('email', 'admin2@school.local')->value('branch_id'));

        // Deactivate teacher -> login blocked; password reset works.
        $this->asAdmin()->patch("/administration/users/{$this->teacher->id}/status", ['is_active' => 0])
            ->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', ['email' => 'teacher@school.local', 'password' => 'Admin@123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->asAdmin()->patch("/administration/users/{$this->teacher->id}/status", ['is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->asAdmin()->post("/administration/users/{$this->teacher->id}/password", [
            'password' => 'NewPass@123', 'password_confirmation' => 'NewPass@123',
        ])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', ['email' => 'teacher@school.local', 'password' => 'NewPass@123'])
            ->assertRedirect('/dashboard');

        // Password never in audit log.
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings_user_password_reset']);
        $changes = \App\Models\AuditLog::where('action', 'settings_user_password_reset')->value('changes');
        $this->assertStringNotContainsString('NewPass@123', (string) json_encode($changes));
    }

    // ---- Notifications ----

    public function test_follow_up_alerts_toggle_controls_dashboard_follow_ups(): void
    {
        FollowUp::withoutBranchScope()->create([
            'branch_id' => $this->main->id,
            'contact_name' => 'Parent One', 'contact_phone' => '0300-1111111',
            'title' => 'Fee follow-up', 'due_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $dashboard = $this->asAdmin()->get('/dashboard');
        $this->assertNotEmpty($this->props($dashboard, 'tables')['follow_ups']);

        $this->asAdmin()->put('/settings/notifications', [
            'voucher_share_reminder' => 1, 'payment_confirmation_share' => 1,
            'fee_reminder' => 1, 'follow_up_alerts' => 0,
        ])->assertSessionHasNoErrors();

        $dashboard = $this->asAdmin()->get('/dashboard');
        $this->assertSame([], $this->props($dashboard, 'tables')['follow_ups']);
        $this->assertFalse($this->props($dashboard, 'notificationSettings')['followUpAlerts']);
    }
}
