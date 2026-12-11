<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\StaffAttendance;
use App\Models\StaffMember;
use App\Models\Student;
use App\Models\StudentTransfer;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClassSectionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $sub;
    private User $admin;
    private User $branchAdmin;
    private User $teacher;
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
        $this->subAdmin = $makeUser('Sub Admin', 'subadmin@school.local', $this->sub, 'branch_admin');
    }

    private function makeSection(Branch $branch, string $class, string $section, int $capacity = 45): ClassSection
    {
        return ClassSection::withoutBranchScope()->create([
            'branch_id' => $branch->id,
            'class' => $class,
            'section' => $section,
            'capacity' => $capacity,
        ]);
    }

    private function makeStudent(Branch $branch, array $overrides = []): Student
    {
        static $seq = 0;
        $seq++;

        return Student::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'admission_no' => 'ADM-T'.str_pad($seq, 4, '0', STR_PAD_LEFT),
            'roll_no' => str_pad($seq, 2, '0', STR_PAD_LEFT),
            'name' => 'Test Student '.$seq,
            'gender' => 'male',
            'class' => '1',
            'section' => 'A',
            'status' => 'admitted',
            'admission_date' => now()->toDateString(),
        ], $overrides));
    }

    private function makeStaff(Branch $branch, array $overrides = []): StaffMember
    {
        static $seq = 0;
        $seq++;

        return StaffMember::withoutBranchScope()->create(array_merge([
            'branch_id' => $branch->id,
            'staff_code' => 'STF-'.$branch->code.'-T'.str_pad($seq, 3, '0', STR_PAD_LEFT),
            'name' => 'Test Staff '.$seq,
            'gender' => 'male',
            'designation' => 'Teacher',
            'department' => 'teaching',
            'joining_date' => now()->subYear()->toDateString(),
            'employment_type' => 'full_time',
            'status' => 'active',
        ], $overrides));
    }

    private function props($response, string $key = null)
    {
        $props = $response->getOriginalContent()->getData()['page']['props'];

        return $key ? $props[$key] : $props;
    }

    /** Items of a paginated prop (Inertia resolves paginators to arrays). */
    private function pageItems($response, string $key = 'rows'): array
    {
        $value = $this->props($response, $key);

        return $value['data'] ?? (is_array($value) ? $value : []);
    }

    public function test_classes_list_groups_sections_with_live_strength(): void
    {
        $this->makeSection($this->main, '1', 'A', 45);
        $this->makeSection($this->main, '1', 'B', 45);
        $this->makeSection($this->main, '2', 'A', 30);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);
        $this->makeStudent($this->main, ['class' => '2', 'section' => 'A']);

        $response = $this->actingAs($this->branchAdmin)->get('/classes');
        $response->assertOk();

        $rows = collect($this->pageItems($response));
        $this->assertEquals(2, $rows->count());
        $class1 = $rows->firstWhere('class', '1');
        $this->assertEquals(2, $class1['section_count']);
        $this->assertEquals(2, $class1['total_students']);
        $this->assertEquals(90, $class1['total_capacity']);
        $class2 = $rows->firstWhere('class', '2');
        $this->assertEquals(1, $class2['total_students']);
        $this->assertEquals(30, $class2['total_capacity']);
    }

    public function test_create_class_and_duplicate_section_rejected(): void
    {
        $response = $this->actingAs($this->branchAdmin)->post('/classes', [
            'class' => '9',
            'sections' => [
                ['section' => 'A', 'capacity' => 40],
                ['section' => 'B', 'capacity' => 40],
            ],
        ]);
        $response->assertRedirect(route('classes.index'));
        $this->assertEquals(2, ClassSection::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('class', '9')->count());

        $this->actingAs($this->branchAdmin)->post('/classes', [
            'class' => '9',
            'sections' => [['section' => 'A', 'capacity' => 40]],
        ])->assertStatus(422);
    }

    public function test_rename_class_moves_sections_and_students(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $student = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $this->actingAs($this->branchAdmin)->put('/classes/1', ['class' => '9'])
            ->assertRedirect(route('classes.index'));

        $this->assertEquals('9', $student->fresh()->class);
        $this->assertTrue(ClassSection::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('class', '9')->exists());
        $this->assertFalse(ClassSection::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('class', '1')->exists());
    }

    public function test_allocate_over_capacity_is_rejected_and_nothing_moves(): void
    {
        $this->makeSection($this->main, '1', 'A', 2);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '01']);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '02']);
        $u1 = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null]);
        $u2 = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null]);

        $this->actingAs($this->branchAdmin)->post('/classes/allocate', [
            'class' => '1', 'section' => 'A', 'student_ids' => [$u1->id, $u2->id],
        ])->assertStatus(422);

        $this->assertNull($u1->fresh()->class);
        $this->assertNull($u2->fresh()->class);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'student_allocated']);
    }

    public function test_allocate_assigns_roll_numbers_sequentially(): void
    {
        $this->makeSection($this->main, '1', 'A', 45);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '01']);
        $u1 = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null, 'admission_no' => 'ADM-2026-0001']);
        $u2 = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null, 'admission_no' => 'ADM-2026-0002']);

        $this->actingAs($this->branchAdmin)->post('/classes/allocate', [
            'class' => '1', 'section' => 'A', 'student_ids' => [$u2->id, $u1->id],
        ])->assertRedirect(route('classes.allocate.index'));

        // Roll order follows admission_no, not the submitted id order.
        $this->assertEquals('02', $u1->fresh()->roll_no);
        $this->assertEquals('03', $u2->fresh()->roll_no);
        $this->assertEquals('1', $u1->fresh()->class);
        $this->assertEquals('A', $u1->fresh()->section);
        $this->assertEquals(2, \App\Models\AuditLog::withoutBranchScope()
            ->where('action', 'student_allocated')->count());
    }

    public function test_allocate_page_lists_only_unallocated_students(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'name' => 'Allocated Kid']);
        $unallocated = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null, 'name' => 'Unallocated Kid']);

        $response = $this->actingAs($this->branchAdmin)->get('/classes/allocate');
        $response->assertOk();

        $rows = collect($this->pageItems($response));
        $this->assertEquals(1, $rows->count());
        $this->assertEquals('Unallocated Kid', $rows->first()['name']);
        $this->assertEquals($unallocated->id, $rows->first()['id']);
        $this->assertEquals(1, $this->props($response, 'counts')['unallocated']);
        $this->assertEquals(1, $this->props($response, 'counts')['allocated']);
    }

    public function test_transfer_requires_reason(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '1', 'B');
        $student = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $this->actingAs($this->branchAdmin)->post('/classes/transfer', [
            'student_id' => $student->id, 'to_class' => '1', 'to_section' => 'B',
        ])->assertSessionHasErrors('reason');
        $this->assertEquals('A', $student->fresh()->section);
    }

    public function test_transfer_updates_student_and_records_history_and_audit(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '1', 'B');
        $student = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '05']);

        $this->actingAs($this->branchAdmin)->post('/classes/transfer', [
            'student_id' => $student->id, 'to_class' => '1', 'to_section' => 'B',
            'reason' => 'Parent requested morning section.',
        ])->assertRedirect(route('classes.transfer.index'));

        $student = $student->fresh();
        $this->assertEquals('1', $student->class);
        $this->assertEquals('B', $student->section);
        $this->assertEquals('01', $student->roll_no);

        $transfer = StudentTransfer::firstOrFail();
        $this->assertEquals($student->id, $transfer->student_id);
        $this->assertEquals('1', $transfer->from_class);
        $this->assertEquals('A', $transfer->from_section);
        $this->assertEquals('05', $transfer->from_roll_no);
        $this->assertEquals('B', $transfer->to_section);
        $this->assertEquals('01', $transfer->to_roll_no);
        $this->assertEquals('Parent requested morning section.', $transfer->reason);
        $this->assertEquals($this->branchAdmin->id, $transfer->transferred_by);
        $this->assertDatabaseHas('audit_logs', [
            'model_type' => Student::class,
            'model_id' => $student->id,
            'action' => 'student_transferred',
        ]);
    }

    public function test_transfer_to_same_section_is_rejected(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $student = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $this->actingAs($this->branchAdmin)->post('/classes/transfer', [
            'student_id' => $student->id, 'to_class' => '1', 'to_section' => 'A',
            'reason' => 'No real move.',
        ])->assertStatus(422);
        $this->assertEquals(0, StudentTransfer::count());
    }

    public function test_transfer_to_full_section_is_rejected(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '1', 'B', 1);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'B', 'roll_no' => '01']);
        $student = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $this->actingAs($this->branchAdmin)->post('/classes/transfer', [
            'student_id' => $student->id, 'to_class' => '1', 'to_section' => 'B',
            'reason' => 'Trying a full section.',
        ])->assertStatus(422);
        $this->assertEquals('A', $student->fresh()->section);
        $this->assertEquals(0, StudentTransfer::count());
    }

    public function test_strength_and_section_students(): void
    {
        $this->makeSection($this->main, '1', 'A', 45);
        $this->makeSection($this->main, '1', 'B', 45);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '02', 'name' => 'Second']);
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'roll_no' => '01', 'name' => 'First']);

        $response = $this->actingAs($this->branchAdmin)->get('/classes/strength');
        $response->assertOk();
        $rows = collect($this->pageItems($response));
        $rowA = $rows->firstWhere('section', 'A');
        $this->assertEquals(45, $rowA['capacity']);
        $this->assertEquals(2, $rowA['filled']);
        $this->assertEquals(43, $rowA['remaining']);
        $this->assertEquals(2, $this->props($response, 'summary')['filled']);

        $detail = $this->actingAs($this->branchAdmin)->get('/classes/strength/1/A');
        $detail->assertOk();
        $students = collect($this->pageItems($detail));
        $this->assertEquals(['First', 'Second'], $students->pluck('name')->all());
    }

    public function test_sections_list_shows_class_teacher_or_dash(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '1', 'B');
        $this->makeStaff($this->main, [
            'name' => 'Class Teacher One',
            'class_teacher_class' => '1',
            'class_teacher_section' => 'A',
        ]);

        $response = $this->actingAs($this->branchAdmin)->get('/classes/sections');
        $response->assertOk();
        $rows = collect($this->pageItems($response));
        $this->assertEquals('Class Teacher One', $rows->firstWhere('section', 'A')['class_teacher']);
        $this->assertEquals('—', $rows->firstWhere('section', 'B')['class_teacher']);
    }

    public function test_delete_blocked_when_students_exist(): void
    {
        $cs = $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '1', 'B');
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $this->actingAs($this->branchAdmin)->delete('/classes/1')->assertStatus(422);
        $this->actingAs($this->branchAdmin)->delete('/classes/sections/'.$cs->id)->assertStatus(422);
        $this->assertTrue(ClassSection::withoutBranchScope()->where('id', $cs->id)->exists());

        // Empty section deletes fine.
        $empty = ClassSection::withoutBranchScope()
            ->where('branch_id', $this->main->id)->where('class', '1')->where('section', 'B')->firstOrFail();
        $this->actingAs($this->branchAdmin)->delete('/classes/sections/'.$empty->id)
            ->assertRedirect(route('classes.sections.index'));
        $this->assertFalse(ClassSection::withoutBranchScope()->where('id', $empty->id)->exists());
    }

    public function test_branch_isolation(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->sub, '9', 'A');
        $mainStudent = $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'name' => 'Main Kid']);
        $this->makeStudent($this->sub, ['class' => '9', 'section' => 'A', 'name' => 'Sub Kid']);

        // Sub admin sees only Sub classes.
        $response = $this->actingAs($this->subAdmin)->get('/classes');
        $response->assertOk();
        $rows = collect($this->pageItems($response));
        $this->assertEquals(['9'], $rows->pluck('class')->all());

        // Main section detail from Sub branch: 404.
        $this->actingAs($this->subAdmin)->get('/classes/strength/1/A')->assertNotFound();

        // Transferring a Main student from Sub branch: 404 (branch-scoped binding).
        $this->actingAs($this->subAdmin)->post('/classes/transfer', [
            'student_id' => $mainStudent->id, 'to_class' => '9', 'to_section' => 'A',
            'reason' => 'Cross-branch attempt.',
        ])->assertNotFound();
    }

    public function test_teacher_cannot_allocate_or_transfer_and_sees_only_own_classes(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeSection($this->main, '3', 'A');
        $this->makeSection($this->main, '5', 'B');
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A', 'name' => 'Other Class Kid']);
        $this->makeStudent($this->main, ['class' => '3', 'section' => 'A', 'name' => 'Own Class Kid']);
        $unallocated = $this->makeStudent($this->main, ['class' => null, 'section' => null, 'roll_no' => null]);
        $this->makeStaff($this->main, [
            'name' => 'Test Teacher',
            'email' => 'teacher1@school.local',
            'class_teacher_class' => '3',
            'class_teacher_section' => 'A',
            'classes_taught' => ['5'],
        ]);

        // Mutations forbidden by middleware (teacher has view_classes only).
        $this->actingAs($this->teacher)->post('/classes/allocate', [
            'class' => '3', 'section' => 'A', 'student_ids' => [$unallocated->id],
        ])->assertForbidden();
        $this->actingAs($this->teacher)->post('/classes/transfer', [
            'student_id' => $unallocated->id, 'to_class' => '3', 'to_section' => 'A',
            'reason' => 'Nope.',
        ])->assertForbidden();

        // Classes list: only 3 and 5.
        $response = $this->actingAs($this->teacher)->get('/classes');
        $response->assertOk();
        $this->assertEquals(['3', '5'], collect($this->pageItems($response))->pluck('class')->all());

        // Own section detail OK; another teacher's section 403.
        $this->actingAs($this->teacher)->get('/classes/strength/3/A')->assertOk();
        $this->actingAs($this->teacher)->get('/classes/strength/1/A')->assertForbidden();

        // Strength list also restricted.
        $strength = $this->actingAs($this->teacher)->get('/classes/strength');
        $strength->assertOk();
        $this->assertEquals(['3', '5'], collect($this->pageItems($strength))->pluck('class')->unique()->values()->all());
    }

    public function test_teacher_without_assignment_sees_empty_lists(): void
    {
        $this->makeSection($this->main, '1', 'A');
        $this->makeStudent($this->main, ['class' => '1', 'section' => 'A']);

        $response = $this->actingAs($this->teacher)->get('/classes');
        $response->assertOk();
        $this->assertEquals(0, collect($this->pageItems($response))->count());
    }

    public function test_staff_show_month_param_returns_that_month(): void
    {
        $staff = $this->makeStaff($this->main, ['name' => 'Monthly Person']);
        $prev = now()->subMonth()->format('Y-m');
        $curr = now()->format('Y-m');
        foreach ([1, 2, 3] as $day) {
            StaffAttendance::withoutBranchScope()->create([
                'branch_id' => $this->main->id,
                'staff_member_id' => $staff->id,
                'date' => now()->subMonth()->startOfMonth()->addDays($day - 1)->toDateString(),
                'status' => $day === 3 ? 'leave' : 'present',
            ]);
        }
        StaffAttendance::withoutBranchScope()->create([
            'branch_id' => $this->main->id,
            'staff_member_id' => $staff->id,
            'date' => now()->startOfMonth()->toDateString(),
            'status' => 'absent',
        ]);

        $response = $this->actingAs($this->branchAdmin)
            ->get('/staff/'.$staff->id.'?month='.$prev);
        $response->assertOk();
        $props = $this->props($response);
        $this->assertEquals($prev, $props['attendance_summary']['month']);
        $this->assertEquals(2, $props['attendance_summary']['present']);
        $this->assertEquals(1, $props['attendance_summary']['leave']);
        $this->assertEquals(3, $props['attendance_summary']['total_days']);
        $this->assertEquals(3, count($props['attendance_history']));

        // Current month (default) shows only this month's row.
        $current = $this->actingAs($this->branchAdmin)->get('/staff/'.$staff->id);
        $current->assertOk();
        $currProps = $this->props($current);
        $this->assertEquals($curr, $currProps['attendance_summary']['month']);
        $this->assertEquals(1, $currProps['attendance_summary']['absent']);
        $this->assertEquals(1, count($currProps['attendance_history']));

        // Invalid month falls back to current month.
        $invalid = $this->actingAs($this->branchAdmin)
            ->get('/staff/'.$staff->id.'?month=not-a-month');
        $invalid->assertOk();
        $this->assertEquals($curr, $this->props($invalid)['attendance_summary']['month']);
    }
}
