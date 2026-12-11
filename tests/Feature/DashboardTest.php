<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\FeeVoucher;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, RolePermissionSeeder::class]);

        $this->main = Branch::where('code', 'MAIN')->firstOrFail();
        $this->sub = Branch::where('code', 'SUB-01')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@school.local',
            'password' => Hash::make('Admin@123'),
            'branch_id' => null,
        ]);
        $this->admin->assignRole('super_admin');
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
            'gender' => 'male',
            'class' => '5',
            'section' => 'A',
            'status' => 'admitted',
            'admission_date' => now()->toDateString(),
        ], $overrides));
    }

    private function makeVoucher(Student $student, string $status, int $totalDue, int $paid): FeeVoucher
    {
        static $seq = 0;
        $seq++;

        return FeeVoucher::withoutBranchScope()->create([
            'branch_id' => $student->branch_id,
            'student_id' => $student->id,
            'voucher_no' => 'VCH-T'.$seq,
            'month' => now()->format('Y-m'),
            'fee_amount' => $totalDue,
            'discount' => 0,
            'total_due' => $totalDue,
            'paid_amount' => $paid,
            'status' => $status,
            'due_date' => now()->addDays(5)->toDateString(),
            'posted_at' => now(),
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_and_logout_work(): void
    {
        $this->post('/login', ['email' => 'admin@school.local', 'password' => 'Admin@123'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->admin);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_dashboard_totals_follow_the_locked_identities(): void
    {
        // 3 admitted students: 2 male, 1 female.
        $m1 = $this->makeStudent($this->main, ['gender' => 'male']);
        $m2 = $this->makeStudent($this->main, ['gender' => 'male', 'class' => '6']);
        $f1 = $this->makeStudent($this->main, ['gender' => 'female']);
        // One left student must NOT count.
        $this->makeStudent($this->main, ['gender' => 'male', 'status' => 'left']);

        // Vouchers: 1 paid (5000), 1 partial (paid 2000 of 5000), 1 unpaid (5000).
        $this->makeVoucher($m1, 'paid', 5000, 5000);
        $this->makeVoucher($m2, 'partial', 5000, 2000);
        $this->makeVoucher($f1, 'unpaid', 5000, 0);

        $response = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->get('/dashboard');

        $response->assertOk();
        $summary = $response->getOriginalContent()->getData()['page']['props']['summary'];

        $this->assertSame(3, $summary['students']['total']);
        $this->assertSame(2, $summary['students']['male']);
        $this->assertSame(1, $summary['students']['female']);

        // Locked identities.
        $fees = $summary['fees'];
        $this->assertSame(1 + 1 + 1, $fees['voucher_total']);
        $this->assertSame($fees['paid_count'] + $fees['partial_count'] + $fees['unpaid_count'], $fees['voucher_total']);
        $this->assertSame(7000, $fees['collected']);
        $this->assertSame(8000, $fees['pending']);
        $this->assertSame($fees['collected'] + $fees['pending'], $fees['total_due']);
    }

    public function test_branch_isolation_on_dashboard(): void
    {
        $this->makeStudent($this->main, ['gender' => 'male']);
        $this->makeStudent($this->main, ['gender' => 'female']);
        $this->makeStudent($this->sub, ['gender' => 'male']);

        $mainResponse = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->get('/dashboard');
        $mainSummary = $mainResponse->getOriginalContent()->getData()['page']['props']['summary'];
        $this->assertSame(2, $mainSummary['students']['total']);

        $subResponse = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->sub->id])
            ->get('/dashboard');
        $subSummary = $subResponse->getOriginalContent()->getData()['page']['props']['summary'];
        $this->assertSame(1, $subSummary['students']['total']);
    }

    public function test_drill_down_lists_only_matching_students(): void
    {
        $this->makeStudent($this->main, ['gender' => 'male', 'name' => 'Male One']);
        $this->makeStudent($this->main, ['gender' => 'female', 'name' => 'Female One']);

        $response = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->get('/dashboard/students?gender=female');

        $response->assertOk();
        $rows = $response->getOriginalContent()->getData()['page']['props']['rows'];
        $this->assertSame(1, $rows['total']);
        $this->assertSame('Female One', $rows['data'][0]['name']);
    }

    public function test_fees_are_hidden_for_roles_without_fee_permission(): void
    {
        $teacher = User::create([
            'name' => 'Teacher',
            'email' => 'teacher@school.local',
            'password' => Hash::make('Admin@123'),
            'branch_id' => $this->main->id,
        ]);
        $teacher->assignRole('teacher');

        $this->makeStudent($this->main);
        $response = $this->actingAs($teacher)->get('/dashboard');
        $response->assertOk();
        $summary = $response->getOriginalContent()->getData()['page']['props']['summary'];
        $this->assertNull($summary['fees']['collected']);
        $this->assertSame(1, $summary['students']['total']);

        // And the fee drill-down itself is forbidden server-side.
        $this->actingAs($teacher)->get('/dashboard/fees')->assertForbidden();
    }

    public function test_branch_user_cannot_switch_branch(): void
    {
        $branchAdmin = User::create([
            'name' => 'Branch Admin',
            'email' => 'ba@school.local',
            'password' => Hash::make('Admin@123'),
            'branch_id' => $this->main->id,
        ]);
        $branchAdmin->assignRole('branch_admin');

        $this->actingAs($branchAdmin)
            ->post('/branch/switch', ['branch_id' => $this->sub->id])
            ->assertForbidden();
    }

    public function test_super_admin_can_switch_branch_and_see_its_data(): void
    {
        $this->makeStudent($this->sub, ['gender' => 'female']);

        $response = $this->actingAs($this->admin)
            ->post('/branch/switch', ['branch_id' => $this->sub->id]);
        $response->assertRedirect();

        $dashboard = $this->actingAs($this->admin)->get('/dashboard');
        $summary = $dashboard->getOriginalContent()->getData()['page']['props']['summary'];
        $this->assertSame(1, $summary['students']['total']);
        $this->assertSame(1, $summary['students']['female']);
    }

    public function test_global_search_returns_grouped_results(): void
    {
        $student = $this->makeStudent($this->main, ['name' => 'Zara Searchable', 'admission_no' => 'ADM-SEARCH-1']);
        StaffMember::withoutBranchScope()->create([
            'branch_id' => $this->main->id,
            'staff_code' => 'STF-SEARCH-1',
            'name' => 'Zara Teacher',
            'designation' => 'Teacher',
            'department' => 'teaching',
            'gender' => 'female',
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->getJson('/search?q=Zara');

        $response->assertOk();
        $this->assertCount(1, $response->json('students'));
        $this->assertSame('ADM-SEARCH-1', $student->admission_no);
        $this->assertCount(1, $response->json('staff'));
    }

    public function test_todays_attendance_counts(): void
    {
        $s1 = StaffMember::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_code' => 'STF-A1', 'name' => 'A One',
            'designation' => 'Teacher', 'department' => 'teaching', 'gender' => 'male', 'status' => 'active',
        ]);
        $s2 = StaffMember::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_code' => 'STF-A2', 'name' => 'A Two',
            'designation' => 'Clerk', 'department' => 'admin', 'gender' => 'female', 'status' => 'active',
        ]);
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_member_id' => $s1->id,
            'date' => now()->toDateString(), 'status' => 'present',
        ]);
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id, 'staff_member_id' => $s2->id,
            'date' => now()->toDateString(), 'status' => 'absent',
        ]);

        $response = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->get('/dashboard');
        $summary = $response->getOriginalContent()->getData()['page']['props']['summary'];

        $this->assertSame(2, $summary['staff']['total']);
        $this->assertSame(1, $summary['attendance']['present']);
        $this->assertSame(1, $summary['attendance']['absent']);
        $this->assertSame(0, $summary['attendance']['leave']);
    }
}
