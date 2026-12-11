<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $branchAdmin;
    private User $teacher;
    private User $frontDesk;
    private User $subAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, RolePermissionSeeder::class]);

        $this->main = Branch::where('code', 'MAIN')->firstOrFail();
        $this->sub = Branch::where('code', 'SUB-01')->firstOrFail();

        $makeUser = function (string $name, string $email, ?Branch $branch, string $role): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make('Admin@123'),
                'branch_id' => $branch?->id,
            ]);
            $user->assignRole($role);

            return $user;
        };

        $this->admin = $makeUser('Super Admin', 'admin@school.local', null, 'super_admin');
        $this->branchAdmin = $makeUser('Branch Admin', 'branchadmin@school.local', $this->main, 'branch_admin');
        $this->teacher = $makeUser('Test Teacher', 'teacher1@school.local', $this->main, 'teacher');
        $this->frontDesk = $makeUser('Front Desk', 'frontdesk@school.local', $this->main, 'front_desk');
        $this->subAdmin = $makeUser('Sub Admin', 'subadmin@school.local', $this->sub, 'branch_admin');
    }

    private function makeStaff(Branch $branch, array $overrides = []): StaffMember
    {
        static $seq = 0;
        $seq++;

        return StaffMember::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'staff_code' => 'STF-'.$branch->code.'-T'.str_pad($seq, 3, '0', STR_PAD_LEFT),
            'name' => 'Test Staff '.$seq,
            'father_name' => 'Test Father',
            'gender' => 'male',
            'cnic' => '35202-1234567-1',
            'phone' => '0300-1234567',
            'email' => 'staff'.$seq.'@school.local',
            'designation' => 'Teacher',
            'department' => 'teaching',
            'joining_date' => now()->subYear()->toDateString(),
            'employment_type' => 'full_time',
            'status' => 'active',
        ], $overrides));
    }

    private function validStaffPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Teacher',
            'father_name' => 'Muhammad New',
            'gender' => 'female',
            'cnic' => '35202-7654321-2',
            'phone' => '0301-7654321',
            'email' => 'new.teacher@school.local',
            'designation' => 'Teacher',
            'department' => 'teaching',
            'joining_date' => now()->subMonths(2)->toDateString(),
            'employment_type' => 'full_time',
            'status' => 'active',
            'degrees' => [
                ['level' => 'bachelor', 'degree_name' => 'BSc Computer Science', 'university' => 'University of the Punjab', 'passing_year' => 2018, 'marks_grade' => '3.4 CGPA'],
                ['level' => 'master', 'degree_name' => 'MSc Mathematics', 'university' => 'University of the Punjab', 'passing_year' => 2020, 'marks_grade' => '3.6 CGPA'],
            ],
        ], $overrides);
    }

    public function test_add_staff_flow_creates_staff_degrees_and_redirects_to_profile(): void
    {
        Storage::fake('local');

        $response = $this->actingAs($this->branchAdmin)
            ->post('/staff', array_merge($this->validStaffPayload(), [
                'photo' => UploadedFile::fake()->image('photo.png'),
                'documents' => [
                    ['type' => 'cnic', 'file' => UploadedFile::fake()->create('cnic.pdf', 50, 'application/pdf')],
                ],
            ]));

        $staff = StaffMember::withoutBranchScope()->where('email', 'new.teacher@school.local')->firstOrFail();
        $response->assertRedirect(route('staff.show', $staff));
        $this->assertTrue(str_starts_with($staff->staff_code, 'STF-MAIN-'));
        $this->assertEquals($this->main->id, $staff->branch_id);
        $this->assertNotNull($staff->photo_path);
        $this->assertEquals(2, $staff->degrees()->count());
        $this->assertEquals('BSc Computer Science', $staff->degrees()->orderBy('sort_order')->first()->degree_name);
        $this->assertEquals(1, $staff->documents()->count());
        $this->assertEquals('cnic', $staff->documents()->first()->type);
        Storage::disk('local')->assertExists($staff->photo_path);
        Storage::disk('local')->assertExists($staff->documents()->first()->stored_path);
    }

    public function test_bad_cnic_fails_validation(): void
    {
        $response = $this->actingAs($this->branchAdmin)
            ->post('/staff', $this->validStaffPayload(['cnic' => '35202-123']));

        $response->assertSessionHasErrors('cnic');
        $this->assertDatabaseMissing('staff_members', ['email' => 'new.teacher@school.local']);
    }

    public function test_attendance_marking_is_idempotent_on_resave(): void
    {
        $s1 = $this->makeStaff($this->main, ['name' => 'Att One']);
        $s2 = $this->makeStaff($this->main, ['name' => 'Att Two']);
        $date = now()->toDateString();
        $payload = fn () => [
            'date' => $date,
            'statuses' => [
                ['staff_member_id' => $s1->id, 'status' => 'present'],
                ['staff_member_id' => $s2->id, 'status' => 'present'],
            ],
        ];

        $this->actingAs($this->branchAdmin)->post('/staff/attendance', $payload())
            ->assertRedirect(route('staff.attendance.index', ['date' => $date]));
        $this->assertEquals(2, StaffAttendance::count());

        // Re-save with one status changed: still 2 rows, status updated.
        $this->actingAs($this->branchAdmin)->post('/staff/attendance', [
            'date' => $date,
            'statuses' => [
                ['staff_member_id' => $s1->id, 'status' => 'late', 'remarks' => 'Traffic'],
                ['staff_member_id' => $s2->id, 'status' => 'present'],
            ],
        ])->assertRedirect(route('staff.attendance.index', ['date' => $date]));

        $this->assertEquals(2, StaffAttendance::count());
        $this->assertEquals('late', StaffAttendance::where('staff_member_id', $s1->id)->first()->status);
        $this->assertEquals('Traffic', StaffAttendance::where('staff_member_id', $s1->id)->first()->remarks);
    }

    public function test_dashboard_strip_matches_attendance_rows(): void
    {
        $statuses = ['present', 'present', 'late', 'absent', 'leave'];
        foreach ($statuses as $status) {
            $staff = $this->makeStaff($this->main);
            StaffAttendance::withoutBranchScope()->create([
                'branch_id' => $this->main->id,
                'staff_member_id' => $staff->id,
                'date' => now()->toDateString(),
                'status' => $status,
            ]);
        }

        $response = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->get('/dashboard');
        $response->assertOk();
        $att = $response->getOriginalContent()->getData()['page']['props']['summary']['attendance'];

        $rows = StaffAttendance::withoutBranchScope()
            ->where('branch_id', $this->main->id)->whereDate('date', now()->toDateString())->get();
        // DashboardService counts present+late together as "present".
        $this->assertEquals($rows->whereIn('status', ['present', 'late'])->count(), $att['present']);
        $this->assertEquals($rows->where('status', 'absent')->count(), $att['absent']);
        $this->assertEquals($rows->where('status', 'leave')->count(), $att['leave']);
        $this->assertEquals($rows->where('status', 'late')->count(), $att['late']);
        $this->assertEquals(0, $att['not_marked']);
    }

    public function test_branch_isolation(): void
    {
        $mainStaff = $this->makeStaff($this->main, ['name' => 'Main Only Person']);
        $subStaff = $this->makeStaff($this->sub, ['name' => 'Sub Only Person']);

        // Sub-branch admin list: sees own staff, not Main staff.
        $this->actingAs($this->subAdmin)->get('/staff')
            ->assertOk()
            ->assertDontSee('Main Only Person')
            ->assertSee('Sub Only Person');

        // Direct URL to Main staff from Sub branch: 404.
        $this->actingAs($this->subAdmin)->get('/staff/'.$mainStaff->id)->assertNotFound();

        // Crafted branch_id in store is ignored: Main admin stays in Main.
        $this->actingAs($this->branchAdmin)
            ->post('/staff', array_merge($this->validStaffPayload(), ['branch_id' => $this->sub->id]))
            ->assertRedirect();
        $created = StaffMember::withoutBranchScope()->where('email', 'new.teacher@school.local')->firstOrFail();
        $this->assertEquals($this->main->id, $created->branch_id);
    }

    public function test_teacher_cannot_create_staff(): void
    {
        $this->actingAs($this->teacher)
            ->post('/staff', $this->validStaffPayload())
            ->assertForbidden();
    }

    public function test_teacher_can_view_own_profile_but_not_others(): void
    {
        $own = $this->makeStaff($this->main, ['name' => 'Own Teacher', 'email' => 'teacher1@school.local']);
        $other = $this->makeStaff($this->main, ['name' => 'Other Teacher', 'email' => 'other@school.local']);

        $this->actingAs($this->teacher)->get('/staff/'.$own->id)->assertOk();
        $this->actingAs($this->teacher)->get('/staff/'.$other->id)->assertForbidden();
        // Own-profile shortcut route also lands on the same profile.
        $this->actingAs($this->teacher)->get('/staff/profile')
            ->assertRedirect(route('staff.show', $own));
    }

    public function test_front_desk_can_mark_own_branch_attendance_but_not_other_branch(): void
    {
        $own = $this->makeStaff($this->main, ['name' => 'FD Own']);
        $other = $this->makeStaff($this->sub, ['name' => 'FD Other']);
        $date = now()->toDateString();

        $this->actingAs($this->frontDesk)->post('/staff/attendance', [
            'date' => $date,
            'statuses' => [['staff_member_id' => $own->id, 'status' => 'present']],
        ])->assertRedirect(route('staff.attendance.index', ['date' => $date]));
        // assertDatabaseHas compares the raw stored value ('Y-m-d 00:00:00'
        // via Eloquent's date cast), so assert through the model instead.
        $saved = StaffAttendance::where('staff_member_id', $own->id)
            ->whereDate('date', $date)->firstOrFail();
        $this->assertEquals('present', $saved->status);

        $this->actingAs($this->frontDesk)->post('/staff/attendance', [
            'date' => $date,
            'statuses' => [['staff_member_id' => $other->id, 'status' => 'present']],
        ])->assertNotFound();
    }

    public function test_front_desk_cannot_create_staff(): void
    {
        $this->actingAs($this->frontDesk)
            ->post('/staff', $this->validStaffPayload())
            ->assertForbidden();
    }

    public function test_cancel_requires_reason_and_marks_staff_left(): void
    {
        $staff = $this->makeStaff($this->main, ['name' => 'Leaving Person']);

        $this->actingAs($this->branchAdmin)
            ->post('/staff/'.$staff->id.'/cancel', [])
            ->assertSessionHasErrors('reason');
        $this->assertEquals('active', $staff->fresh()->status);

        $this->actingAs($this->branchAdmin)
            ->post('/staff/'.$staff->id.'/cancel', ['reason' => 'Resigned for a new job.'])
            ->assertRedirect(route('staff.show', $staff));
        $this->assertEquals('left', $staff->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'model_type' => StaffMember::class,
            'model_id' => $staff->id,
            'action' => 'staff_cancelled',
        ]);
    }

    public function test_global_search_finds_staff_by_cnic_and_designation(): void
    {
        $this->makeStaff($this->main, ['name' => 'Searchable Person', 'cnic' => '35202-9998887-3', 'designation' => 'Librarian']);

        $byCnic = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->getJson('/search?q=9998887');
        $byCnic->assertOk();
        $this->assertStringContainsString('Searchable Person', json_encode($byCnic->json('staff')));

        $byDesignation = $this->actingAs($this->admin)
            ->withSession(['branch_id' => $this->main->id])
            ->getJson('/search?q=Librarian');
        $byDesignation->assertOk();
        $this->assertStringContainsString('Searchable Person', json_encode($byDesignation->json('staff')));
        // One click opens the profile.
        $this->assertStringContainsString('/staff/', $byDesignation->json('staff')[0]['url']);
    }

    public function test_monthly_attendance_counts_and_detail(): void
    {
        $staff = $this->makeStaff($this->main, ['name' => 'Monthly Person']);
        $month = now()->format('Y-m');
        foreach ([1, 2, 3] as $day) {
            StaffAttendance::withoutBranchScope()->create([
                'branch_id' => $this->main->id,
                'staff_member_id' => $staff->id,
                'date' => now()->startOfMonth()->addDays($day - 1)->toDateString(),
                'status' => $day === 3 ? 'leave' : 'present',
            ]);
        }

        $response = $this->actingAs($this->branchAdmin)
            ->get('/staff/attendance/monthly?month='.$month.'&staff_id='.$staff->id);
        $response->assertOk();
        $props = $response->getOriginalContent()->getData()['page']['props'];
        $row = collect($props['rows'])->firstWhere('staff_id', $staff->id);
        $this->assertEquals(2, $row['present']);
        $this->assertEquals(1, $row['leave']);
        $this->assertEquals(3, $row['total_days']);
        $this->assertEquals('Monthly Person', $props['selected']['staff']['name']);
        $this->assertNotEmpty($props['selected']['days']);
    }
}
