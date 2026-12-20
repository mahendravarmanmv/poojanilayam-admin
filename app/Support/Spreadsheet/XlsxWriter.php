<?php

namespace App\Support\Spreadsheet;

use RuntimeException;
use ZipArchive;

/**
 * Writes a small .xlsx workbook (several sheets, header styles, column widths,
 * a frozen header row and dropdown lists) without any third-party package.
 *
 * A cell is a plain value (string, int, float, null) or ['v' => value, 's' => style].
 * Strings are always written as text, never as formulas.
 */
class XlsxWriter
{
    public const STYLE_DEFAULT = 0;
    public const STYLE_HEADER_REQUIRED = 1;
    public const STYLE_HEADER_OPTIONAL = 2;
    public const STYLE_EXAMPLE = 3;
    public const STYLE_BOLD = 4;
    public const STYLE_WRAP = 5;
    public const STYLE_TITLE = 6;

    /** @var array<int, array{name: string, rows: array, widths: array, freeze: bool, hidden: bool, validations: array}> */
    private array $sheets = [];

    /**
     * @param  array  $validations  each: ['range' => 'C2:C1001', 'list' => ['Yes', 'No']] or ['range' => ..., 'formula' => 'Lists!$A$2:$A$9']
     */
    public function addSheet(string $name, array $rows, array $widths = [], bool $freezeHeader = false, bool $hidden = false, array $validations = []): self
    {
        $this->sheets[] = ['name' => mb_substr($name, 0, 31), 'rows' => $rows, 'widths' => $widths, 'freeze' => $freezeHeader, 'hidden' => $hidden, 'validations' => $validations];
        return $this;
    }

    public function save(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to create Excel files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create the Excel file.');
        }

        $count = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', $this->contentTypes($count));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels($count));
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($index + 1) . '.xml', $this->worksheet($sheet, $index === 0));
        }
        $zip->close();
    }

    public static function columnLetter(int $index): string
    {
        $letters = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letters = chr(65 + (($n - 1) % 26)) . $letters;
        }
        return $letters;
    }

    private function contentTypes(int $count): string
    {
        $sheets = '';
        for ($i = 1; $i <= $count; $i++) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheets . '</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $index => $sheet) {
            $sheets .= '<sheet name="' . $this->escape($sheet['name']) . '" sheetId="' . ($index + 1) . '"'
                . ($sheet['hidden'] ? ' state="hidden"' : '') . ' r:id="rId' . ($index + 1) . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView activeTab="0"/></bookViews><sheets>' . $sheets . '</sheets></workbook>';
    }

    private function workbookRels(int $count): string
    {
        $rels = '';
        for ($i = 1; $i <= $count; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId' . ($count + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
    }

    private function styles(): string
    {
        // Fonts: 0 normal, 1 bold white, 2 bold dark, 3 italic grey, 4 bold large.
        // Fills: 0 none, 1 gray125 (required by Excel), 2 deep maroon, 3 light saffron.
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="5">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF3B1F0E"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="11"/><color rgb="FF6B7280"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><color rgb="FF7C2D12"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF7C2D12"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFDE7C8"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD6C3A5"/></left><right style="thin"><color rgb="FFD6C3A5"/></right><top style="thin"><color rgb="FFD6C3A5"/></top><bottom style="thin"><color rgb="FFD6C3A5"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function worksheet(array $sheet, bool $selected): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"' . ($selected ? ' tabSelected="1"' : '') . '>'
            . ($sheet['freeze'] ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>' : '')
            . '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';

        if ($sheet['widths']) {
            $xml .= '<cols>';
            foreach (array_values($sheet['widths']) as $i => $width) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach (array_values($sheet['rows']) as $r => $row) {
            $rowNumber = $r + 1;
            $xml .= '<row r="' . $rowNumber . '">';
            foreach (array_values($row) as $c => $cell) {
                $value = is_array($cell) ? ($cell['v'] ?? null) : $cell;
                $style = is_array($cell) ? (int) ($cell['s'] ?? 0) : 0;
                if ($value === null || $value === '') {
                    if ($style) $xml .= '<c r="' . self::columnLetter($c) . $rowNumber . '" s="' . $style . '"/>';
                    continue;
                }
                $ref = self::columnLetter($c) . $rowNumber;
                $styleAttr = $style ? ' s="' . $style . '"' : '';
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="' . $ref . '"' . $styleAttr . '><v>' . $value . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '"' . $styleAttr . ' t="inlineStr"><is><t xml:space="preserve">' . $this->escape((string) $value) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($sheet['validations']) {
            $xml .= '<dataValidations count="' . count($sheet['validations']) . '">';
            foreach ($sheet['validations'] as $rule) {
                $formula = isset($rule['list'])
                    ? '"' . implode(',', array_map(fn ($v) => str_replace('"', '', (string) $v), $rule['list'])) . '"'
                    : $rule['formula'];
                $xml .= '<dataValidation type="list" errorStyle="warning" allowBlank="1" showInputMessage="1" showErrorMessage="1"'
                    . ' errorTitle="Check this value" error="' . $this->escape($rule['error'] ?? 'Please pick a value from the list.') . '"'
                    . (isset($rule['prompt']) ? ' promptTitle="' . $this->escape(mb_substr($rule['promptTitle'] ?? 'Tip', 0, 32)) . '" prompt="' . $this->escape(mb_substr($rule['prompt'], 0, 255)) . '"' : '')
                    . ' sqref="' . $rule['range'] . '"><formula1>' . $this->escape($formula) . '</formula1></dataValidation>';
            }
            $xml .= '</dataValidations>';
        }

        return $xml . '</worksheet>';
    }

    private function escape(string $value): string
    {
        // Remove characters that are not allowed in XML 1.0 so the file always opens.
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
