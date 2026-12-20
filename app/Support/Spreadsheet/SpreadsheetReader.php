<?php

namespace App\Support\Spreadsheet;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Reads the first data sheet of an .xlsx workbook, or a .csv file, into plain rows
 * without any third-party package. Only cell values are read; formulas, macros and
 * external links are ignored. Size limits protect against oversized or "zip bomb" files.
 */
class SpreadsheetReader
{
    private const MAX_ENTRIES = 500;
    private const MAX_PART_BYTES = 30 * 1024 * 1024; // uncompressed sheet or shared strings

    /**
     * @param  string  $preferredSheet  sheet to read when it exists (otherwise the first sheet)
     * @return array<int, array<int, string>> rows keyed by their spreadsheet row number, cells keyed by column index
     */
    public function read(string $path, string $extension, int $maxRows, string $preferredSheet = ''): array
    {
        return match (strtolower($extension)) {
            'xlsx' => $this->readXlsx($path, $maxRows, $preferredSheet),
            'csv', 'txt' => $this->readCsv($path, $maxRows),
            default => throw new RuntimeException('Please upload an Excel (.xlsx) or CSV file.'),
        };
    }

    private function readXlsx(string $path, int $maxRows, string $preferredSheet): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Excel files cannot be read on this server (the PHP zip extension is missing). Save the sheet as CSV and upload that instead.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This file is not a valid Excel (.xlsx) workbook. In Excel use File > Save As > Excel Workbook (.xlsx).');
        }

        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('This Excel file has an unexpected structure and was not read.');
            }

            $sheetPath = $this->sheetPath($zip, $preferredSheet);
            $sharedStrings = $this->sharedStrings($zip);
            return $this->sheetRows($zip, $sheetPath, $sharedStrings, $maxRows);
        } finally {
            $zip->close();
        }
    }

    private function part(ZipArchive $zip, string $name, bool $required = true): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            if ($required) throw new RuntimeException('This file is not a valid Excel (.xlsx) workbook.');
            return null;
        }
        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new RuntimeException('This Excel file is too large. Split the products into smaller files.');
        }
        $content = $zip->getFromName($name);
        if ($content === false) throw new RuntimeException('This Excel file could not be read.');
        return $content;
    }

    private function sheetPath(ZipArchive $zip, string $preferredSheet): string
    {
        $workbook = $this->xml($this->part($zip, 'xl/workbook.xml'));
        $rels = $this->xml($this->part($zip, 'xl/_rels/workbook.xml.rels'));

        $targets = [];
        foreach ($rels->children() as $rel) {
            $targets[(string) $rel['Id']] = (string) $rel['Target'];
        }

        $chosen = null;
        $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        foreach ($workbook->sheets->sheet ?? [] as $sheet) {
            $id = (string) $sheet->attributes($relNs)['id'];
            if ($chosen === null) $chosen = $id;
            if ($preferredSheet !== '' && strcasecmp((string) $sheet['name'], $preferredSheet) === 0) {
                $chosen = $id;
                break;
            }
        }
        if ($chosen === null || ! isset($targets[$chosen])) {
            throw new RuntimeException('No worksheet was found in this Excel file.');
        }

        $target = ltrim(str_replace('\\', '/', $targets[$chosen]), '/');
        $target = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
        // Only plain worksheet parts inside the package are read.
        if (! preg_match('#^xl/worksheets/[A-Za-z0-9_\-]+\.xml$#', $target)) {
            throw new RuntimeException('This Excel file has an unexpected structure and was not read.');
        }
        return $target;
    }

    /** @return string[] */
    private function sharedStrings(ZipArchive $zip): array
    {
        $content = $this->part($zip, 'xl/sharedStrings.xml', false);
        if ($content === null) return [];

        $strings = [];
        $reader = $this->xmlReader($content);
        $current = null;
        $inPhonetic = false;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si') $current = '';
                elseif ($reader->localName === 'rPh') $inPhonetic = ! $reader->isEmptyElement;
                elseif ($reader->localName === 't' && $current !== null && ! $inPhonetic) $current .= $reader->readString();
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'rPh') $inPhonetic = false;
                elseif ($reader->localName === 'si') {
                    $strings[] = (string) $current;
                    $current = null;
                }
            }
        }
        $reader->close();
        return $strings;
    }

    private function sheetRows(ZipArchive $zip, string $sheetPath, array $sharedStrings, int $maxRows): array
    {
        $reader = $this->xmlReader($this->part($zip, $sheetPath));
        $rows = [];
        $rowNumber = 0;
        $cellRef = null;
        $cellType = null;
        $cellValue = null;
        $inCell = false;

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                switch ($reader->localName) {
                    case 'row':
                        $rowNumber = (int) ($reader->getAttribute('r') ?: $rowNumber + 1);
                        break;
                    case 'c':
                        $cellRef = (string) $reader->getAttribute('r');
                        $cellType = (string) $reader->getAttribute('t');
                        $cellValue = '';
                        $inCell = ! $reader->isEmptyElement;
                        break;
                    case 'v':
                        if ($inCell) $cellValue = $reader->readString();
                        break;
                    case 't':
                        if ($inCell && $cellType === 'inlineStr') $cellValue .= $reader->readString();
                        break;
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'c' && $inCell) {
                $inCell = false;
                $value = match ($cellType) {
                    's' => $sharedStrings[(int) $cellValue] ?? '',
                    'b' => $cellValue === '1' ? 'TRUE' : 'FALSE',
                    'e' => '',
                    default => (string) $cellValue,
                };
                if (trim($value) === '') continue;

                if (count($rows) >= $maxRows + 1 && ! isset($rows[$rowNumber])) {
                    $reader->close();
                    throw new RuntimeException("This file has more than {$maxRows} product rows. Split it into smaller files and upload them one by one.");
                }
                $rows[$rowNumber][$this->columnIndex($cellRef, $rows[$rowNumber] ?? [])] = $value;
            }
        }
        $reader->close();
        ksort($rows);
        return $rows;
    }

    /** Converts "C12" to 2. Falls back to the next column when a cell has no reference. */
    private function columnIndex(string $ref, array $row): int
    {
        if (! preg_match('/^([A-Z]{1,3})\d*$/', strtoupper($ref), $m)) {
            return $row ? max(array_keys($row)) + 1 : 0;
        }
        $index = 0;
        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }
        return $index - 1;
    }

    private function readCsv(string $path, int $maxRows): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) throw new RuntimeException('The CSV file could not be read.');

        try {
            $first = (string) fgets($handle);
            if (str_contains($first, "\0")) throw new RuntimeException('This does not look like a CSV text file.');
            $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            rewind($handle);

            $rows = [];
            $line = 0;
            while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $line++;
                if ($line === 1 && isset($cells[0])) $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
                $cells = array_filter(array_map(fn ($v) => (string) $v, $cells), fn ($v) => trim($v) !== '');
                if (! $cells) continue;
                if (count($rows) >= $maxRows + 1) {
                    throw new RuntimeException("This file has more than {$maxRows} product rows. Split it into smaller files and upload them one by one.");
                }
                $rows[$line] = array_map(fn ($v) => mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252'), $cells);
            }
            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function xml(string $content): \SimpleXMLElement
    {
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false) throw new RuntimeException('This Excel file could not be read.');
        return $xml;
    }

    private function xmlReader(string $content): XMLReader
    {
        $reader = new XMLReader();
        if (! $reader->XML($content, 'UTF-8', LIBXML_NONET)) throw new RuntimeException('This Excel file could not be read.');
        return $reader;
    }
}
