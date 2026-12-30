<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IssuedDateExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        protected Collection $rows,
        protected ?string $startDate = null,
        protected ?string $endDate = null,
        protected ?string $storeName = null,
    ) {
    }

    public function title(): string
    {
        return 'Issued Items';
    }

    public function headings(): array
    {
        return [
            'ID',
            'Item Code',
            'Item Name',
            'UoM',
            'Issuing Store',
            'Receiving Store',
            'Invoice No',
            'Issued By',
            'Date of Issue',
            'Qty',
            'Unit Cost',
            'Amount',
        ];
    }

    public function array(): array
    {
        $totalQty = 0.0;
        $grandTotal = 0.0;

        $data = $this->rows->values()->map(function ($row, $index) use (&$totalQty, &$grandTotal) {
            $qty = (float) ($row->qty ?? 0);
            $unitCost = (float) ($row->amount ?? 0);
            $lineTotal = $qty * $unitCost;
            $totalQty += $qty;
            $grandTotal += $lineTotal;

            $issuedAt = $row->created_at ?? null;
            if ($issuedAt && ! is_string($issuedAt)) {
                $issuedAt = optional($issuedAt)->format('Y-m-d H:i') ?? '';
            }

            return [
                $index + 1,
                optional($row->itemname)->item_code ?? '',
                optional($row->itemname)->name ?? '',
                optional(optional($row->itemname)->unitname)->name ?? '',
                optional($row->issuefrom)->name ?? '',
                optional($row->storename)->name ?? '',
                $row->invoice_number ?? '',
                optional($row->staffname)->name ?? '',
                $issuedAt ?? '',
                $qty,
                $unitCost,
                $lineTotal,
            ];
        })->all();

        $data[] = ['', '', '', '', '', '', '', '', 'TOTAL', $totalQty, '', $grandTotal];

        return $data;
    }

    public function styles(Worksheet $sheet)
    {
        $lastColumn = 'L';
        $period = trim(implode(' to ', array_filter([$this->startDate, $this->endDate])));
        $subtitle = trim(implode(' — ', array_filter([
            $this->storeName,
            $period ?: null,
        ])));

        $sheet->insertNewRowBefore(1, $subtitle ? 2 : 1);
        $sheet->setCellValue('A1', 'ISSUED ITEMS — BY DATE');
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

        $lastDataRow = $headingRow + $this->rows->count() + 1;
        $sheet->getStyle("A{$lastDataRow}:{$lastColumn}{$lastDataRow}")->getFont()->setBold(true);

        return [];
    }
}
