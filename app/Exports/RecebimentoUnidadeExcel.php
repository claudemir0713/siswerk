<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Planilha de recebimentos da unidade: meses nas linhas, anos em blocos Cotação | Qtd moeda | Valor real. */
class RecebimentoUnidadeExcel implements FromArray, ShouldAutoSize, WithStyles, WithColumnFormatting
{
    use Exportable;

    const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    private $d;
    private $ultimaCol;
    private $ultimaLinha;
    private $pagas = [];   // coordenadas das células de meses quitados

    public function __construct(array $dados)
    {
        $this->d = $dados;
        $this->ultimaCol = 1 + 3 * max(1, count($dados['anos']));
    }

    public function array(): array
    {
        $d = $this->d;
        $u = $d['unidade'];
        $linhas = [];
        $linhas[] = [trim(($u['empreendimento'] ?? '') . ' - Apto ' . $u['apto'] . '  ' . ($u['cliente'] ?? ''))];

        $k = $d['contrato'] ?? null;
        if ($k) {
            $f2 = fn($v, $n = 2) => number_format((float) $v, $n, ',', '.');
            $linhas[] = [implode('   |   ', array_filter([
                'Situação: ' . $k['status'],
                'Venda: ' . $k['data_venda'],
                'Data base: ' . $k['data_base'],
                'Valor: R$ ' . $f2($k['valor']),
                $k['permuta'] ? 'Permuta: R$ ' . $f2($k['permuta']) : null,
                'Moeda: ' . $k['moeda'],
                $k['cotacao_base'] ? 'Cotação base: R$ ' . $f2($k['cotacao_base']) : null,
                $k['qtd_moeda'] ? 'Qtd moeda: ' . $f2($k['qtd_moeda'], 4) : null,
                $k['comissao'] ? 'Comissão: R$ ' . $f2($k['comissao']) : null,
                'M²: ' . $f2($k['m2']) . ' / Vagas: ' . $k['vagas'],
            ]))];
        } else {
            $linhas[] = [''];
        }

        $anos = ['Mês'];
        $subs = [''];
        foreach ($d['anos'] as $a) {
            array_push($anos, $a, '', '');
            array_push($subs, 'Cotação', 'Qtd moeda', 'Valor real');
        }
        $linhas[] = $anos;
        $linhas[] = $subs;

        foreach (self::MESES as $i => $nome) {
            $m = $i + 1;
            $linha = [$nome];
            $col = 2;
            foreach ($d['anos'] as $a) {
                $c = $d['celulas'][$a][$m] ?? null;
                if ($c) {
                    array_push($linha, $c['cotacao'] !== null ? round($c['cotacao'], 2) : null, round($c['qtd'], 4), round($c['valor'], 2));
                    if (!empty($c['quitado'])) {
                        $r = count($linhas) + 1;
                        $this->pagas[] = Coordinate::stringFromColumnIndex($col) . $r . ':' . Coordinate::stringFromColumnIndex($col + 2) . $r;
                    }
                } else {
                    array_push($linha, null, null, null);
                }
                $col += 3;
            }
            $linhas[] = $linha;
        }

        $tot = ['Total'];
        foreach ($d['anos'] as $a) {
            array_push($tot, null, round($d['totais'][$a]['qtd'], 4), round($d['totais'][$a]['valor'], 2));
        }
        $linhas[] = $tot;
        $linhas[] = [''];
        $linhas[] = ['Total geral', null, round($d['geral']['qtd'], 4), round($d['geral']['valor'], 2)];

        $this->ultimaLinha = count($linhas);
        return $linhas;
    }

    public function columnFormats(): array
    {
        $f = [];
        for ($i = 0; $i < count($this->d['anos']); $i++) {
            $f[Coordinate::stringFromColumnIndex(2 + 3 * $i)] = '#,##0.00';
            $f[Coordinate::stringFromColumnIndex(3 + 3 * $i)] = '#,##0.0000';
            $f[Coordinate::stringFromColumnIndex(4 + 3 * $i)] = '#,##0.00';
        }
        return $f;
    }

    public function styles(Worksheet $sheet)
    {
        $ult = Coordinate::stringFromColumnIndex($this->ultimaCol);
        $totalRow = 5 + 12;       // linha "Total"
        $geralRow = $totalRow + 2;

        $sheet->mergeCells("A1:{$ult}1");
        $sheet->mergeCells("A2:{$ult}2");
        $sheet->getStyle('A2')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(2)->setRowHeight(30);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        foreach ($this->d['anos'] as $i => $a) {
            $ini = Coordinate::stringFromColumnIndex(2 + 3 * $i);
            $fim = Coordinate::stringFromColumnIndex(4 + 3 * $i);
            $sheet->mergeCells("{$ini}3:{$fim}3");
        }
        $cab = $sheet->getStyle("A3:{$ult}4");
        $cab->getFont()->setBold(true);
        $cab->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $cab->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F3F3');

        $sheet->getStyle("A3:{$ult}{$totalRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A5:A{$totalRow}")->getFont()->setBold(true);

        $tot = $sheet->getStyle("A{$totalRow}:{$ult}{$totalRow}");
        $tot->getFont()->setBold(true);
        $tot->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM);

        foreach ($this->pagas as $faixa) {
            $sheet->getStyle($faixa)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D8ECD0');
        }

        $sheet->getStyle("A{$geralRow}:D{$geralRow}")->getFont()->setBold(true);
        $sheet->getStyle("C{$geralRow}")->getNumberFormat()->setFormatCode('#,##0.0000');
        $sheet->getStyle("D{$geralRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('B5');
        return [];
    }
}
