<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Step 7 — renders {placeholder} tokens in message templates.
 *
 * Supported: {student_name} {guardian_name} {class} {section}
 * {voucher_no} {amount} {due_date} {receipt_no} {remaining}
 * {school_name} {month}.
 *
 * Amount placeholders (amount / remaining) given as numbers are
 * formatted "Rs 3,500"; due_date given as Y-m-d / Carbon is formatted
 * "10 Dec 2026". Unknown placeholders are blanked consistently so a
 * typo in a template never reaches a parent as raw {token} text.
 */
class TemplateRenderer
{
    public const PLACEHOLDERS = [
        'student_name', 'guardian_name', 'class', 'section',
        'voucher_no', 'amount', 'due_date', 'receipt_no',
        'remaining', 'school_name', 'month',
    ];

    /** Placeholder list with braces, for the Templates page UI. */
    public static function placeholderTokens(): array
    {
        return array_map(fn ($p) => '{'.$p.'}', self::PLACEHOLDERS);
    }

    public function render(string $body, array $data): string
    {
        $values = [];
        foreach (self::PLACEHOLDERS as $key) {
            $values[$key] = $this->format($key, $data[$key] ?? null);
        }

        $rendered = preg_replace_callback(
            '/\{([a-z_]+)\}/',
            fn ($m) => $values[$m[1]] ?? '',
            $body
        );

        // Collapse the double spaces a blanked placeholder can leave,
        // without touching line breaks the author intended.
        $rendered = preg_replace('/[ \t]{2,}/', ' ', $rendered);
        $rendered = preg_replace('/[ \t]+\n/', "\n", $rendered);

        return trim($rendered);
    }

    private function format(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (in_array($key, ['amount', 'remaining'], true)) {
            if (is_numeric($value)) {
                return 'Rs '.number_format((int) $value);
            }

            return (string) $value; // already formatted by the caller
        }

        if ($key === 'due_date') {
            if ($value instanceof \DateTimeInterface) {
                return Carbon::instance(\DateTime::createFromInterface($value))->format('d M Y');
            }
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
                return Carbon::parse($value)->format('d M Y');
            }
        }

        return (string) $value;
    }
}
