<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\Inquiry;
use App\Models\InquiryFollowUp;
use App\Models\Registration;
use App\Models\RegistrationDocument;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Step 3 demo data — deterministic (mt_srand seed).
 *
 * IMPORTANT: seeds NO admitted Student rows — the dashboard totals
 * (120 Main / 60 Sub) are locked. Only class_sections, inquiries (every
 * status, with follow-ups due today + overdue), registrations
 * (registered + pending_admission + one rejected) and their follow-ups.
 */
class StudentModuleSeeder extends Seeder
{
    private array $maleNames = ['Ahmed', 'Hassan', 'Ali', 'Bilal', 'Usman', 'Hamza', 'Umar', 'Zain', 'Abdullah', 'Mustafa'];
    private array $femaleNames = ['Fatima', 'Ayesha', 'Maryam', 'Zainab', 'Hira', 'Mahnoor', 'Amna', 'Sana', 'Iqra', 'Noor'];
    private array $lastNames = ['Raza', 'Khan', 'Ali', 'Ahmed', 'Malik', 'Hussain', 'Shah', 'Butt', 'Chaudhry', 'Mirza'];

    public function run(): void
    {
        mt_srand(20261212);
        $today = now();
        $adminId = User::where('email', 'admin@school.local')->value('id');

        foreach (Branch::orderBy('id')->get() as $branch) {
            $isMain = $branch->code === 'MAIN';

            // Class sections 1–8, A/B, capacity 45 (matches DemoDataSeeder).
            foreach (range(1, 8) as $class) {
                foreach (['A', 'B'] as $section) {
                    ClassSection::firstOrCreate(
                        ['branch_id' => $branch->id, 'class' => (string) $class, 'section' => $section],
                        ['capacity' => 45]
                    );
                }
            }

            $count = $isMain ? 10 : 4;
            $inquiries = [];
            $statuses = ['new', 'contacted', 'visited', 'converted', 'rejected', 'new', 'contacted', 'visited', 'new', 'contacted'];
            for ($i = 0; $i < $count; $i++) {
                $gender = mt_rand(1, 100) <= 55 ? 'male' : 'female';
                $first = $gender === 'male'
                    ? $this->maleNames[array_rand($this->maleNames)]
                    : $this->femaleNames[array_rand($this->femaleNames)];
                $last = $this->lastNames[array_rand($this->lastNames)];
                $status = $statuses[$i % count($statuses)];
                $created = $today->copy()->subDays(mt_rand(0, 20));

                $inquiries[] = Inquiry::create([
                    'branch_id' => $branch->id,
                    'enquiry_no' => 'ENQ-'.$today->format('Y').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT),
                    'student_name' => $first.' '.$last,
                    'father_name' => ($gender === 'male' ? 'Muhammad ' : '').$last,
                    'date_of_birth' => $today->copy()->subYears(mt_rand(6, 12))->toDateString(),
                    'gender' => $gender,
                    'class_applying' => (string) mt_rand(1, 8),
                    'previous_school' => 'Govt. Primary School, Lahore',
                    'phone' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                    'whatsapp' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                    'email' => strtolower($first).'.'.strtolower($last).'@example.com',
                    'address' => 'Lahore',
                    'source' => ['walk-in', 'phone', 'referral', 'online'][array_rand(['walk-in', 'phone', 'referral', 'online'])],
                    'remarks' => 'Demo inquiry — parent visited the campus.',
                    'follow_up_date' => $status === 'new' ? $today->toDateString() : $today->copy()->addDays(mt_rand(1, 5))->toDateString(),
                    'status' => $status,
                    'reject_reason' => $status === 'rejected' ? 'Family shifted to another city.' : null,
                    'assigned_to' => $adminId,
                    'created_at' => $created,
                    'updated_at' => $created,
                ]);
            }

            // Follow-ups: due today + overdue on open inquiries.
            $open = array_values(array_filter($inquiries, fn ($q) => in_array($q->status, ['new', 'contacted', 'visited'], true)));
            $dueDates = [$today->toDateString(), $today->toDateString(), $today->copy()->subDays(2)->toDateString(), $today->copy()->subDays(1)->toDateString(), $today->copy()->addDays(2)->toDateString()];
            foreach ($open as $idx => $inq) {
                if ($idx >= count($dueDates)) {
                    break;
                }
                InquiryFollowUp::create([
                    'branch_id' => $branch->id,
                    'inquiry_id' => $inq->id,
                    'due_date' => $dueDates[$idx],
                    'next_date' => $today->copy()->addDays(3)->toDateString(),
                    'response' => ['interested', 'will_visit', 'no_answer'][array_rand(['interested', 'will_visit', 'no_answer'])],
                    'note' => 'Called the parent; asked to visit the campus this week.',
                    'follow_up_by' => $adminId,
                ]);
            }

            // Registrations: one per converted inquiry + direct ones.
            $regSeq = 1;
            $makeRegistration = function (array $overrides) use ($branch, &$regSeq, $today) {
                $gender = $overrides['gender'] ?? 'male';
                $first = $gender === 'male'
                    ? $this->maleNames[array_rand($this->maleNames)]
                    : $this->femaleNames[array_rand($this->femaleNames)];
                $last = $this->lastNames[array_rand($this->lastNames)];

                return Registration::create(array_merge([
                    'branch_id' => $branch->id,
                    'reg_no' => 'REG-'.$today->format('Y').'-'.str_pad($regSeq++, 4, '0', STR_PAD_LEFT),
                    'name' => $first.' '.$last,
                    'date_of_birth' => $today->copy()->subYears(mt_rand(6, 12))->toDateString(),
                    'gender' => $gender,
                    'address' => 'Lahore',
                    'category' => 'General',
                    'religion' => 'Islam',
                    'medium' => 'english',
                    'guardian_name' => ($gender === 'male' ? 'Muhammad ' : '').$last,
                    'guardian_phone' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                    'guardian_cnic' => '35202-'.mt_rand(1000000, 9999999).'-'.mt_rand(1, 9),
                    'guardian_relation' => 'Father',
                    'guardian_occupation' => 'Shopkeeper',
                    'whatsapp' => '03'.mt_rand(10, 49).'-'.mt_rand(1000000, 9999999),
                    'previous_school' => 'Govt. Primary School, Lahore',
                    'class_applying' => (string) mt_rand(1, 8),
                    'session' => '2026-27',
                    'academic_year' => '2026-27',
                    'fee_type' => 'monthly',
                    'status' => 'registered',
                ], $overrides));
            };

            $registrations = [];
            // Converted inquiries → registrations.
            foreach ($inquiries as $inq) {
                if ($inq->status !== 'converted') {
                    continue;
                }
                $reg = $makeRegistration([
                    'inquiry_id' => $inq->id,
                    'name' => $inq->student_name,
                    'gender' => $inq->gender,
                    'date_of_birth' => $inq->date_of_birth,
                    'guardian_name' => $inq->father_name,
                    'guardian_phone' => $inq->phone,
                    'whatsapp' => $inq->whatsapp,
                    'previous_school' => $inq->previous_school,
                    'class_applying' => $inq->class_applying,
                    'status' => 'registered',
                ]);
                $inq->update(['converted_registration_id' => $reg->id]);
                $registrations[] = $reg;
            }
            // Direct registrations: one registered, one pending admission, one rejected.
            $registrations[] = $makeRegistration(['status' => 'registered']);
            $registrations[] = $makeRegistration(['status' => 'pending_admission']);
            $registrations[] = $makeRegistration(['status' => 'rejected', 'reject_reason' => 'Documents incomplete — birth certificate missing.']);

            // One pending_admission registration from a converted inquiry too.
            if (! empty($registrations)) {
                $registrations[0]->update(['status' => 'pending_admission']);
            }

            // Documents checklist rows for every registration.
            foreach ($registrations as $reg) {
                foreach (RegistrationDocument::TYPES as $type => $label) {
                    RegistrationDocument::create([
                        'branch_id' => $branch->id,
                        'registration_id' => $reg->id,
                        'type' => $type,
                        'status' => mt_rand(1, 100) <= 60 ? 'received' : 'pending',
                        'file_path' => null,
                    ]);
                }
            }

            // Audit trail for the demo inquiries/registrations.
            foreach (array_slice($inquiries, 0, 3) as $inq) {
                AuditLog::create([
                    'branch_id' => $branch->id,
                    'user_id' => $adminId,
                    'action' => 'inquiry_created',
                    'description' => "Inquiry {$inq->enquiry_no} created for {$inq->student_name}",
                    'model_type' => Inquiry::class,
                    'model_id' => $inq->id,
                    'created_at' => $inq->created_at,
                    'updated_at' => $inq->created_at,
                ]);
            }
        }
    }
}
