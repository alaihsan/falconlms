<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Generates CSV and OpenXML (.xlsx) spreadsheets without external packages,
 * so exports work offline on any school server with PHP's zip extension.
 */
final class SpreadsheetWriter
{
    /**
     * Build a UTF-8 CSV (with BOM so Excel on Windows detects Indonesian text cleanly).
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function toCsv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw new RuntimeException('Could not open temporary stream for CSV export.');
        }

        // UTF-8 BOM for Excel compatibility.
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array_map([self::class, 'safeCsvCell'], $headers), ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map([self::class, 'safeCsvCell'], $row), ',', '"', '');
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return $content === false ? '' : $content;
    }

    /**
     * Build a valid OpenXML .xlsx workbook with styled headers, numeric score
     * cells and automatic column widths.
     *
     * @param  list<list<string|int|float|null>>  $metaRows  Title/info rows placed above the table.
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string|int|float|null>|null  $summaryRow  Optional summary row (e.g. class average).
     */
    public static function toXlsx(
        string $sheetTitle,
        array $metaRows,
        array $headers,
        array $rows,
        ?array $summaryRow = null,
    ): string {
        $tmpPath = tempnam(sys_get_temp_dir(), 'falcon_xlsx_');

        if ($tmpPath === false) {
            throw new RuntimeException('Could not create temporary file for XLSX export.');
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not initialize XLSX archive.');
            }

            $safeTitle = self::sanitizeSheetName($sheetTitle);

            $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml($safeTitle));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
            $zip->addFromString('xl/styles.xml', self::stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', self::worksheetXml($metaRows, $headers, $rows, $summaryRow));

            $zip->close();

            $binary = file_get_contents($tmpPath);

            return $binary === false ? '' : $binary;
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * Neutralize spreadsheet formula injection in CSV string cells.
     */
    private static function safeCsvCell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private static function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\/:*?\[\]]/', ' ', $name) ?? 'Nilai';
        $clean = trim(mb_substr($clean, 0, 31));

        return $clean !== '' ? $clean : 'Nilai';
    }

    private static function xmlEscape(string $value): string
    {
        // Strip XML 1.0 illegal control characters.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index;

        while ($n >= 0) {
            $letter = chr(($n % 26) + 65).$letter;
            $n = intdiv($n, 26) - 1;
        }

        return $letter;
    }

    /**
     * @param  list<list<string|int|float|null>>  $metaRows
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string|int|float|null>|null  $summaryRow
     */
    private static function worksheetXml(array $metaRows, array $headers, array $rows, ?array $summaryRow): string
    {
        // Calculate auto-fit column widths across headers, data and summary.
        $widths = [];

        foreach ($headers as $colIdx => $header) {
            $widths[$colIdx] = max(10, min(36, mb_strlen($header) + 4));
        }

        $allDataRows = $summaryRow !== null ? [$summaryRow, ...$rows] : $rows;

        foreach ($allDataRows as $row) {
            foreach ($row as $colIdx => $cell) {
                $len = mb_strlen((string) ($cell ?? '')) + 3;
                $widths[$colIdx] = max($widths[$colIdx] ?? 10, min(36, $len));
            }
        }

        $colsXml = '<cols>';
        foreach ($widths as $colIdx => $width) {
            $colNum = $colIdx + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $rowNum = 1;
        $sheetData = '<sheetData>';

        foreach ($metaRows as $metaRow) {
            $sheetData .= self::buildRowXml($rowNum++, $metaRow, 1, 1);
        }

        if ($metaRows !== []) {
            $rowNum++; // Blank spacer row.
        }

        // Table header row (style 2: bold + shaded + bordered).
        $sheetData .= self::buildRowXml($rowNum++, $headers, 2, 2);

        // Optional class average summary row (style 5: bold + tinted + bordered).
        if ($summaryRow !== null) {
            $sheetData .= self::buildRowXml($rowNum++, $summaryRow, 5, 5);
        }

        // Data rows (style 3 for text, style 4 for numbers).
        foreach ($rows as $row) {
            $sheetData .= self::buildRowXml($rowNum++, $row, 3, 4);
        }

        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    /**
     * @param  list<string|int|float|null>  $values
     */
    private static function buildRowXml(int $rowNum, array $values, int $textStyle, int $numStyle): string
    {
        $xml = '<row r="'.$rowNum.'">';

        foreach ($values as $colIdx => $value) {
            $ref = self::columnLetter($colIdx).$rowNum;

            if ($value === null || $value === '') {
                $xml .= '<c r="'.$ref.'" s="'.$textStyle.'"/>';
            } elseif (is_int($value) || is_float($value)) {
                $xml .= '<c r="'.$ref.'" s="'.$numStyle.'" t="n"><v>'.$value.'</v></c>';
            } else {
                $safe = self::xmlEscape($value);
                $xml .= '<c r="'.$ref.'" s="'.$textStyle.'" t="inlineStr"><is><t xml:space="preserve">'.$safe.'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private static function workbookXml(string $sheetTitle): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::xmlEscape($sheetTitle).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="0.##"/></numFmts>'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .'<xf numFmtId="164" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
