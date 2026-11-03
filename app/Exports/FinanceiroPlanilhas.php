<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Exportacao Excel das telas financeiras. Cada aba: ['titulo' => , 'cabecalho' => [], 'linhas' => [[]], 'moeda' => ['C', 'D']].
 * Valores numericos saem como numero (nao texto), com formato monetario nas colunas indicadas.
 */
class FinanceiroPlanilhas implements WithMultipleSheets
{
    use Exportable;

    public function __construct(private array $abas)
    {
    }

    public function sheets(): array
    {
        return array_map(fn ($a) => new class($a) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithColumnFormatting, WithStyles {
            public function __construct(private array $aba)
            {
            }

            public function array(): array
            {
                return $this->aba['linhas'];
            }

            public function headings(): array
            {
                return $this->aba['cabecalho'];
            }

            public function title(): string
            {
                return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $this->aba['titulo']), 0, 31);
            }

            public function columnFormats(): array
            {
                return array_fill_keys($this->aba['moeda'] ?? [], NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
            }

            public function styles(Worksheet $sheet)
            {
                return [1 => ['font' => ['bold' => true]]];
            }
        }, $this->abas);
    }
}
