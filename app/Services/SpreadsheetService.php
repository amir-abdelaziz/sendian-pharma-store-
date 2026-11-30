<?php

namespace App\Services;

use App\Support\Money;
use App\Support\Text;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SpreadsheetService
{
    /** The downloadable import template: instructions + example rows + stable headers. */
    public function importTemplate(): Spreadsheet
    {
        $book = new Spreadsheet;
        $info = $book->getActiveSheet()->setTitle('Instructions');
        $d = Money::decimals();
        $lines = [
            ['Sendian pharma store — import template'],
            [''],
            ['Sheet "Products" — one product per row. Headers must stay exactly as they are.'],
            ['name', 'Required when creating. Product name.'],
            ['barcode', 'Required. Unique. The cell MUST be formatted as Text so leading zeroes are kept (the template column already is).'],
            ['manufacturer', 'Required when creating. Matched by name (case, spacing and Arabic letter forms are ignored). Unknown names are listed for you to confirm or map before anything is written.'],
            ['agent', 'Optional. Agent / distributor. Matched like manufacturer.'],
            ['original_price', 'Optional. Reference price in '.Money::currency().", major units with up to {$d} decimals (12.50). Defaults to sale_price when creating."],
            ['sale_price', 'Required when creating. The price pharmacies pay, in '.Money::currency().", major units with up to {$d} decimals."],
            ['category', 'Required when creating. Matched like manufacturer.'],
            ['unit', 'Required when creating. Sale unit, e.g. Box, Bottle, Strip.'],
            ['is_active', 'Optional. TRUE / FALSE (also 1/0, yes/no, نعم/لا). Defaults to FALSE (not published) when creating.'],
            [''],
            ['Modes', '"Create only" rejects barcodes that already exist. "Create or update by barcode" updates existing products.'],
            ['Blank cells on update', 'A blank cell keeps the current value. Product photos and stock balances are never changed by a product import.'],
            [''],
            ['Sheet "Batches" — opening stock. A separate, audited import action that creates inventory movements.'],
            ['barcode', 'Required. Must belong to an existing product. Text cell.'],
            ['batch_number', 'Required. A batch that already exists in stock (or twice in the file) is reported as a duplicate.'],
            ['expiry_date', 'Required. Format YYYY-MM-DD (2027-06-30). Must be in the future.'],
            ['quantity', 'Required. Whole number greater than zero, in sale units.'],
            [''],
            ['Rules', 'Formulas are rejected. Maximum '.config('sendian.import.max_rows').' rows and '.config('sendian.import.max_kb').' KB per file. Every upload is first shown as a preview; nothing is saved until you confirm.'],
        ];
        $info->fromArray($lines, null, 'A1');
        $info->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $info->getColumnDimension('A')->setWidth(24);
        $info->getColumnDimension('B')->setWidth(120);
        $info->getStyle('A1:A40')->getFont()->setBold(true);

        $products = $book->createSheet()->setTitle('Products');
        $products->fromArray(ImportService::PRODUCT_HEADERS, null, 'A1');
        $examples = [
            ['Paracetamol 500 mg tablets (example)', '0001234567890', 'Example Pharma Co', 'Example Distribution', '14.00', '12.50', 'Pain relief', 'Box', 'TRUE'],
            ['Vitamin C 1000 mg effervescent (example)', '0001234567906', 'Example Labs', '', '', '30.00', 'Vitamins', 'Tube', 'FALSE'],
        ];
        foreach ($examples as $i => $row) {
            foreach ($row as $c => $value) {
                $products->getCell([$c + 1, $i + 2])->setValueExplicit($value, DataType::TYPE_STRING);
            }
        }
        $products->getStyle('B:B')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $products->getStyle('A1:I1')->getFont()->setBold(true);
        foreach (range('A', 'I') as $col) {
            $products->getColumnDimension($col)->setWidth($col === 'A' ? 44 : 20);
        }
        $products->freezePane('A2');

        $batches = $book->createSheet()->setTitle('Batches');
        $batches->fromArray(ImportService::BATCH_HEADERS, null, 'A1');
        foreach ([['0001234567890', 'LOT-A100', now()->addYears(2)->format('Y-m-d'), '120'], ['0001234567906', 'LOT-B200', now()->addYear()->format('Y-m-d'), '60']] as $i => $row) {
            foreach ($row as $c => $value) {
                $c === 3
                    ? $batches->getCell([$c + 1, $i + 2])->setValueExplicit((int) $value, DataType::TYPE_NUMERIC)
                    : $batches->getCell([$c + 1, $i + 2])->setValueExplicit($value, DataType::TYPE_STRING);
            }
        }
        $batches->getStyle('A:C')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $batches->getStyle('A1:D1')->getFont()->setBold(true);
        foreach (range('A', 'D') as $col) {
            $batches->getColumnDimension($col)->setWidth(22);
        }
        $batches->freezePane('A2');
        $book->setActiveSheetIndex(1);

        return $book;
    }

    /**
     * Stream rows as XLSX or CSV. Text is written as explicit strings and
     * formula-like text is neutralised, so user-entered values cannot execute.
     *
     * @param  list<string>  $headers
     * @param  iterable<list<mixed>>  $rows
     * @param  list<int>  $moneyColumns  zero-based indexes holding integer minor units
     */
    public function download(string $filename, string $format, array $headers, iterable $rows, array $moneyColumns = []): StreamedResponse
    {
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows, $moneyColumns) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\u{FEFF}");
                fputcsv($out, $headers);
                foreach ($rows as $row) {
                    foreach ($row as $i => $value) {
                        $row[$i] = in_array($i, $moneyColumns, true) && is_int($value) ? Money::toDecimal($value) : Text::spreadsheetSafe($value);
                    }
                    fputcsv($out, $row);
                }
                fclose($out);
            }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
        $r = 2;
        foreach ($rows as $row) {
            foreach ($row as $i => $value) {
                $cell = $sheet->getCell([$i + 1, $r]);
                if (in_array($i, $moneyColumns, true) && is_int($value)) {
                    $cell->setValueExplicit($value / (10 ** Money::decimals()), DataType::TYPE_NUMERIC);
                    $cell->getStyle()->getNumberFormat()->setFormatCode('#,##0.'.str_repeat('0', Money::decimals()));
                } elseif (is_int($value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
                } else {
                    $cell->setValueExplicit((string) Text::spreadsheetSafe($value), DataType::TYPE_STRING);
                }
            }
            $r++;
        }
        foreach (range(1, count($headers)) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setWidth(22);
        }
        $sheet->freezePane('A2');

        return $this->stream($book, $filename.'.xlsx');
    }

    public function stream(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
