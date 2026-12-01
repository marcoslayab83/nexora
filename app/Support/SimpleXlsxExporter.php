<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lightweight pure-PHP OOXML (.xlsx) workbook builder with zero external zip extension dependency.
 */
class SimpleXlsxExporter
{
    /**
     * Generate binary .xlsx content from a list of worksheets.
     *
     * Each sheet entry:
     *   [
     *     'title' => string,
     *     'rows' => array<int, array<int, mixed>>,
     *     'styled_rows' => array<int, int>, // 1-based row index => styleId (1=title, 2=header, 3=highlight)
     *   ]
     *
     * @param  array<int, array<string, mixed>>  $sheets
     */
    public static function build(array $sheets): string
    {
        if ($sheets === []) {
            $sheets = [['title' => 'Reporte', 'rows' => [['Sin datos']], 'styled_rows' => []]];
        }

        $sheetFiles = [];
        $workbookSheetsXml = '';
        $workbookRelsXml = '';
        $contentTypesXml = '';

        foreach ($sheets as $idx => $sheet) {
            $sheetNumber = $idx + 1;
            $sheetName = self::sanitizeSheetName((string) ($sheet['title'] ?? "Hoja{$sheetNumber}"), $sheetNumber);
            $rows = $sheet['rows'] ?? [];
            $styledRows = $sheet['styled_rows'] ?? [];

            $sheetPath = "xl/worksheets/sheet{$sheetNumber}.xml";
            $sheetFiles[$sheetPath] = self::buildWorksheetXml($rows, $styledRows);

            $escapedName = self::xmlEscape($sheetName);
            $workbookSheetsXml .= "<sheet name=\"{$escapedName}\" sheetId=\"{$sheetNumber}\" r:id=\"rId{$sheetNumber}\"/>";
            $workbookRelsXml .= "<Relationship Id=\"rId{$sheetNumber}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$sheetNumber}.xml\"/>";
            $contentTypesXml .= "<Override PartName=\"/{$sheetPath}\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        $styleRelId = count($sheets) + 1;

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-officedocument.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .$contentTypesXml
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .$workbookRelsXml
                ."<Relationship Id=\"rId{$styleRelId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                ."<sheets>{$workbookSheetsXml}</sheets>"
                .'</workbook>',
            'xl/styles.xml' => self::buildStylesXml(),
        ] + $sheetFiles;

        return self::packZip($files);
    }

    /**
     * Stream an .xlsx workbook download response.
     *
     * @param  array<int, array<string, mixed>>  $sheets
     */
    public static function download(string $filename, array $sheets): StreamedResponse
    {
        $binary = self::build($sheets);

        return response()->streamDownload(function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int>  $styledRows
     */
    private static function buildWorksheetXml(array $rows, array $styledRows): string
    {
        $colWidths = [];
        $sheetRowsXml = '';

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $styleId = $styledRows[$excelRow] ?? 0;
            $cellsXml = '';

            foreach (array_values($row) as $colIndex => $value) {
                $colNum = $colIndex + 1;
                $colLetter = self::columnLetter($colNum);
                $ref = $colLetter.$excelRow;

                $displayLen = mb_strlen((string) ($value ?? ''));
                $colWidths[$colNum] = max($colWidths[$colNum] ?? 10, min(48, $displayLen + 4));

                if ($value === null || $value === '') {
                    $cellsXml .= $styleId > 0
                        ? "<c r=\"{$ref}\" s=\"{$styleId}\"/>"
                        : "<c r=\"{$ref}\"/>";

                    continue;
                }

                if (is_int($value) || is_float($value)) {
                    $num = is_float($value) ? rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') : (string) $value;
                    if ($num === '' || $num === '-0') {
                        $num = '0';
                    }
                    $styleAttr = $styleId > 0 ? " s=\"{$styleId}\"" : '';
                    $cellsXml .= "<c r=\"{$ref}\"{$styleAttr}><v>{$num}</v></c>";
                } else {
                    $escaped = self::xmlEscape((string) $value);
                    $styleAttr = $styleId > 0 ? " s=\"{$styleId}\"" : '';
                    $cellsXml .= "<c r=\"{$ref}\" t=\"inlineStr\"{$styleAttr}><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
                }
            }

            $sheetRowsXml .= "<row r=\"{$excelRow}\">{$cellsXml}</row>";
        }

        $colsXml = '';
        if ($colWidths !== []) {
            $colsXml .= '<cols>';
            foreach ($colWidths as $colNum => $width) {
                $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
            }
            $colsXml .= '</cols>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            ."<sheetData>{$sheetRowsXml}</sheetData>"
            .'</worksheet>';
    }

    private static function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFECFDF5"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    private static function columnLetter(int $columnNumber): string
    {
        $letter = '';
        while ($columnNumber > 0) {
            $modulo = ($columnNumber - 1) % 26;
            $letter = chr(65 + $modulo).$letter;
            $columnNumber = intdiv($columnNumber - $modulo, 26);
        }

        return $letter;
    }

    private static function sanitizeSheetName(string $name, int $fallbackIndex): string
    {
        $clean = str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $name);
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        if ($clean === '') {
            $clean = "Hoja{$fallbackIndex}";
        }

        return mb_substr($clean, 0, 31);
    }

    private static function xmlEscape(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    /**
     * Build a standard Deflate PKZIP archive in memory.
     *
     * @param  array<string, string>  $files
     */
    private static function packZip(array $files): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($files as $name => $content) {
            $crc = crc32($content) & 0xFFFFFFFF;
            $uncompLen = strlen($content);
            $compressed = gzdeflate($content, 6);
            if ($compressed === false) {
                $compressed = $content;
                $method = 0;
            } else {
                $method = 8;
            }
            $compLen = strlen($compressed);
            $nameLen = strlen($name);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,
                20,
                0x0800,
                $method,
                0,
                0x5821,
                $crc,
                $compLen,
                $uncompLen,
                $nameLen,
                0
            );

            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0x0800,
                $method,
                0,
                0x5821,
                $crc,
                $compLen,
                $uncompLen,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            );

            $localData .= $localHeader.$name.$compressed;
            $centralDir .= $centralHeader.$name;
            $offset = strlen($localData);
            $count++;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            strlen($localData),
            0
        );

        return $localData.$centralDir.$eocd;
    }
}
