<?php

namespace App\Libraries;

use Phar;
use PharData;
use RuntimeException;
use XMLWriter;

class ReportExport
{
    private const HEADERS = ['Project', 'Task', 'Status', 'Priority', 'Assignee', 'Due date'];

    public function xlsx(array $rows): string
    {
        $path = WRITEPATH . 'cache/ptms-' . bin2hex(random_bytes(16)) . '.zip';
        try {
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $archive['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>';
            $archive['_rels/.rels'] = $this->relationship('officeDocument', 'xl/workbook.xml');
            $archive['xl/_rels/workbook.xml.rels'] = $this->relationship('worksheet', 'worksheets/sheet1.xml');
            $archive['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="Tasks" sheetId="1" r:id="rId1"/></sheets></workbook>';
            $archive['xl/worksheets/sheet1.xml'] = $this->worksheet($rows);
            unset($archive);
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new RuntimeException('Unable to read the spreadsheet export.');
            }

            return $contents;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function pdf(array $rows): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $pages = [[]];
        $pageHeight = 0;
        foreach ($rows as [$project, $task, $status, $priority, $assignee, $due]) {
            $title = $this->wrapPdf($task, 74);
            $details = "{$project} | {$status} | {$priority} | " . ($assignee ?: 'Unassigned') . ' | ' . ($due ?: 'No due date');
            $context = $this->wrapPdf($details, 95);
            $height = (count($title) + count($context)) * 14 + 7;
            if ($pageHeight + $height > 690) {
                $pages[] = [];
                $pageHeight = 0;
            }
            $pages[array_key_last($pages)][] = [$title, $context];
            $pageHeight += $height;
        }
        $pageRefs = [];
        foreach ($pages as $index => $page) {
            $stream = $this->pdfText('PTMS Task Report', 42, 794, 22, true);
            $stream .= $this->pdfText('Page ' . ($index + 1) . ' of ' . count($pages) . '  |  ' . date('Y-m-d'), 42, 773, 10);
            $y = 740;
            foreach ($page as [$title, $context]) {
                foreach ($title as $line) {
                    $stream .= $this->pdfText($line, 42, $y, 11, true);
                    $y -= 14;
                }
                foreach ($context as $line) {
                    $stream .= $this->pdfText($line, 42, $y, 9);
                    $y -= 14;
                }
                $y -= 7;
            }
            if ($page === []) {
                $stream .= $this->pdfText('No tasks match the selected filters.', 42, $y, 11);
            }

            $streamId = count($objects) + 1;
            $pageId = $streamId + 1;
            $objects[$streamId] = '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}endstream";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
                . " /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$streamId} 0 R >>";
            $pageRefs[] = "{$pageId} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageRefs) . '] /Count ' . count($pages) . ' >>';
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function relationship(string $type, string $target): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'
            . $type . '" Target="' . $target . '"/></Relationships>';
    }

    private function worksheet(array $rows): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('cols');
        foreach ([30, 38, 17, 12, 25, 15] as $index => $width) {
            $column = (string) ($index + 1);
            $xml->startElement('col');
            $xml->writeAttribute('min', $column);
            $xml->writeAttribute('max', $column);
            $xml->writeAttribute('width', (string) $width);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();
        $xml->startElement('sheetData');
        foreach ([self::HEADERS, ...$rows] as $index => $row) {
            $rowNumber = $index + 1;
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNumber);
            foreach (array_values($row) as $column => $value) {
                $xml->startElement('c');
                $xml->writeAttribute('r', chr(65 + $column) . $rowNumber);
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '');
                $xml->endElement();
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function pdfText(string $text, int $x, int $y, int $size, bool $bold = false): string
    {
        $text = preg_replace('/[\x00-\x1f\x7f]/', ' ', $text) ?? '';
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $safeText = strtr($encoded === false ? '' : $encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $font = $bold ? 'F2' : 'F1';

        return "BT /{$font} {$size} Tf {$x} {$y} Td ({$safeText}) Tj ET\n";
    }

    private function wrapPdf(string $text, int $width): array
    {
        $remaining = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $lines = [];
        while (mb_strwidth($remaining) > $width) {
            $line = mb_strimwidth($remaining, 0, $width);
            $space = mb_strrpos($line, ' ');
            if ($space !== false && $space > intdiv(mb_strlen($line), 2)) {
                $line = mb_substr($line, 0, $space);
            }
            $remaining = ltrim(mb_substr($remaining, mb_strlen($line)));
            $lines[] = $line;
        }
        $lines[] = $remaining;

        return $lines;
    }
}
