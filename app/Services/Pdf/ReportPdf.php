<?php

namespace App\Services\Pdf;

use App\Services\FeeService;

/**
 * Step 8 — report + student ledger PDFs.
 *
 * Branding comes from FeeService::printSchoolBranch() — the same
 * white-label school/branch data the Fees and Communication print
 * pages use (config school name, campus, session, address, phone,
 * email). Nothing about the school is hard-coded; the logo is the
 * school-name initial in a disc until General Settings provides one.
 * Tables paginate with a repeated header row on every page.
 */
class ReportPdf
{
    private const MARGIN = 40.0;
    private const PRIMARY = [0.059, 0.463, 0.431];   // teal
    private const DARK = [0.075, 0.306, 0.282];
    private const INK = [0.12, 0.14, 0.15];
    private const MUTED = [0.42, 0.46, 0.48];
    private const LIGHT = [0.93, 0.97, 0.96];
    private const BORDER = [0.82, 0.87, 0.86];
    private const WHITE = [1, 1, 1];
    /** Last usable y above the footer for this page size. */
    private function bottom(SimplePdf $pdf): float
    {
        return $pdf->pageHeight() - 56.0;
    }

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
    private function drawLogo(SimplePdf $pdf, float $x, float $y, float $size): bool
    {
        $path = app(\App\Services\SettingsService::class)->imagePath(null, 'print-logo');

        return $path !== null && $pdf->image($path, $x, $y, $size, $size);
    }

    /** PDF for one report export (all filtered rows). */
    public function reportPdf(array $report, string $generatedBy): string
    {
        $columns = $report['columns'];
        $rows = $report['rows'];
        // Wide tables (collection, defaulters, ...) go landscape so
        // receipt/voucher numbers and names are not truncated.
        $pdf = new SimplePdf(landscape: count($columns) >= 7);
        $widths = $this->columnWidths($pdf, $columns, $rows);

        $y = $this->header($pdf, strtoupper($report['title']), '');
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;

        $pdf->text($report['filters_line'], $left, $y, 9.5, false, self::MUTED);
        $y += 16;
        foreach ($this->wrap($this->summaryLine($report['summary']), 9.5, $right - $left) as $line) {
            $pdf->text($line, $left, $y, 9.5, true, self::DARK);
            $y += 14;
        }
        $y += 6;

        $fontSize = count($columns) >= 13 ? 7.0 : (count($columns) >= 11 ? 7.5 : 8.5);
        $page = 1;
        $y = $this->tableHeader($pdf, $columns, $widths, $y, $fontSize);
        foreach ($rows as $i => $row) {
            if ($y + 16 > $this->bottom($pdf)) {
                $this->footer($pdf, $generatedBy, $page);
                $pdf->newPage();
                $page++;
                $y = $this->continuationHeader($pdf, $report['title']);
                $y = $this->tableHeader($pdf, $columns, $widths, $y, $fontSize);
            }
            if ($i % 2 === 1) {
                $pdf->rect($left, $y, $right - $left, 16, self::LIGHT);
            }
            $x = $left;
            foreach ($columns as $key => $label) {
                $value = $row[$key] ?? null;
                $numeric = is_int($value) || is_float($value);
                $text = $this->formatValue($value);
                $text = $this->fit($pdf, $text, $fontSize, $widths[$key] - 8);
                if ($numeric) {
                    $pdf->text($text, $x + $widths[$key] - 4, $y + 11.5, $fontSize, false, self::INK, 'right');
                } else {
                    $pdf->text($text, $x + 4, $y + 11.5, $fontSize, false, self::INK);
                }
                $x += $widths[$key];
            }
            $y += 16;
        }
        if ($rows === []) {
            $pdf->text('No records found for the selected filters.', $left + 4, $y + 14, 9.5, false, self::MUTED);
        }
        $this->footer($pdf, $generatedBy, $page);

        return $pdf->output($report['title']);
    }

    /** PDF for one student's fee ledger. */
    public function ledgerPdf(array $detail, string $generatedBy): string
    {
        $student = $detail['student'];
        $summary = $detail['summary'];
        $pdf = new SimplePdf(landscape: true);
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;

        $y = $this->header($pdf, 'STUDENT FEE LEDGER', (string) ($student['admission_no'] ?? ''));

        $classSection = $student['class']
            ? $student['class'].($student['section'] ? ' - '.$student['section'] : '')
            : 'Unallocated';
        $info = [
            ['Student Name', $student['name']],
            ['Admission No.', $student['admission_no']],
            ['Class / Section', $classSection],
            ['Roll No.', $student['roll_no']],
            ['Guardian', $student['guardian_name']],
            ['Guardian Phone', $student['guardian_phone']],
            ['Admission Date', $student['admission_date']
                ? date('d M Y', strtotime($student['admission_date'])) : null],
            ['Status', ucfirst((string) $student['status'])],
        ];
        $mid = $pdf->pageWidth() / 2 + 8;
        for ($i = 0; $i < count($info); $i += 2) {
            foreach ([[$info[$i], $left], [$info[$i + 1] ?? null, $mid]] as [$row, $x]) {
                if (! $row) {
                    continue;
                }
                $pdf->text($row[0].':', $x, $y, 9.5, true, self::MUTED);
                $pdf->text((string) ($row[1] ?? '-'), $x + 92, $y, 9.5, false, self::INK);
            }
            $y += 17;
        }
        $y += 8;

        $columns = [
            'date' => 'Date', 'reference' => 'Reference',
            'description' => 'Description', 'debit' => 'Debit (Rs)',
            'credit' => 'Credit (Rs)', 'balance' => 'Balance (Rs)',
            'status' => 'Status',
        ];
        $widths = [
            'date' => 70, 'reference' => 130, 'description' => 290,
            'debit' => 72, 'credit' => 72, 'balance' => 78, 'status' => 60,
        ];
        // Scale to the exact printable width.
        $scale = ($right - $left) / array_sum($widths);
        foreach ($widths as $k => $w) {
            $widths[$k] = $w * $scale;
        }

        $page = 1;
        $y = $this->tableHeader($pdf, $columns, $widths, $y);
        foreach ($detail['entries'] as $i => $entry) {
            $subLines = [];
            if (! empty($entry['heads'])) {
                $heads = collect($entry['heads'])
                    ->map(fn ($h) => $h['name'].' '.number_format($h['amount']))
                    ->implode(' + ');
                if ($entry['discount'] > 0) {
                    $heads .= '  |  Discount -'.number_format($entry['discount']);
                }
                if ($entry['late_fee'] > 0) {
                    $heads .= '  |  Late Fee '.number_format($entry['late_fee']);
                }
                $subLines[] = $heads;
            }
            if ($entry['status'] === 'cancelled' && $entry['cancel_reason']) {
                $subLines[] = 'Cancel reason: '.$entry['cancel_reason'];
            }
            $descriptionLines = array_slice(
                $this->wrap((string) $entry['description'], 8.5, $widths['description'] - 8),
                0, 2
            );
            $rowHeight = 16 + count($subLines) * 11
                + max(0, count($descriptionLines) - 1) * 11;

            if ($y + $rowHeight > $this->bottom($pdf)) {
                $this->footer($pdf, $generatedBy, $page);
                $pdf->newPage();
                $page++;
                $y = $this->continuationHeader($pdf, 'Student Fee Ledger — '.$student['name']);
                $y = $this->tableHeader($pdf, $columns, $widths, $y);
            }
            if ($i % 2 === 1) {
                $pdf->rect($left, $y, $right - $left, $rowHeight, self::LIGHT);
            }
            $x = $left;
            foreach ($columns as $key => $label) {
                $value = $entry[$key] ?? null;
                if (in_array($key, ['debit', 'credit', 'balance'], true)) {
                    $text = $value ? number_format((int) $value) : '-';
                    if ($key === 'balance') {
                        $text = number_format((int) $value);
                    }
                    $pdf->text($text, $x + $widths[$key] - 4, $y + 11.5, 8.5,
                        $key === 'balance', self::INK, 'right');
                } elseif ($key === 'description') {
                    foreach ($descriptionLines as $lineIndex => $line) {
                        $pdf->text($line, $x + 4, $y + 11.5 + $lineIndex * 11, 8.5, false, self::INK);
                    }
                } else {
                    $text = $key === 'date'
                        ? date('d M Y', strtotime((string) $value))
                        : ucfirst((string) ($value ?? '-'));
                    if ($key === 'reference') {
                        $text = (string) ($value ?? '-');
                    }
                    $text = $this->fit($pdf, $text, 8.5, $widths[$key] - 8);
                    $pdf->text($text, $x + 4, $y + 11.5, 8.5, false, self::INK);
                }
                $x += $widths[$key];
            }
            $subY = $y + 23 + max(0, count($descriptionLines) - 1) * 11;
            foreach ($subLines as $line) {
                $line = $this->fit($pdf, $line, 7.5, $right - $left - 70);
                $pdf->text($line, $left + 66, $subY, 7.5, false, self::MUTED);
                $subY += 11;
            }
            $y += $rowHeight;
        }
        if ($detail['entries'] === []) {
            $pdf->text('No fee entries for this student yet.', $left + 4, $y + 14, 9.5, false, self::MUTED);
            $y += 20;
        }

        // Summary block (new page if it would collide with the footer).
        if ($y + 96 > $this->bottom($pdf)) {
            $this->footer($pdf, $generatedBy, $page);
            $pdf->newPage();
            $page++;
            $y = $this->continuationHeader($pdf, 'Student Fee Ledger — '.$student['name']);
        }
        $y += 14;
        $labelX = $right - 220;
        $rows = [
            ['Total Due (posted vouchers)', $summary['total_due'], false],
            ['Total Paid (active payments)', $summary['total_paid'], false],
            ['Remaining Balance', $summary['remaining'], true],
        ];
        foreach ($rows as [$label, $amount, $bold]) {
            if ($bold) {
                $pdf->line($labelX, $y - 9, $right, 0.7, self::BORDER);
            }
            $pdf->text($label, $labelX, $y + 4, 10, $bold, $bold ? self::DARK : self::INK);
            $pdf->text('Rs '.number_format((int) $amount), $right, $y + 4, 10, $bold,
                $bold ? self::DARK : self::INK, 'right');
            $y += 19;
        }
        $y += 6;
        $pdf->text('Posted vouchers: '.$summary['vouchers_count']
            .'  |  Active payments: '.$summary['payments_count']
            .'  |  Draft/cancelled entries are shown for the record and do not affect the balance.',
            $left, $y, 8.5, false, self::MUTED);
        $this->footer($pdf, $generatedBy, $page);

        return $pdf->output('Student Fee Ledger '.$student['name']);
    }

    // ---- Layout helpers ----

    /** School header + title band. Returns the y below the band. */
    private function header(SimplePdf $pdf, string $title, string $reference): float
    {
        $branding = $this->fees->printSchoolBranch();
        $school = $branding['school'];
        $branch = $branding['branch'];
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;

        $name = (string) ($school['name'] ?? 'School Name');
        if (! $this->drawLogo($pdf, $left, 40, 44)) {
            $pdf->circle($left + 22, 62, 22, $this->accent());
            $pdf->text(mb_strtoupper(mb_substr($name, 0, 1)), $left + 22, 70, 20, true, self::WHITE, 'center');
        }

        $textX = $left + 56;
        $pdf->text($name, $textX, 54, 19, true, self::DARK);
        $campusLine = array_filter([
            $branch['name'] ?? null,
            ($branch['session'] ?? $school['session'] ?? null)
                ? 'Session '.($branch['session'] ?? $school['session']) : null,
        ]);
        $pdf->text(implode('  |  ', $campusLine), $textX, 72, 10.5, false, self::MUTED);
        $contact = array_filter([$branch['address'] ?? null, $branch['phone'] ?? null, $branch['email'] ?? null]);
        if ($contact !== []) {
            $pdf->text(implode('  |  ', $contact), $textX, 87, 9.5, false, self::MUTED);
        }
        $headerText = $branding['printSettings']['headerText'] ?? null;
        if ($headerText) {
            $pdf->text($headerText, $textX, 98, 8.5, false, self::MUTED);
        }

        $pdf->line($left, 102, $right, 1.6, $this->accent());
        $pdf->rect($left, 112, $right - $left, 30, $this->accent());
        $pdf->text($this->fit($pdf, $title, 13, $right - $left - 130), $left + 12, 132, 13, true, self::WHITE);
        if ($reference !== '') {
            $pdf->text($reference, $right - 12, 132, 11, true, self::WHITE, 'right');
        }

        return 158.0;
    }

    private function continuationHeader(SimplePdf $pdf, string $title): float
    {
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;
        $school = $this->fees->printSchoolBranch()['school'];
        $pdf->text((string) ($school['name'] ?? 'School Name'), $left, 48, 12, true, self::DARK);
        $pdf->text($title.' (continued)', $right, 48, 10, false, self::MUTED, 'right');
        $pdf->line($left, 56, $right, 1.2, $this->accent());

        return 66.0;
    }

    /** Teal table header row. Returns y below it. */
    private function tableHeader(SimplePdf $pdf, array $columns, array $widths, float $y, float $fontSize = 8.5): float
    {
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;
        $pdf->rect($left, $y, $right - $left, 20, $this->accent());
        $x = $left;
        foreach ($columns as $key => $label) {
            $text = $this->fit($pdf, $label, $fontSize, $widths[$key] - 8);
            $pdf->text($text, $x + 4, $y + 13.5, $fontSize, true, self::WHITE);
            $x += $widths[$key];
        }

        return $y + 20;
    }

    private function footer(SimplePdf $pdf, string $generatedBy, int $page): void
    {
        $left = self::MARGIN;
        $right = $pdf->pageWidth() - self::MARGIN;
        $y = $pdf->pageHeight() - 40;
        $pdf->line($left, $y - 12, $right, 0.7, self::BORDER);
        $pdf->text('Generated by '.$generatedBy.' on '.now()->format('d M Y, h:i A'),
            $left, $y, 8.5, false, self::MUTED);
        $pdf->text('Page '.$page, $right, $y, 8.5, false, self::MUTED, 'right');
        $footerText = $this->printSettings()['footerText'] ?? null;
        if ($footerText) {
            $pdf->text($footerText, $pdf->pageWidth() / 2, $y + 14, 8.5, false, self::MUTED, 'center');
        }
    }

    private function summaryLine(array $summary): string
    {
        return collect($summary)->map(function ($card) {
            $value = is_int($card['value'])
                ? number_format($card['value'])
                : (string) $card['value'];

            return $card['label'].': '.$value;
        })->implode('   |   ');
    }

    /** Proportional column widths from header/content lengths. */
    private function columnWidths(SimplePdf $pdf, array $columns, array $rows): array
    {
        $available = $pdf->pageWidth() - self::MARGIN * 2;
        $weights = [];
        foreach ($columns as $key => $label) {
            $max = mb_strlen($label);
            foreach (array_slice($rows, 0, 200) as $row) {
                $max = max($max, mb_strlen($this->formatValue($row[$key] ?? null)));
            }
            $weights[$key] = max(4, min(34, $max));
        }
        $total = array_sum($weights);
        $widths = [];
        foreach ($weights as $key => $weight) {
            $widths[$key] = $available * $weight / $total;
        }

        return $widths;
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }
        if (is_int($value)) {
            return number_format($value);
        }
        if (is_float($value)) {
            return number_format($value, 1);
        }

        return (string) $value;
    }

    /** Truncate text so it fits $maxWidth points at $size. */
    private function fit(SimplePdf $pdf, string $text, float $size, float $maxWidth): string
    {
        if ($pdf->textWidth($text, $size) <= $maxWidth) {
            return $text;
        }
        while ($text !== '' && $pdf->textWidth($text.'..', $size) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return $text.'..';
    }

    /** Greedy word wrap to $maxWidth points at $size. */
    private function wrap(string $text, float $size, float $maxWidth): array
    {
        $pdf = new SimplePdf;
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($pdf->textWidth($candidate, $size) > $maxWidth && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines === [] ? [''] : $lines;
    }
}
