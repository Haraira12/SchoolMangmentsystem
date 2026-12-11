<?php

namespace App\Services\Pdf;

/**
 * Minimal pure-PHP PDF 1.4 writer (A4, multi-page via newPage()).
 *
 * No external library exists in vendor and Composer is unavailable in
 * this environment, so Step 7 voucher/receipt PDFs are written by
 * hand: core Helvetica / Helvetica-Bold fonts (no embedding), text
 * lines, rules, filled rects/circles, and a correct xref table with
 * byte-exact offsets. Coordinates are top-left origin points, like a
 * normal layout grid; they are flipped to PDF bottom-left on output.
 */
class SimplePdf
{
    public const PAGE_W = 595.28; // A4
    public const PAGE_H = 841.89;

    /** Helvetica AFM widths (per 1000em) for ASCII 32–126. */
    private const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 222, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        222, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /** @var string[] Content stream per page (index 0 = first page). */
    private array $pages = [''];

    /** @var array<int, array{bytes: string, w: int, h: int, filter: string}> Embedded images (Step 9 logo/signature). */
    private array $images = [];

    private float $pageW;
    private float $pageH;

    /** A4 portrait by default; landscape for wide report tables. */
    public function __construct(bool $landscape = false)
    {
        $this->pageW = $landscape ? self::PAGE_H : self::PAGE_W;
        $this->pageH = $landscape ? self::PAGE_W : self::PAGE_H;
    }

    public function pageWidth(): float
    {
        return $this->pageW;
    }

    public function pageHeight(): float
    {
        return $this->pageH;
    }

    /** Start a new page; subsequent drawing lands on it. */
    public function newPage(): void
    {
        $this->pages[] = '';
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    private function append(string $chunk): void
    {
        $this->pages[count($this->pages) - 1] .= $chunk;
    }

    /** Width in points of $text at $size (Helvetica metrics). */
    public function textWidth(string $text, float $size): float
    {
        $units = 0;
        foreach (str_split($this->sanitize($text)) as $ch) {
            $code = ord($ch);
            $units += ($code >= 32 && $code <= 126) ? self::WIDTHS[$code - 32] : 556;
        }

        return $units * $size / 1000;
    }

    /**
     * Draw one text line. $x/$y = top-left of the text baseline box
     * (y is the baseline). $align: left|center|right around $x.
     * $color: [r,g,b] floats 0–1.
     */
    public function text(string $text, float $x, float $y, float $size = 10, bool $bold = false, array $color = [0.1, 0.1, 0.1], string $align = 'left'): void
    {
        $clean = $this->sanitize($text);
        if ($clean === '') {
            return;
        }
        if ($align === 'center') {
            $x -= $this->textWidth($clean, $size) / 2;
        } elseif ($align === 'right') {
            $x -= $this->textWidth($clean, $size);
        }
        $font = $bold ? '/F2' : '/F1';
        $this->append(sprintf(
            "BT %s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n",
            $font, $size, $color[0], $color[1], $color[2],
            $x, $this->pageH - $y, $this->escape($clean)
        ));
    }

    /** Horizontal rule from $x1 to $x2 at $y. */
    public function line(float $x1, float $y, float $x2, float $width = 0.7, array $color = [0.8, 0.8, 0.8]): void
    {
        $this->append(sprintf(
            "%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n",
            $color[0], $color[1], $color[2], $width,
            $x1, $this->pageH - $y, $x2, $this->pageH - $y
        ));
    }

    /** Vertical dashed rule (voucher copy cut line). */
    public function dashedVerticalLine(float $x, float $y1, float $y2, float $width = 0.7, array $color = [0.55, 0.58, 0.6]): void
    {
        $this->append(sprintf(
            "%.3F %.3F %.3F RG %.2F w [4 4] 0 d %.2F %.2F m %.2F %.2F l S [] 0 d\n",
            $color[0], $color[1], $color[2], $width,
            $x, $this->pageH - $y1, $x, $this->pageH - $y2
        ));
    }

    /** Filled rectangle, top-left ($x,$y), $w x $h. */
    public function rect(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->append(sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
            $color[0], $color[1], $color[2],
            $x, $this->pageH - $y - $h, $w, $h
        ));
    }

    /** Stroked rectangle outline. */
    public function rectOutline(float $x, float $y, float $w, float $h, float $width = 0.7, array $color = [0.8, 0.8, 0.8]): void
    {
        $this->append(sprintf(
            "%.3F %.3F %.3F RG %.2F w %.2F %.2F %.2F %.2F re S\n",
            $color[0], $color[1], $color[2], $width,
            $x, $this->pageH - $y - $h, $w, $h
        ));
    }

    /** Filled circle (logo disc) centred at ($cx,$cy). */
    public function circle(float $cx, float $cy, float $r, array $color): void
    {
        $k = 0.5522847498 * $r;
        $top = $this->pageH - $cy;
        $this->append(sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F m %.2F %.2F %.2F %.2F %.2F %.2F c "
            ."%.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F %.2F %.2F %.2F %.2F c "
            ."%.2F %.2F %.2F %.2F %.2F %.2F c f\n",
            $color[0], $color[1], $color[2],
            $cx + $r, $top,
            $cx + $r, $top + $k, $cx + $k, $top + $r, $cx, $top + $r,
            $cx - $k, $top + $r, $cx - $r, $top + $k, $cx - $r, $top,
            $cx - $r, $top - $k, $cx - $k, $top - $r, $cx, $top - $r,
            $cx + $k, $top - $r, $cx + $r, $top - $k, $cx + $r, $top
        ));
    }

    /**
     * Draw an image file (jpg/png) in the box ($x,$y,$w,$h), top-left
     * origin, aspect preserved inside the box.
     *
     * JPEGs are embedded raw (DCTDecode — no re-encode, so no GD JPEG
     * support needed). PNGs are decoded with GD, composited on white,
     * downscaled to <=400px and embedded as FlateDecode RGB. Anything
     * undecodable returns false and the caller falls back to the
     * initial disc.
     */
    public function image(string $path, float $x, float $y, float $w, float $h): bool
    {
        if (! is_file($path)) {
            return false;
        }
        $info = @getimagesize($path);
        if ($info === false) {
            return false;
        }
        [$sw, $sh, $type] = $info;

        if ($type === IMAGETYPE_JPEG) {
            $bytes = @file_get_contents($path);
            if ($bytes === false || $bytes === '') {
                return false;
            }
            $this->images[] = ['bytes' => $bytes, 'w' => $sw, 'h' => $sh, 'filter' => 'DCTDecode'];
        } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefromstring')) {
            $raw = @file_get_contents($path);
            $src = $raw === false ? false : @imagecreatefromstring($raw);
            if ($src === false) {
                return false;
            }
            $scale = min(1.0, 400 / max($sw, $sh));
            $dw = max(1, (int) round($sw * $scale));
            $dh = max(1, (int) round($sh * $scale));
            $canvas = imagecreatetruecolor($dw, $dh);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $dw, $dh, $white);
            imagecopyresampled($canvas, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
            $rows = '';
            for ($row = 0; $row < $dh; $row++) {
                $rows .= "\0";
                for ($col = 0; $col < $dw; $col++) {
                    $rgb = imagecolorat($canvas, $col, $row);
                    $rows .= chr(($rgb >> 16) & 255).chr(($rgb >> 8) & 255).chr($rgb & 255);
                }
            }
            imagedestroy($src);
            imagedestroy($canvas);
            $this->images[] = [
                'bytes' => gzcompress($rows, 6), 'w' => $dw, 'h' => $dh,
                'filter' => 'FlateDecode',
            ];
            $sw = $dw;
            $sh = $dh;
        } else {
            return false;
        }

        $name = '/Im'.count($this->images);
        $fit = min($w / $sw, $h / $sh);
        $drawW = $sw * $fit;
        $drawH = $sh * $fit;
        $dx = $x + ($w - $drawW) / 2;
        $dy = $y + ($h - $drawH) / 2;
        $this->append(sprintf(
            "q %.2F 0 0 %.2F %.2F %.2F cm %s Do Q\n",
            $drawW, $drawH, $dx, $this->pageH - $dy - $drawH, $name
        ));

        return true;
    }

    /** Assemble the final PDF binary (one Page object per page). */
    public function output(string $title = 'Document'): string
    {
        // Object layout: 1 Catalog, 2 Pages, 3/4 fonts, then per page a
        // Page object + Contents object, finally the Info object.
        $pageCount = count($this->pages);
        $infoNum = 5 + $pageCount * 2;
        $kids = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $kids[] = (5 + $i * 2).' 0 R';
        }

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pageCount.' >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $xobjects = '';
        foreach ($this->images as $i => $image) {
            $xobjects .= ' /Im'.($i + 1).' '.($infoNum + 1 + $i).' 0 R';
        }
        foreach ($this->pages as $i => $content) {
            $pageNum = 5 + $i * 2;
            $objects[$pageNum] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] '
                .'/Resources << /Font << /F1 3 0 R /F2 4 0 R >>'
                .($xobjects !== '' ? ' /XObject <<'.$xobjects.' >>' : '')
                .' >> /Contents %d 0 R >>',
                $this->pageW, $this->pageH, $pageNum + 1
            );
            $objects[$pageNum + 1] = '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
        }
        $objects[$infoNum] = '<< /Title ('.$this->escape($this->sanitize($title)).') /Producer (School Management System) >>';
        foreach ($this->images as $i => $image) {
            $objects[$infoNum + 1 + $i] = sprintf(
                '<< /Type /XObject /Subtype /Image /Width %d /Height %d '
                .'/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /%s /Length %d >>'
                ."\nstream\n%s\nendstream",
                $image['w'], $image['h'], $image['filter'], strlen($image['bytes']), $image['bytes']
            );
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num." 0 obj\n".$body."\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info {$infoNum} 0 R >>\n"
            ."startxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }

    /** Escape a string for a PDF literal string. */
    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /** Map common punctuation to ASCII and drop anything non-printable. */
    private function sanitize(string $text): string
    {
        $text = strtr($text, [
            '–' => '-', '—' => '-', '‘' => "'", '’' => "'",
            '“' => '"', '”' => '"', '•' => '-', '·' => '-',
            '×' => 'x', ' ' => ' ',
        ]);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        return preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }
}
