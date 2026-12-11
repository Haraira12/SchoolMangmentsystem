<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\Inquiry;
use App\Models\InquiryFollowUp;
use App\Models\Registration;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $teacher;
    private User $frontDesk;
    private User $subFrontDesk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, RolePermissionSeeder::class]);

        $this->main = Branch::where('code', 'MAIN')->firstOrFail();
        $this->sub = Branch::where('code', 'SUB-01')->firstOrFail();

        foreach (range(1, 8) as $class) {
            foreach (['A', 'B'] as $section) {
                ClassSection::withoutBranchScope()->create([
                    'branch_id' => $this->main->id, 'class' => (string) $class, 'section' => $section, 'capacity' => 45,
                ]);
                ClassSection::withoutBranchScope()->create([
                    'branch_id' => $this->sub->id, 'class' => (string) $class, 'section' => $section, 'capacity' => 45,
                ]);
            }
        }

        $this->admin = $this->makeUser('admin@school.local', 'super_admin', null);
        $this->teacher = $this->makeUser('teacher@school.local', 'teacher', $this->main->id);
        $this->frontDesk = $this->makeUser('frontdesk@school.local', 'front_desk', $this->main->id);
        $this->subFrontDesk = $this->makeUser('subfront@school.local', 'front_desk', $this->sub->id);
    }

    private function makeUser(string $email, string $role, ?int $branchId): User
    {
        $user = User::create([
            'name' => $role, 'email' => $email,
            'password' => Hash::make('Admin@123'), 'branch_id' => $branchId,
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function asAdmin()
    {
        return $this->actingAs($this->admin)->withSession(['branch_id' => $this->main->id]);
    }

    private function inquiryPayload(array $overrides = []): array
    {
        return array_merge([
            'student_name' => 'Test Child',
            'father_name' => 'Test Father',
            'gender' => 'male',
            'class_applying' => '5',
            'phone' => '0300-1234567',
            'source' => 'walk-in',
            'follow_up_date' => now()->toDateString(),
        ], $overrides);
    }

    private function registrationPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Child',
            'gender' => 'male',
            'guardian_name' => 'Test Father',
            'guardian_phone' => '0300-1234567',
            'class_applying' => '5',
            'session' => '2026-27',
        ], $overrides);
    }

    private function makePendingRegistration(array $overrides = []): Registration
    {
        $reg = $this->asAdmin()->post('/students/registration', $this->registrationPayload($overrides));
        $reg->assertRedirect();
        $registration = Registration::orderByDesc('id')->firstOrFail();
        $this->asAdmin()->post("/students/registration/{$registration->id}/send-to-admission")->assertRedirect();

        return $registration->fresh();
    }

    public function test_full_flow_inquiry_to_registration_to_admission(): void
    {
        // Inquiry
        $this->asAdmin()->post('/students/inquiry', $this->inquiryPayload())->assertRedirect();
        $inquiry = Inquiry::firstOrFail();
        $this->assertMatchesRegularExpression('/^ENQ-\d{4}-0001$/', $inquiry->enquiry_no);
        $this->assertSame('new', $inquiry->status);

        // Convert: registration pre-filled from the inquiry
        $create = $this->asAdmin()->get("/students/registration/create?inquiry_id={$inquiry->id}");
        $create->assertOk();
        $prefill = $create->getOriginalContent()->getData()['page']['props']['prefill'];
        $this->assertSame('Test Child', $prefill['name']);
        $this->assertSame('Test Father', $prefill['guardian_name']);

        // Registration
        $this->asAdmin()->post('/students/registration', $this->registrationPayload(['inquiry_id' => $inquiry->id]))
            ->assertRedirect();
        $registration = Registration::firstOrFail();
        $this->assertMatchesRegularExpression('/^REG-\d{4}-0001$/', $registration->reg_no);
        $this->assertSame('registered', $registration->status);
        $this->assertSame('converted', $inquiry->fresh()->status);
        $this->assertSame($registration->id, $inquiry->fresh()->converted_registration_id);

        // Send to admission + admit
        $this->asAdmin()->post("/students/registration/{$registration->id}/send-to-admission")->assertRedirect();
        $this->assertSame('pending_admission', $registration->fresh()->status);

        $this->asAdmin()->post("/students/admission/{$registration->id}/admit", [
            'class' => '5', 'section' => 'A', 'admission_date' => now()->toDateString(),
        ])->assertRedirect();

        $student = Student::firstOrFail();
        $this->assertMatchesRegularExpression('/^ADM-\d{4}-0001$/', $student->admission_no);
        $this->assertSame('01', $student->roll_no);
        $this->assertSame('admitted', $student->status);
        $this->assertSame('Test Child', $student->name);
        $this->assertSame('admitted', $registration->fresh()->status);
        $this->assertSame($student->id, $registration->fresh()->student_id);

        // Second admission in the same class/section gets roll 02.
        $reg2 = $this->makePendingRegistration(['name' => 'Second Child']);
        $this->asAdmin()->post("/students/admission/{$reg2->id}/admit", [
            'class' => '5', 'section' => 'A', 'admission_date' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame('02', Student::where('name', 'Second Child')->firstOrFail()->roll_no);

        // Admitted list shows both.
        $list = $this->asAdmin()->get('/students/admission/admitted');
        $list->assertOk();
        $rows = $list->getOriginalContent()->getData()['page']['props']['rows'];
        $this->assertSame(2, $rows['total']);
    }

    public function test_inquiry_reject_requires_reason(): void
    {
        $this->asAdmin()->post('/students/inquiry', $this->inquiryPayload())->assertRedirect();
        $inquiry = Inquiry::firstOrFail();

        $this->asAdmin()->post("/students/inquiry/{$inquiry->id}/status", ['status' => 'rejected'])
            ->assertSessionHasErrors('reject_reason');
        $this->assertSame('new', $inquiry->fresh()->status);

        $this->asAdmin()->post("/students/inquiry/{$inquiry->id}/status", [
            'status' => 'rejected', 'reject_reason' => 'Family moved away.',
        ])->assertRedirect();
        $this->assertSame('rejected', $inquiry->fresh()->status);
        $this->assertSame('Family moved away.', $inquiry->fresh()->reject_reason);
    }

    public function test_admission_reject_requires_reason(): void
    {
        $registration = $this->makePendingRegistration();

        $this->asAdmin()->post("/students/admission/{$registration->id}/reject", [])
            ->assertSessionHasErrors('reject_reason');
        $this->assertSame('pending_admission', $registration->fresh()->status);

        $this->asAdmin()->post("/students/admission/{$registration->id}/reject", [
            'reject_reason' => 'Documents incomplete.',
        ])->assertRedirect();
        $this->assertSame('rejected', $registration->fresh()->status);
        $this->assertSame('Documents incomplete.', $registration->fresh()->reject_reason);
    }

    public function test_branch_isolation(): void
    {
        $this->asAdmin()->post('/students/inquiry', $this->inquiryPayload())->assertRedirect();
        $inquiry = Inquiry::firstOrFail();

        // Sub-branch front desk sees nothing from Main.
        $list = $this->actingAs($this->subFrontDesk)->get('/students/inquiry');
        $list->assertOk();
        $rows = $list->getOriginalContent()->getData()['page']['props']['rows'];
        $this->assertSame(0, $rows['total']);

        // Direct access to another branch's record is a 404.
        $this->actingAs($this->subFrontDesk)->get("/students/inquiry/{$inquiry->id}")->assertNotFound();

        // And a crafted branch_id on create cannot smuggle data into Main.
        $this->actingAs($this->subFrontDesk)->post('/students/inquiry', $this->inquiryPayload([
            'student_name' => 'Sub Child', 'branch_id' => $this->main->id,
        ]))->assertRedirect();
        $this->assertSame($this->sub->id, Inquiry::where('student_name', 'Sub Child')->firstOrFail()->branch_id);
    }

    public function test_teacher_cannot_create_or_admit(): void
    {
        // Teacher can view lists but cannot create.
        $this->actingAs($this->teacher)->get('/students/inquiry')->assertOk();
        $this->actingAs($this->teacher)->post('/students/inquiry', $this->inquiryPayload())->assertForbidden();
        $this->actingAs($this->teacher)->post('/students/registration', $this->registrationPayload())->assertForbidden();

        // Teacher cannot admit.
        $registration = $this->makePendingRegistration();
        $this->actingAs($this->teacher)->post("/students/admission/{$registration->id}/admit", [
            'class' => '5', 'section' => 'A', 'admission_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->assertSame(0, Student::count());
    }

    public function test_front_desk_can_create_inquiry_and_registration_but_cannot_admit(): void
    {
        $this->actingAs($this->frontDesk)->post('/students/inquiry', $this->inquiryPayload())->assertRedirect();
        $this->assertSame(1, Inquiry::count());

        $this->actingAs($this->frontDesk)->post('/students/registration', $this->registrationPayload())->assertRedirect();
        $this->assertSame(1, Registration::count());

        $registration = $this->makePendingRegistration(['name' => 'Admit Target']);
        $this->actingAs($this->frontDesk)->post("/students/admission/{$registration->id}/admit", [
            'class' => '5', 'section' => 'A', 'admission_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->assertSame(0, Student::count());
    }

    public function test_dashboard_follow_ups_include_pending_inquiry_follow_ups(): void
    {
        $this->asAdmin()->post('/students/inquiry', $this->inquiryPayload())->assertRedirect();
        $inquiry = Inquiry::firstOrFail();
        InquiryFollowUp::withoutBranchScope()->create([
            'branch_id' => $this->main->id,
            'inquiry_id' => $inquiry->id,
            'due_date' => now()->toDateString(),
            'note' => 'Call the parent today.',
            'follow_up_by' => $this->admin->id,
        ]);

        $response = $this->asAdmin()->get('/dashboard');
        $response->assertOk();
        $followUps = $response->getOriginalContent()->getData()['page']['props']['tables']['follow_ups'];
        $inquiryItems = array_filter($followUps, fn ($f) => ($f['type'] ?? null) === 'Inquiry');
        $this->assertNotEmpty($inquiryItems);
        $first = array_values($inquiryItems)[0];
        $this->assertStringContainsString((string) $inquiry->id, $first['url']);
    }

    public function test_global_search_includes_inquiries_and_registrations(): void
    {
        $this->asAdmin()->post('/students/inquiry', $this->inquiryPayload(['student_name' => 'Searchable Kid']))->assertRedirect();
        $this->asAdmin()->post('/students/registration', $this->registrationPayload(['name' => 'Searchable Kid']))->assertRedirect();

        $response = $this->asAdmin()->getJson('/search?q=Searchable');
        $response->assertOk();
        $this->assertCount(1, $response->json('inquiries'));
        $this->assertCount(1, $response->json('registrations'));
    }
}
