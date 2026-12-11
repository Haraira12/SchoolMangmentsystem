<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\ClassSection;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeVoucher;
use App\Models\Student;
use App\Models\StudentFeeAllocation;
use App\Support\CurrentBranch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Step 6 — Fees. Shared server-side money rules + serializers.
 *
 * Every amount is recalculated here from structures / allocation rules;
 * client-sent totals, balances and branch_id are never trusted.
 *   discount  = percent (rounded) or fixed, capped at the gross amount
 *   total_due = fee_amount - discount + late_fee
 */
class FeeService
{
    public function branchId(): int
    {
        return (int) (CurrentBranch::id() ?? auth()->user()?->branch_id);
    }

    public function branch(): ?Branch
    {
        return Branch::find($this->branchId());
    }

    public function session(): string
    {
        return (string) ($this->branch()?->session ?: config('school.session'));
    }

    public function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_fees');
    }

    public function can(): array
    {
        return ['manage' => $this->canManage()];
    }

    /**
     * Cross-branch guard for route-model-bound fee records: a record
     * from another branch 404s, exactly as if it did not exist.
     * (Binding itself runs before SetCurrentBranch, so the check is
     * explicit here — never rely on the UI to hide another branch.)
     */
    public function assertInBranch(\Illuminate\Database\Eloquent\Model $model): void
    {
        abort_if((int) $model->branch_id !== $this->branchId(), 404);
    }

    // ---- Money rules ----

    /** Discount for a gross amount under an allocation rule (capped). */
    public function discountFor(int $gross, ?string $type, int $value): int
    {
        $discount = match ($type) {
            'percent' => (int) round($gross * min(100, max(0, $value)) / 100),
            'fixed' => max(0, $value),
            default => 0,
        };

        return min($gross, $discount);
    }

    /** Due date for a voucher month: branch Fee Settings due day. */
    public function dueDateFor(string $month, ?int $branchId = null): Carbon
    {
        $defaults = app(SettingsService::class)->feeDefaults($branchId ?? $this->branchId());
        $dueDay = max(1, min(28, (int) $defaults['voucher_due_day']));

        return Carbon::createFromFormat('Y-m', $month)->startOfMonth()->day($dueDay);
    }

    /**
     * Late fee due for a voucher/allocation as of today: the allocation
     * rule (or config defaults) once today is past due_date + grace.
     */
    public function lateFeeFor(?Carbon $dueDate, ?StudentFeeAllocation $allocation): int
    {
        if (! $dueDate) {
            return 0;
        }
        $defaults = app(SettingsService::class)
            ->feeDefaults($allocation?->branch_id ?? $this->branchId());
        $amount = $allocation?->late_fee_amount ?? $defaults['late_fee_amount'];
        $grace = $allocation?->late_fee_grace_days ?? $defaults['late_fee_grace_days'];

        return now()->startOfDay()->gt($dueDate->copy()->addDays((int) $grace)->startOfDay())
            ? (int) $amount
            : 0;
    }

    /**
     * Assess the late fee on a posted voucher if it is overdue beyond
     * grace and no late fee has been assessed yet. Updates total_due
     * once. Caller holds the voucher row lock inside a transaction.
     * Returns the assessed amount (0 when nothing changed).
     */
    public function assessLateFee(FeeVoucher $voucher): int
    {
        if (! $voucher->isPosted() || (int) $voucher->late_fee > 0) {
            return 0;
        }
        $allocation = $voucher->student_fee_allocation_id
            ? StudentFeeAllocation::withoutBranchScope()->find($voucher->student_fee_allocation_id)
            : null;
        $lateFee = $this->lateFeeFor($voucher->due_date, $allocation);
        if ($lateFee <= 0) {
            return 0;
        }
        $voucher->late_fee = $lateFee;
        $voucher->total_due = max(0, $voucher->fee_amount - $voucher->discount + $lateFee);
        $voucher->save();

        return $lateFee;
    }

    /** Monthly-frequency structures of an allocation (voucher heads). */
    public function monthlyStructures(StudentFeeAllocation $allocation): Collection
    {
        $structures = $allocation->relationLoaded('structures')
            ? $allocation->structures
            : $allocation->structures()->get();

        return $structures->where('frequency', 'monthly')->values();
    }

    /**
     * Amounts for one monthly voucher from an allocation:
     * ['fee_amount', 'discount', 'late_fee', 'total_due', 'items'].
     */
    public function monthlyAmounts(StudentFeeAllocation $allocation, string $month): array
    {
        $items = $this->monthlyStructures($allocation);
        $gross = (int) $items->sum('amount');
        $discount = $this->discountFor($gross, $allocation->discount_type, (int) $allocation->discount_value);
        $lateFee = $this->lateFeeFor($this->dueDateFor($month), $allocation);

        return [
            'fee_amount' => $gross,
            'discount' => $discount,
            'late_fee' => $lateFee,
            'total_due' => max(0, $gross - $discount + $lateFee),
            'items' => $items,
        ];
    }

    // ---- Options / shared props ----

    /** Month options: last 6 + next 3 months, newest first. */
    public function monthOptions(): array
    {
        $months = [];
        for ($i = 3; $i >= -6; $i--) {
            $m = now()->copy()->addMonths($i);
            $months[] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
        }

        return $months;
    }

    public function monthLabel(string $month): string
    {
        return Carbon::createFromFormat('Y-m', $month)->format('F Y');
    }

    public function classOptions(): array
    {
        return ClassSection::classesForBranch();
    }

    public function sectionOptions(): array
    {
        return ClassSection::query()->distinct()->orderBy('section')
            ->pluck('section')->values()->all();
    }

    public function classSections(): array
    {
        return ClassSection::orderByRaw('CAST(class AS INTEGER)')->orderBy('section')
            ->get(['class', 'section'])
            ->map(fn ($cs) => ['class' => $cs->class, 'section' => $cs->section])
            ->all();
    }

    /**
     * School / branch / printSettings props for print pages.
     * Step 9: branding + print preferences come from the branch's
     * General Settings (config only as fallback before seeding).
     */
    public function printSchoolBranch(?Branch $branch = null): array
    {
        $branch ??= $this->branch();
        $settings = app(SettingsService::class);
        $school = $settings->schoolProp($branch);

        return [
            'school' => [
                'name' => $school['name'],
                'logo_url' => $school['logo_url'],
                'session' => $school['session'],
                'currency' => $school['currency'],
                'address' => $school['address'],
                'phone' => $school['phone'],
                'email' => $school['email'],
            ],
            'branch' => [
                'id' => $branch?->id,
                'name' => $branch?->name,
                'code' => $branch?->code,
                'session' => $branch?->session,
                'address' => $school['address'],
                'phone' => $school['phone'],
                'email' => $school['email'],
            ],
            'printSettings' => $settings->printSettingsProp($branch),
        ];
    }

    /**
     * Validate/normalise print params: paper a4|thermal, copies subset.
     * Defaults come from Print Settings (paper size + copy toggles);
     * explicit request params still win.
     */
    public function printParams(array $input, bool $bulk): array
    {
        $print = app(SettingsService::class)->printSettingsProp($this->branch());

        $paper = in_array($input['paper'] ?? null, ['a4', 'thermal'], true)
            ? $input['paper']
            : ($print['paperSize'] === 'thermal' ? 'thermal' : 'a4');

        $copiesInput = $input['copies'] ?? null;
        if (is_string($copiesInput)) {
            $copiesInput = array_filter(array_map('trim', explode(',', $copiesInput)));
        }
        if (is_array($copiesInput) && $copiesInput !== []) {
            $copies = array_values(array_intersect(['school', 'student', 'bank'], $copiesInput));
        } else {
            $copies = array_values(array_filter(
                ['school', 'student', 'bank'],
                fn ($c) => $print['copies'][$c] ?? true,
            ));
        }
        $labels = ['school' => 'School Copy', 'student' => 'Student Copy', 'bank' => 'Bank Copy'];

        return [
            'paper' => $paper,
            'paper_size' => $print['paperSize'],
            'copies' => array_map(fn ($c) => $labels[$c], $copies),
            'bulk' => $bulk,
            'accent_color' => $print['accentColor'],
            'header_text' => $print['headerText'],
            'footer_text' => $print['footerText'],
            'print_logo_url' => $print['printLogoUrl'],
            'signature_url' => $print['signatureUrl'],
            'bank_name' => $print['bankName'],
            'bank_account_number' => $print['bankAccountNumber'],
            'show_guardian_phone' => $print['showGuardianPhone'],
            'show_admission_no' => $print['showAdmissionNo'],
            'show_roll_no' => $print['showRollNo'],
            'show_due_date' => $print['showDueDate'],
        ];
    }

    // ---- Serializers ----

    public function studentSummary(?Student $student): ?array
    {
        if (! $student) {
            return null;
        }

        return [
            'id' => $student->id,
            'name' => $student->name,
            'admission_no' => $student->admission_no,
            'roll_no' => $student->roll_no,
            'class' => $student->class,
            'section' => $student->section,
            'guardian_name' => $student->guardian_name,
            'guardian_phone' => $student->guardian_phone,
        ];
    }

    /** Compact voucher row used by printing / posting lists. */
    public function voucherRow(FeeVoucher $v): array
    {
        return [
            'id' => $v->id,
            'voucher_no' => $v->voucher_no,
            'month' => $v->month,
            'month_label' => $this->monthLabel($v->month),
            'student' => $this->studentSummary($v->student),
            'fee_amount' => (int) $v->fee_amount,
            'discount' => (int) $v->discount,
            'late_fee' => (int) $v->late_fee,
            'total_due' => (int) $v->total_due,
            'paid_amount' => (int) $v->paid_amount,
            'remaining' => $v->remaining,
            'status' => $v->status,
            'lifecycle_status' => $v->lifecycle_status,
            'due_date' => $v->due_date?->format('Y-m-d'),
            'issue_date' => ($v->posted_at ?? $v->created_at)?->format('Y-m-d'),
            'posted_at' => $v->posted_at?->format('d M Y'),
            'cancel_reason' => $v->cancel_reason,
        ];
    }

    /** Full voucher detail for print / show / receipt pages. */
    public function voucherDetail(FeeVoucher $v): array
    {
        $items = $v->relationLoaded('items') ? $v->items : $v->items()->get();
        $itemRows = $items->map(fn ($i) => [
            'head_name' => $i->head_name,
            'fee_type' => $i->fee_type,
            'frequency' => $i->frequency,
            'amount' => (int) $i->amount,
        ])->values()->all();

        // Legacy vouchers without items: synthesise the single head.
        if ($itemRows === []) {
            $itemRows = [[
                'head_name' => 'Tuition Fee',
                'fee_type' => 'tuition',
                'frequency' => 'monthly',
                'amount' => (int) $v->fee_amount,
            ]];
        }

        return array_merge($this->voucherRow($v), ['items' => $itemRows]);
    }

    public function paymentRow(FeePayment $p): array
    {
        return [
            'id' => $p->id,
            'receipt_no' => $p->receipt_no,
            'fee_voucher_id' => $p->fee_voucher_id,
            'voucher_no' => $p->relationLoaded('voucher') ? $p->voucher?->voucher_no : null,
            'student' => $p->relationLoaded('student') ? $this->studentSummary($p->student) : null,
            'amount' => (int) $p->amount,
            'method' => $p->method,
            'paid_at' => $p->paid_at?->format('d M Y'),
            'paid_at_iso' => $p->paid_at?->format('Y-m-d'),
            'status' => $p->status ?? 'active',
            'cancel_reason' => $p->cancel_reason,
            'collected_by' => $p->relationLoaded('collectedBy') ? $p->collectedBy?->name : null,
        ];
    }

    public function structureRow(FeeStructure $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->display_name,
            'fee_type' => $s->fee_type,
            'class' => $s->class,
            'class_label' => $s->class === 'ALL' ? 'All Classes' : 'Class '.$s->class,
            'amount' => (int) $s->amount,
            'frequency' => $s->frequency ?? 'monthly',
            'description' => $s->description,
            'session' => $s->session,
            'is_active' => (bool) $s->is_active,
            'allocation_count' => (int) ($s->allocations_count ?? 0),
            'voucher_item_count' => (int) ($s->voucher_items_count ?? 0),
        ];
    }

    /** Structure option for allocation pickers. */
    public function structureOption(FeeStructure $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->display_name,
            'fee_type' => $s->fee_type,
            'class' => $s->class,
            'amount' => (int) $s->amount,
            'frequency' => $s->frequency ?? 'monthly',
        ];
    }
}
