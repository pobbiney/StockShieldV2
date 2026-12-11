<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DetailedCommodityReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        protected array $reportData,
        protected ?string $startDate = null,
        protected ?string $endDate = null,
        protected ?string $storeName = null,
    ) {
    }

    public function title(): string
    {
        return 'Detailed Commodity';
    }

    public function headings(): array
    {
        return [
            'ID',
            'Item Description',
            'UoM',
            'Price GHS',
            'Balance B/F (Qty)',
            'Balance B/F Value GHS',
            'Receipts (Qty)',
            'Receipt Value GHS',
            'Total Stock (Qty)',
            'Total Stock Value GHS',
            'Issued (Qty)',
            'Issued Value GHS',
            'Closing Balance (Qty)',
            'Closing Balance Value GHS',
        ];
    }

    public function array(): array
    {
        return collect($this->reportData)->values()->map(function ($item, $index) {
            return [
                $index + 1,
                $item['item_description'] ?? '',
                $item['uom'] ?? '',
                $this->number($item['price'] ?? 0),
                $this->number($item['balance_bf_qty'] ?? 0),
                $this->number($item['balance_bf_value'] ?? 0),
                $this->number($item['receipts_qty'] ?? 0),
                $this->number($item['receipts_value'] ?? 0),
                $this->number($item['total_stock_qty'] ?? 0),
                $this->number($item['total_stock_value'] ?? 0),
                $this->number($item['issued_qty'] ?? 0),
                $this->number($item['issued_value'] ?? 0),
                $this->number($item['closing_balance_qty'] ?? 0),
                $this->number($item['closing_balance_value'] ?? 0),
            ];
        })->all();
    }

    public function styles(Worksheet $sheet)
    {
        $lastColumn = 'N';
        $period = trim(implode(' to ', array_filter([$this->startDate, $this->endDate])));
        $subtitle = trim(implode(' — ', array_filter([
            $this->storeName,
            $period ?: null,
        ])));

        $sheet->insertNewRowBefore(1, $subtitle ? 2 : 1);
        $sheet->setCellValue('A1', 'DETAILED COMMODITIES REPORT');
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headingRow = 2;
        if ($subtitle) {
            $sheet->setCellValue('A2', $subtitle);
            $sheet->mergeCells("A2:{$lastColumn}2");
            $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $headingRow = 3;
        }

        $sheet->getStyle("A{$headingRow}:{$lastColumn}{$headingRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1D4ED8'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        return [];
    }

    protected function number($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        return (float) str_replace(',', '', (string) $value);
    }
}
