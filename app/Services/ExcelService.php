<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Shared Excel handling (PhpSpreadsheet): reading an uploaded sheet into rows keyed by a
 * normalized heading, writing styled sheets, and the .xlsx download. Imports and exports
 * use it so headings, text cells (leading zeros) and styling stay the same everywhere.
 */
class ExcelService
{
    public const HEADER_COLOR = '1E3A8A';

    /**
     * Rows of the first sheet under their normalized heading (see normalizeHeading).
     * Empty rows are left out; each row keeps its Excel row number for error messages.
     *
     * @return array{headings: list<string>, rows: list<array{row: int, values: array<string, ?string>}>}
     */
    public function readRows(string $path, int $headingRow = 1): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getSheet(0);

        $headings = [];
        $rows = [];
        $highestRow = $sheet->getHighestDataRow();
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($c = 1; $c <= $highestColumn; $c++) {
            $headings[$c] = self::normalizeHeading((string) $sheet->getCell([$c, $headingRow])->getValue());
        }

        for ($r = $headingRow + 1; $r <= $highestRow; $r++) {
            $values = [];
            foreach ($headings as $c => $heading) {
                if ($heading === '') {
                    continue;
                }
                $values[$heading] = self::cellText($sheet->getCell([$c, $r])->getValue());
            }
            if (array_filter($values, fn ($v) => $v !== null) === []) {
                continue;
            }
            $rows[] = ['row' => $r, 'values' => $values];
        }

        return ['headings' => array_values(array_filter($headings)), 'rows' => $rows];
    }

    /** "ID Reff.", "id_reff" and "ID  REFF" all become "id reff". */
    public static function normalizeHeading(string $heading): string
    {
        $heading = str_replace("\xC2\xA0", ' ', $heading);
        $heading = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200D}\x{FEFF}]/u', '', $heading);
        $heading = str_replace(['_', '.', '/', '\\', '-'], ' ', $heading);

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $heading)), 'UTF-8');
    }

    /** A cell as trimmed text, null when empty: 12.0 → "12", 1.5E+15 → "1500000000000000". */
    public static function cellText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_float($value)) {
            $value = floor($value) === $value && abs($value) < 1e18
                ? number_format($value, 0, '', '')
                : rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }
        $text = trim(str_replace("\xC2\xA0", ' ', (string) $value));

        return $text === '' ? null : $text;
    }

    /**
     * Adds a sheet with a styled heading row. $textColumns (0-based indexes) are stored as
     * text so IDs and phone numbers keep their leading zeros; $first puts the sheet in front.
     *
     * @param  list<string>  $headings
     * @param  iterable<array<int, mixed>>  $rows
     * @param  list<int>  $textColumns
     */
    public function addSheet(Spreadsheet $book, string $title, array $headings, iterable $rows, array $textColumns = [], bool $first = false): Worksheet
    {
        $sheet = new Worksheet($book, $title);
        $book->addSheet($sheet, $first ? 0 : null);

        $sheet->fromArray($headings, null, 'A1');
        $count = 1;
        foreach ($rows as $row) {
            $count++;
            foreach (array_values($row) as $i => $value) {
                $cell = [$i + 1, $count];
                if (in_array($i, $textColumns, true) && $value !== null && $value !== '') {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }
        }

        $columns = count($headings);
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        foreach ($textColumns as $i) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            // The empty rows below too, so values typed later keep their leading zeros.
            $sheet->getStyle("{$letter}2:{$letter}".max($count, 1000))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        $this->styleHeader($sheet, $columns);
        if ($count > 1) {
            $sheet->getStyle("A1:{$lastColumn}{$count}")->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('DDDDDD');
        }
        for ($i = 1; $i <= $columns; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return $sheet;
    }

    /** White bold heading on navy in row 1 (the look of every AERGAS export). */
    public function styleHeader(Worksheet $sheet, int $columns): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_COLOR]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);
    }

    /** A workbook with no sheets yet (addSheet adds them). */
    public function newBook(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);

        return $book;
    }

    /** The workbook as an .xlsx download; the temp file is removed after sending. */
    public function download(Spreadsheet $book, string $filename): BinaryFileResponse
    {
        $book->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($path);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ])->deleteFileAfterSend(true);
    }
}
