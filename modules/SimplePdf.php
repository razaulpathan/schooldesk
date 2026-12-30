<?php
declare(strict_types=1);

/**
 * SimplePdf - Zero-dependency pure PHP 8+ PDF 1.4 document generator.
 * Produces real downloadable PDFs (A4 Portrait / Landscape) on any shared PHP hosting.
 */
class SimplePdf
{
    private float $width;
    private float $height;
    private float $margin = 36.0;
    private float $y;
    private array $pages = [];
    private int $currentPage = -1;
    private string $docTitle = 'SchoolDesk Document';

    public function __construct(string $orientation = 'P', string $title = 'SchoolDesk Document')
    {
        if (strtoupper($orientation) === 'L') {
            $this->width = 841.89;
            $this->height = 595.28;
        } else {
            $this->width = 595.28;
            $this->height = 841.89;
        }
        $this->docTitle = $title;
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->height - $this->margin;
    }

    private function esc(string $text): string
    {
        $ascii = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($ascii === false) {
            $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    private function append(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->y - $needed < $this->margin + 24) {
            $this->addPage();
        }
    }

    public function drawHeader(string $schoolName, string $subtitle, string $docTitle, string $metaRight = ''): void
    {
        $boxH = 66.0;
        $x = $this->margin;
        $w = $this->width - ($this->margin * 2);
        $topY = $this->y;

        // Dark navy header bar
        $this->append(sprintf("0.067 0.094 0.153 rg %.2F %.2F %.2F %.2F re f", $x, $topY - $boxH, $w, $boxH));
        // Indigo accent bar on left
        $this->append(sprintf("0.388 0.357 1.000 rg %.2F %.2F 5 %.2F re f", $x, $topY - $boxH, $boxH));

        // School Name
        $this->append("1 1 1 rg");
        $this->append(sprintf("BT /F2 14 Tf %.2F %.2F Td (%s) Tj ET", $x + 14, $topY - 24, $this->esc($schoolName)));
        $this->append("0.78 0.83 0.90 rg");
        $this->append(sprintf("BT /F1 8.5 Tf %.2F %.2F Td (%s) Tj ET", $x + 14, $topY - 40, $this->esc(substr($subtitle, 0, 88))));
        $this->append(sprintf("BT /F2 10 Tf %.2F %.2F Td (%s) Tj ET", $x + 14, $topY - 56, $this->esc($docTitle)));

        if ($metaRight !== '') {
            $mw = $this->textWidth($metaRight, 8.5, true);
            $this->append("1 1 1 rg");
            $this->append(sprintf("BT /F2 8.5 Tf %.2F %.2F Td (%s) Tj ET", $x + $w - $mw - 12, $topY - 24, $this->esc($metaRight)));
        }

        $this->y = $topY - $boxH - 18;
    }

    public function addSectionTitle(string $title): void
    {
        $this->ensureSpace(26);
        $x = $this->margin;
        $w = $this->width - ($this->margin * 2);
        $this->append("0.388 0.357 1.000 rg");
        $this->append(sprintf("BT /F2 10.5 Tf %.2F %.2F Td (%s) Tj ET", $x, $this->y, $this->esc($title)));
        $this->append(sprintf("0.88 0.90 0.94 RG 0.8 w %.2F %.2F m %.2F %.2F l S", $x, $this->y - 5, $x + $w, $this->y - 5));
        $this->y -= 18;
    }

    public function addKeyValues(array $pairs, int $cols = 2): void
    {
        $x = $this->margin;
        $w = $this->width - ($this->margin * 2);
        $colW = $w / max(1, $cols);
        $rows = array_chunk($pairs, $cols, true);
        foreach ($rows as $chunk) {
            $this->ensureSpace(20);
            $colIdx = 0;
            foreach ($chunk as $label => $val) {
                $cx = $x + ($colIdx * $colW);
                $this->append("0.39 0.45 0.55 rg");
                $this->append(sprintf("BT /F1 8.5 Tf %.2F %.2F Td (%s:) Tj ET", $cx, $this->y, $this->esc((string)$label)));
                $this->append("0.12 0.16 0.23 rg");
                $this->append(sprintf("BT /F2 9 Tf %.2F %.2F Td (%s) Tj ET", $cx + 95, $this->y, $this->esc(substr((string)$val, 0, 48))));
                $colIdx++;
            }
            $this->y -= 16;
        }
        $this->y -= 6;
    }

    public function addParagraph(string $text, float $fontSize = 9.5, bool $bold = false): void
    {
        $w = $this->width - ($this->margin * 2);
        $maxChars = max(40, (int)floor($w / ($fontSize * 0.52)));
        $lines = explode("\n", wordwrap($text, $maxChars, "\n", true));
        $font = $bold ? '/F2' : '/F1';
        $this->append("0.12 0.16 0.23 rg");
        foreach ($lines as $line) {
            $this->ensureSpace(15);
            $this->append(sprintf("BT %s %.2F Tf %.2F %.2F Td (%s) Tj ET", $font, $fontSize, $this->margin, $this->y, $this->esc($line)));
            $this->y -= ($fontSize + 4.5);
        }
        $this->y -= 4;
    }

    public function addTable(array $headers, array $rows, array $colWidths = [], array $alignments = []): void
    {
        $x = $this->margin;
        $totalW = $this->width - ($this->margin * 2);
        $numCols = count($headers);
        if (empty($colWidths)) {
            $colWidths = array_fill(0, $numCols, $totalW / max(1, $numCols));
        } else {
            $sum = array_sum($colWidths);
            if ($sum > 0) {
                $colWidths = array_map(fn($cw) => ($cw / $sum) * $totalW, $colWidths);
            }
        }

        $drawTableHead = function () use ($headers, $colWidths, $alignments, $x, $totalW): void {
            $this->ensureSpace(24);
            $rowH = 20.0;
            $this->append(sprintf("0.945 0.961 0.976 rg %.2F %.2F %.2F %.2F re f", $x, $this->y - $rowH + 5, $totalW, $rowH));
            $this->append(sprintf("0.82 0.85 0.90 RG 0.6 w %.2F %.2F %.2F %.2F re S", $x, $this->y - $rowH + 5, $totalW, $rowH));
            $cx = $x;
            $this->append("0.12 0.16 0.23 rg");
            foreach ($headers as $idx => $h) {
                $cw = $colWidths[$idx];
                $txt = $this->fitText((string)$h, $cw - 8, 8.5, true);
                $align = $alignments[$idx] ?? 'L';
                $tx = $this->alignedX($cx, $cw, $txt, 8.5, true, $align);
                $this->append(sprintf("BT /F2 8.5 Tf %.2F %.2F Td (%s) Tj ET", $tx, $this->y - 9, $this->esc($txt)));
                $cx += $cw;
            }
            $this->y -= $rowH;
        };

        $drawTableHead();
        $rowH = 18.0;
        foreach ($rows as $rIdx => $row) {
            if ($this->y - $rowH < $this->margin + 24) {
                $this->addPage();
                $drawTableHead();
            }
            if ($rIdx % 2 === 1) {
                $this->append(sprintf("0.976 0.980 0.992 rg %.2F %.2F %.2F %.2F re f", $x, $this->y - $rowH + 5, $totalW, $rowH));
            }
            $this->append(sprintf("0.89 0.91 0.95 RG 0.4 w %.2F %.2F m %.2F %.2F l S", $x, $this->y - $rowH + 5, $x + $totalW, $this->y - $rowH + 5));
            $cx = $x;
            $this->append("0.12 0.16 0.23 rg");
            $vals = array_values($row);
            for ($idx = 0; $idx < $numCols; $idx++) {
                $cw = $colWidths[$idx];
                $raw = (string)($vals[$idx] ?? '');
                $txt = $this->fitText($raw, $cw - 8, 8.2, false);
                $align = $alignments[$idx] ?? 'L';
                $tx = $this->alignedX($cx, $cw, $txt, 8.2, false, $align);
                $this->append(sprintf("BT /F1 8.2 Tf %.2F %.2F Td (%s) Tj ET", $tx, $this->y - 8, $this->esc($txt)));
                $cx += $cw;
            }
            $this->y -= $rowH;
        }
        $this->y -= 10;
    }

    public function addSignatureBox(string $leftNote, string $rightLabel): void
    {
        $this->ensureSpace(55);
        $this->y -= 14;
        $x = $this->margin;
        $w = $this->width - ($this->margin * 2);
        $this->append("0.39 0.45 0.55 rg");
        $this->append(sprintf("BT /F1 8 Tf %.2F %.2F Td (%s) Tj ET", $x, $this->y, $this->esc(substr($leftNote, 0, 72))));
        $sigX1 = $x + $w - 170;
        $sigX2 = $x + $w;
        $this->append(sprintf("0.39 0.45 0.55 RG 0.7 w %.2F %.2F m %.2F %.2F l S", $sigX1, $this->y + 12, $sigX2, $this->y + 12));
        $this->append("0.12 0.16 0.23 rg");
        $this->append(sprintf("BT /F2 8.5 Tf %.2F %.2F Td (%s) Tj ET", $sigX1 + 6, $this->y, $this->esc($rightLabel)));
        $this->y -= 24;
    }

    private function textWidth(string $text, float $size, bool $bold): float
    {
        $factor = $bold ? 0.55 : 0.49;
        return strlen($text) * $size * $factor;
    }

    private function fitText(string $text, float $maxW, float $size, bool $bold): string
    {
        if ($this->textWidth($text, $size, $bold) <= $maxW) {
            return $text;
        }
        $maxChars = max(3, (int)floor($maxW / ($size * ($bold ? 0.56 : 0.50))) - 2);
        return substr($text, 0, $maxChars) . '..';
    }

    private function alignedX(float $cellX, float $cellW, string $txt, float $size, bool $bold, string $align): float
    {
        $tw = $this->textWidth($txt, $size, $bold);
        if ($align === 'R') {
            return max($cellX + 4, $cellX + $cellW - $tw - 5);
        }
        if ($align === 'C') {
            return max($cellX + 4, $cellX + (($cellW - $tw) / 2));
        }
        return $cellX + 4;
    }

    public function output(string $filename = 'document.pdf'): never
    {
        $objects = [];
        $addObj = function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $addObj('');
        $pagesId = $addObj('');
        $font1Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $font2Id = $addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $pageIds = [];
        $totalPages = count($this->pages);
        foreach ($this->pages as $idx => $content) {
            $footer = sprintf(
                "0.55 0.60 0.68 rg BT /F1 7.5 Tf %.2F 18 Td (SchoolDesk Management System | Generated %s) Tj ET\n" .
                "BT /F1 7.5 Tf %.2F 18 Td (Page %d of %d) Tj ET\n",
                $this->margin,
                date('Y-m-d H:i'),
                $this->width - $this->margin - 52,
                $idx + 1,
                $totalPages
            );
            $streamData = $content . $footer;
            $compressed = function_exists('gzcompress') ? gzcompress($streamData) : false;
            if ($compressed !== false) {
                $contentObjId = $addObj("<< /Filter /FlateDecode /Length " . strlen($compressed) . " >>\nstream\n" . $compressed . "\nendstream");
            } else {
                $contentObjId = $addObj("<< /Length " . strlen($streamData) . " >>\nstream\n" . $streamData . "\nendstream");
            }
            $pageId = $addObj(sprintf(
                "<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>",
                $pagesId,
                $this->width,
                $this->height,
                $font1Id,
                $font2Id,
                $contentObjId
            ));
            $pageIds[] = $pageId;
        }

        $kids = implode(' ', array_map(fn($id) => $id . ' 0 R', $pageIds));
        $objects[$pagesId - 1] = sprintf("<< /Type /Pages /Kids [%s] /Count %d >>", $kids, count($pageIds));
        $objects[$catalogId - 1] = sprintf("<< /Type /Catalog /Pages %d 0 R >>", $pagesId);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $num => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($num + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        $cleanName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $cleanName . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $pdf;
        exit;
    }
}
