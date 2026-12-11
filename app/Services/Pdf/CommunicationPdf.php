<?php

namespace App\Services\Pdf;

use App\Models\Branch;
use App\Models\FeePayment;
use App\Models\FeeVoucher;
use App\Services\FeeService;

/**
 * Fee voucher / receipt PDFs for sharing with parents (device share
 * sheet, PDF attached). The voucher is one A4 landscape page with
 * School | Student | Bank copies side by side; the receipt keeps
 * its A4 portrait layout.
 *
 * Branding and bank details come from Print Settings through
 * FeeService::printSchoolBranch() — the exact same school/branch
 * data the Fees print pages use. Nothing about the school or bank
 * is hard-coded here.
 */
class CommunicationPdf
{
    private const MARGIN = 48.0;
    private const PRIMARY = [0.059, 0.463, 0.431];   // teal
    private const DARK = [0.075, 0.306, 0.282];
    private const INK = [0.12, 0.14, 0.15];
    private const MUTED = [0.42, 0.46, 0.48];
    private const LIGHT = [0.93, 0.97, 0.96];
    private const BORDER = [0.82, 0.87, 0.86];
    private const WHITE = [1, 1, 1];

    public function __construct(private FeeService $fees) {}

    /** Step 9 print settings for the current branch (camelCase prop). */
    private function printSettings(): array
    {
        return $this->fees->printSchoolBranch()['printSettings'];
    }

    /** Accent colour from Print Settings as PDF RGB. */
    private function accent(): array
    {
        return \App\Services\SettingsService::hexToRgb($this->printSettings()['accentColor'] ?? null);
    }

    /** Draw the print/school logo; false = caller draws initial disc. */
    private function drawLogo(SimplePdf $pdf, float $x, float $y, float $size, ?int $branchId = null): bool
    {
        $branch = $branchId ? Branch::find($branchId) : null;
        $path = app(\App\Services\SettingsService::class)->imagePath($branch, 'print-logo');

        return $path !== null && $pdf->image($path, $x, $y, $size, $size);
    }

    /**
     * Fee voucher PDF: ONE A4 landscape page, copies side by side
     * (School | Student | Bank) with dashed cut lines — the same
     * layout as the Fees voucher print page. Copy selection follows
     * Print Settings; bank name/account come from Print Settings too
     * (blank line when the school has not filled them in).
     */
    public function voucherPdf(FeeVoucher $voucher): string
    {
        $voucher->loadMissing(['student', 'items']);
        $detail = $this->fees->voucherDetail($voucher);
        // Branding/bank details always come from the voucher's own branch.
        $branding = $this->fees->printSchoolBranch(Branch::find($voucher->branch_id));
        $print = $branding['printSettings'];

        $labels = ['school' => 'School Copy', 'student' => 'Student Copy', 'bank' => 'Bank Copy'];
        $copies = array_values(array_filter(
            array_keys($labels),
            fn ($copy) => $print['copies'][$copy] ?? true,
        ));
        if ($copies === []) {
            $copies = ['school'];
        }

        $pdf = new SimplePdf(landscape: true);
        $margin = 28.0;
        $usable = $pdf->pageWidth() - ($margin * 2);
        $columnWidth = $usable / count($copies);

        foreach ($copies as $index => $copy) {
            $x = $margin + ($index * $columnWidth);
            if ($index > 0) {
                $pdf->dashedVerticalLine($x, 22, $pdf->pageHeight() - 22);
            }
            $this->drawVoucherCopy(
                $pdf, $x, $columnWidth, $labels[$copy],
                $voucher, $detail, $branding,
            );
        }

        return $pdf->output('Fee Voucher '.$voucher->voucher_no);
    }

    /** One voucher copy column inside the landscape sheet. */
    private function drawVoucherCopy(
        SimplePdf $pdf,
        float $columnX,
        float $columnWidth,
        string $copyLabel,
        FeeVoucher $voucher,
        array $detail,
        array $branding,
    ): void {
        $student = $voucher->student;
        $school = $branding['school'];
        $branch = $branding['branch'];
        $print = $branding['printSettings'];
        $accent = \App\Services\SettingsService::hexToRgb($print['accentColor'] ?? null);
        $left = $columnX + 14;
        $right = $columnX + $columnWidth - 14;
        $width = $right - $left;
        $center = $columnX + ($columnWidth / 2);

        if ($voucher->isCancelled()) {
            $pdf->text('CANCELLED', $center, 318, 30, true, [0.92, 0.72, 0.72], 'center');
        }

        // Account No. (Print Settings; blank line when not set).
        $pdf->text('Account No.', $left, 42, 9, true, self::INK);
        $account = trim((string) ($print['bankAccountNumber'] ?? ''));
        if ($account !== '') {
            $pdf->text($this->fitText($pdf, $account, 9.5, $width - 78, true), $right, 42, 9.5, true, self::INK, 'right');
        }
        $pdf->line($left + 72, 45, $right, 0.6, self::MUTED);

        // Copy label + white-label school identity.
        $pdf->text(strtoupper($copyLabel), $center, 63, 11, true, $accent, 'center');
        $name = (string) ($school['name'] ?? 'School Name');
        if (! $this->drawLogo($pdf, $left + 2, 72, 34, $branch['id'] ?? null)) {
            $pdf->circle($left + 19, 89, 17, $accent);
            $pdf->text(mb_strtoupper(mb_substr($name, 0, 1)), $left + 19, 95, 15, true, self::WHITE, 'center');
        }
        $pdf->text(
            $this->fitText($pdf, $name, 15, $width - 46, true),
            $left + 44, 91, 15, true, self::DARK,
        );
        $branchLine = implode('  |  ', array_filter([
            $branch['name'] ?? null,
            ($branch['session'] ?? $school['session'] ?? null)
                ? 'Session '.($branch['session'] ?? $school['session']) : null,
        ]));
        if ($branchLine !== '') {
            $pdf->text($this->fitText($pdf, $branchLine, 8.5, $width), $center, 120, 8.5, false, self::MUTED, 'center');
        }
        $address = trim((string) ($school['address'] ?? $branch['address'] ?? ''));
        if ($address !== '') {
            $pdf->text($this->fitText($pdf, $address, 8.5, $width), $center, 133, 8.5, false, self::MUTED, 'center');
        }
        $contact = implode('  |  ', array_filter([
            $school['phone'] ?? $branch['phone'] ?? null,
            $school['email'] ?? $branch['email'] ?? null,
        ]));
        if ($contact !== '') {
            $pdf->text($this->fitText($pdf, $contact, 8.5, $width), $center, 146, 8.5, false, self::MUTED, 'center');
        }
        if (! empty($print['headerText'])) {
            $pdf->text($this->fitText($pdf, (string) $print['headerText'], 8, $width), $center, 158, 8, false, self::MUTED, 'center');
        }
        $pdf->text('FEE VOUCHER', $center, 172, 10.5, true, $accent, 'center');

        // Voucher / student fields (show/hide toggles honoured).
        $class = $this->classSection($student);
        if (($print['showRollNo'] ?? true) && $student?->roll_no) {
            $class .= ' - Roll '.$student->roll_no;
        }
        $fields = [
            ['Issue Date', ($voucher->posted_at ?? $voucher->created_at)?->format('d M Y')],
        ];
        if ($print['showDueDate'] ?? true) {
            $fields[] = ['Due Date', $voucher->due_date?->format('d M Y')];
        }
        $fields[] = ['Fee Month', $detail['month_label']];
        if ($print['showAdmissionNo'] ?? true) {
            $fields[] = ['Admission No', $student?->admission_no];
        }
        $fields[] = ['Invoice No', $voucher->voucher_no];
        $fields[] = ['Name', $student?->name];
        $fields[] = ['Class', $class];
        if (($print['showGuardianPhone'] ?? true) && $student?->guardian_phone) {
            $fields[] = ['Guardian Phone', $student->guardian_phone];
        }

        $y = 188.0;
        $pdf->line($left, $y - 12, $right, 0.7, self::BORDER);
        foreach ($fields as [$label, $value]) {
            $pdf->text($label.':-', $left, $y, 8.5, false, self::MUTED);
            $pdf->text(
                $this->fitText($pdf, (string) ($value ?: '-'), 8.5, $width - 92, true),
                $right, $y, 8.5, true, self::INK, 'right',
            );
            $y += 14;
        }
        $pdf->line($left, $y - 7, $right, 0.7, self::BORDER);

        // Bank name (Print Settings; blank line when not set).
        $y += 6;
        $bank = trim((string) ($print['bankName'] ?? ''));
        $pdf->text('Bank:', $center - 58, $y, 8.5, false, self::MUTED);
        if ($bank !== '') {
            $pdf->text($this->fitText($pdf, $bank, 9.5, 112, true), $center - 28, $y, 9.5, true, self::INK);
        } else {
            $pdf->line($center - 28, $y + 3, $center + 84, 0.6, self::MUTED);
        }

        // Particulars table (Sr# | Particulars | Amount (Rs.)).
        $rows = [];
        foreach ($detail['items'] as $item) {
            $label = $item['head_name'];
            if (! empty($item['frequency'])) {
                $label .= ' ('.ucfirst((string) $item['frequency']).')';
            }
            $rows[] = [$label, (int) $item['amount']];
        }
        if ((int) $voucher->discount !== 0) {
            $rows[] = ['Discount', -(int) $voucher->discount];
        }
        if ((int) $voucher->late_fee !== 0) {
            $rows[] = ['Late Fee', (int) $voucher->late_fee];
        }

        $tableY = $y + 10;
        $pdf->rect($left, $tableY, $width, 19, $accent);
        $pdf->text('Sr#', $left + 5, $tableY + 13, 8.5, true, self::WHITE);
        $pdf->text('Particulars', $left + 34, $tableY + 13, 8.5, true, self::WHITE);
        $pdf->text('Amount (Rs.)', $right - 5, $tableY + 13, 8.5, true, self::WHITE, 'right');

        $rowSlots = max(8, count($rows));
        $rowHeight = min(15.0, 120 / $rowSlots);
        $rowY = $tableY + 19;
        for ($i = 0; $i < $rowSlots; $i++) {
            $baseline = $rowY + ($rowHeight * 0.72);
            $pdf->text((string) ($i + 1), $left + 5, $baseline, 8.5, false, self::MUTED);
            if (isset($rows[$i])) {
                $pdf->text(
                    $this->fitText($pdf, $rows[$i][0], 8.5, $width - 112),
                    $left + 34, $baseline, 8.5, false, self::INK,
                );
                $amount = $rows[$i][1];
                $pdf->text(
                    ($amount < 0 ? '-' : '').number_format(abs($amount)),
                    $right - 5, $baseline, 8.5, false, self::INK, 'right',
                );
            }
            $rowY += $rowHeight;
            $pdf->line($left, $rowY, $right, 0.45, self::BORDER);
        }

        // Totals.
        $y = $rowY + 15;
        $pdf->line($left, $y - 12, $right, 0.9, $accent);
        $pdf->text('Total Amount:-', $left, $y, 10.5, true, self::DARK);
        $pdf->text('Rs '.number_format((int) $voucher->total_due), $right, $y, 10.5, true, self::DARK, 'right');
        $pdf->line($left, $y + 6, $right, 0.9, $accent);
        $y += 20;
        if ((int) $voucher->paid_amount > 0) {
            $pdf->text('Paid', $left, $y, 8.5, false, self::MUTED);
            $pdf->text('Rs '.number_format((int) $voucher->paid_amount), $right, $y, 8.5, false, self::INK, 'right');
            $y += 13;
            $pdf->text('Remaining', $left, $y, 8.5, true, self::INK);
            $pdf->text('Rs '.number_format($voucher->remaining), $right, $y, 8.5, true, self::INK, 'right');
            $y += 13;
        }
        $status = ucfirst((string) $voucher->lifecycle_status);
        if ($voucher->status && $voucher->status !== $voucher->lifecycle_status) {
            $status .= ' / '.ucfirst((string) $voucher->status);
        }
        $pdf->text('Status', $left, $y, 8.5, false, self::MUTED);
        $pdf->text($status, $right, $y, 8.5, false, self::INK, 'right');
        if ($voucher->isCancelled() && $voucher->cancel_reason) {
            $y += 14;
            $pdf->text(
                $this->fitText($pdf, 'Cancelled - '.$voucher->cancel_reason, 8, $width),
                $left, $y, 8, false, [0.72, 0.11, 0.11],
            );
        }

        // Footer + signature / stamp.
        $signatureY = $pdf->pageHeight() - 48;
        $half = ($width - 18) / 2;
        $signatureBranch = ! empty($branch['id']) ? Branch::find($branch['id']) : null;
        $signature = app(\App\Services\SettingsService::class)->imagePath($signatureBranch, 'signature');
        if ($signature) {
            $pdf->image($signature, $left + $half + 18, $signatureY - 30, $half, 28);
        }
        $pdf->line($left, $signatureY, $left + $half, 0.7, self::MUTED);
        $pdf->line($left + $half + 18, $signatureY, $right, 0.7, self::MUTED);
        $pdf->text('Parent / Guardian Signature', $left + ($half / 2), $signatureY + 12, 7.5, false, self::MUTED, 'center');
        $pdf->text('School Office Signature & Stamp', $left + $half + 18 + ($half / 2), $signatureY + 12, 7.5, false, self::MUTED, 'center');
        if (! empty($print['footerText'])) {
            $pdf->text(
                $this->fitText($pdf, (string) $print['footerText'], 7.5, $width),
                $center, $pdf->pageHeight() - 18, 7.5, false, self::MUTED, 'center',
            );
        }
    }

    /** Truncate text with an ellipsis so it fits $maxWidth points. */
    private function fitText(SimplePdf $pdf, string $text, float $size, float $maxWidth, bool $bold = false): string
    {
        if ($pdf->textWidth($text, $size) <= $maxWidth) {
            return $text;
        }
        $suffix = '...';
        while ($text !== '' && $pdf->textWidth($text.$suffix, $size) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).$suffix;
    }

    public function receiptPdf(FeePayment $payment): string
    {
        $payment->loadMissing(['student', 'voucher']);
        $student = $payment->student;
        $voucher = $payment->voucher;

        $pdf = new SimplePdf;
        $y = $this->header($pdf, 'FEE RECEIPT', $payment->receipt_no);
        $left = self::MARGIN;
        $right = SimplePdf::PAGE_W - self::MARGIN;

        $print = $this->printSettings();
        $leftRows = [['Student Name', $student?->name], ['Class / Section', $this->classSection($student)]];
        if ($print['showRollNo']) {
            $leftRows[] = ['Roll No.', $student?->roll_no];
        }
        if ($print['showAdmissionNo']) {
            $leftRows[] = ['Admission No.', $student?->admission_no];
        }
        if ($print['showGuardianPhone']) {
            $leftRows[] = ['Guardian Phone', $student?->guardian_phone];
        }
        $y = $this->infoGrid($pdf, $y, $leftRows, [
            ['Receipt No.', $payment->receipt_no],
            ['Payment Date', $payment->paid_at?->format('d M Y')],
            ['Payment Method', ucfirst($payment->method)],
            ['Voucher No.', $voucher?->voucher_no],
            ['Fee Month', $voucher ? $this->fees->monthLabel($voucher->month) : null],
        ]);

        // Amount paid — the one number a receipt exists for.
        $y += 18;
        $pdf->rect($left, $y, $right - $left, 64, self::LIGHT);
        $pdf->rectOutline($left, $y, $right - $left, 64, 0.9, $this->accent());
        $pdf->text('AMOUNT PAID', $left + 16, $y + 24, 10, true, self::MUTED);
        $pdf->text('Rs '.number_format((int) $payment->amount), $left + 16, $y + 50, 22, true, self::DARK);
        $remaining = $voucher ? $voucher->remaining : 0;
        $pdf->text('REMAINING BALANCE', $right - 16, $y + 24, 10, true, self::MUTED, 'right');
        $pdf->text('Rs '.number_format($remaining), $right - 16, $y + 50, 22, true, self::INK, 'right');
        $y += 64;

        $y += 26;
        $pdf->text($remaining > 0
            ? 'Thank you. The remaining balance is payable against voucher '
                .($voucher?->voucher_no ?? '').'.'
            : 'Thank you. This voucher is now fully paid.',
            $left, $y, 9.5, false, self::MUTED);

        $this->signatures($pdf, ['Received By', 'Authorised Signature']);
        $this->footer($pdf);

        return $pdf->output('Fee Receipt '.$payment->receipt_no);
    }

    /** School header + title band. Returns the y below the band. */
    private function header(SimplePdf $pdf, string $title, string $reference): float
    {
        $branding = $this->fees->printSchoolBranch();
        $school = $branding['school'];
        $branch = $branding['branch'];
        $left = self::MARGIN;
        $right = SimplePdf::PAGE_W - self::MARGIN;

        $name = (string) ($school['name'] ?? 'School Name');
        if (! $this->drawLogo($pdf, $left, 44, 44)) {
            $pdf->circle($left + 22, 66, 22, $this->accent());
            $pdf->text(mb_strtoupper(mb_substr($name, 0, 1)), $left + 22, 74, 20, true, self::WHITE, 'center');
        }

        $textX = $left + 56;
        $pdf->text($name, $textX, 58, 19, true, self::DARK);
        $campusLine = array_filter([
            $branch['name'] ?? null,
            ($branch['session'] ?? $school['session'] ?? null)
                ? 'Session '.($branch['session'] ?? $school['session']) : null,
        ]);
        $pdf->text(implode('  |  ', $campusLine), $textX, 76, 10.5, false, self::MUTED);
        $contact = array_filter([$branch['address'] ?? null, $branch['phone'] ?? null, $branch['email'] ?? null]);
        if ($contact !== []) {
            $pdf->text(implode('  |  ', $contact), $textX, 91, 9.5, false, self::MUTED);
        }
        $headerText = $branding['printSettings']['headerText'] ?? null;
        if ($headerText) {
            $pdf->text($headerText, $textX, 103, 8.5, false, self::MUTED);
        }

        $pdf->line($left, 108, $right, 1.6, $this->accent());
        $pdf->rect($left, 118, $right - $left, 30, $this->accent());
        $pdf->text($title, $left + 12, 138, 14, true, self::WHITE);
        $pdf->text($reference, $right - 12, 138, 12, true, self::WHITE, 'right');

        return 166.0;
    }

    /** Two label/value columns. Returns y below the grid. */
    private function infoGrid(SimplePdf $pdf, float $y, array $leftRows, array $rightRows): float
    {
        $left = self::MARGIN;
        $mid = SimplePdf::PAGE_W / 2 + 12;
        $rows = max(count($leftRows), count($rightRows));

        for ($i = 0; $i < $rows; $i++) {
            $rowY = $y + $i * 21;
            foreach ([[$leftRows[$i] ?? null, $left], [$rightRows[$i] ?? null, $mid]] as [$row, $x]) {
                if (! $row) {
                    continue;
                }
                $pdf->text($row[0].':', $x, $rowY, 10, true, self::MUTED);
                $pdf->text((string) ($row[1] ?? '-'), $x + 105, $rowY, 10.5, false, self::INK);
            }
        }

        return $y + $rows * 21;
    }

    private function classSection($student): string
    {
        if (! $student?->class) {
            return '-';
        }

        return $student->section ? $student->class.' - '.$student->section : (string) $student->class;
    }

    private function signatures(SimplePdf $pdf, array $labels): void
    {
        $y = SimplePdf::PAGE_H - 130;
        $left = self::MARGIN;
        $right = SimplePdf::PAGE_W - self::MARGIN;
        $width = 170;
        $positions = count($labels) > 1 ? [$left, $right - $width] : [$right - $width];
        foreach ($labels as $i => $label) {
            $x = $positions[$i];
            if ($i === count($labels) - 1) {
                $signature = app(\App\Services\SettingsService::class)->imagePath(null, 'signature');
                if ($signature) {
                    $pdf->image($signature, $x + 20, $y - 48, $width - 40, 44);
                }
            }
            $pdf->line($x, $y, $x + $width, 0.8, self::MUTED);
            $pdf->text($label, $x + $width / 2, $y + 16, 9.5, false, self::MUTED, 'center');
        }
    }

    private function footer(SimplePdf $pdf): void
    {
        $left = self::MARGIN;
        $right = SimplePdf::PAGE_W - self::MARGIN;
        $y = SimplePdf::PAGE_H - 56;
        $pdf->line($left, $y - 12, $right, 0.7, self::BORDER);
        $pdf->text($this->printSettings()['footerText']
                ?: 'This is a computer-generated document and does not require a stamp.',
            SimplePdf::PAGE_W / 2, $y, 8.5, false, self::MUTED, 'center');
        $pdf->text('Generated on '.now()->format('d M Y, h:i A'),
            SimplePdf::PAGE_W / 2, $y + 14, 8.5, false, self::MUTED, 'center');
    }
}
