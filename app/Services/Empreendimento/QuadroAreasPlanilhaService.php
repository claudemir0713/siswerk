<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Le a planilha de viabilidade (quadro de áreas por pavimento) e devolve os grupos do Quadro de áreas, SEM gravar nada.
 * Layout esperado: coluna B = nome do pavimento/bloco (a partir de TÉRREO até TOTAL), E = área construída, F = qtd de pavimentos.
 * A gravação é feita pelo cadastro normal (EmpreendimentoService::salvarItem), com permissão e auditoria.
 */
class QuadroAreasPlanilhaService
{
    private function norm($s): string
    {
        return strtoupper(trim(Str::ascii((string) $s)));
    }

    private function num($v): float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = str_replace(['.', ','], ['', '.'], preg_replace('/[^0-9,.\-]/', '', (string) $v));
        return is_numeric($s) ? (float) $s : 0.0;
    }

    public function ler(UploadedFile $arq, ?string $aba = null): array
    {
        EmpPermissao::exigir('estruturar');
        try {
            $leitor = IOFactory::createReaderForFile($arq->getRealPath());
            $leitor->setReadDataOnly(true);
            $wb = $leitor->load($arq->getRealPath());
        } catch (\Throwable $e) {
            throw new TerrenoException('Não foi possível abrir a planilha. Envie um arquivo .xlsx ou .xls válido.');
        }
        $abas = $wb->getSheetNames();
        $aba = $aba && in_array($aba, $abas, true) ? $aba : $abas[0];
        $ws = $wb->getSheetByName($aba);

        $def = [
            'UNIDADES' => ['grupo' => 'Unidades (residenciais e salas)', 'area_construida' => 0.0, 'itens' => []],
            'GARAGEM' => ['grupo' => 'Garagens', 'area_construida' => 0.0, 'itens' => []],
            'AREA_COMUM' => ['grupo' => 'Lazer', 'area_construida' => 0.0, 'itens' => []],
            'INFRA' => ['grupo' => 'Barrilete e caixa d\'água', 'area_construida' => 0.0, 'itens' => []],
        ];
        $avisos = [];
        $iniciou = false;
        $totalPlanilha = null;
        $soma = 0.0;
        for ($i = 1, $max = min($ws->getHighestRow(), 300); $i <= $max; $i++) {
            $rot = $this->norm($ws->getCell('B' . $i)->getValue());
            if (!$iniciou) {
                $iniciou = $rot === 'TERREO';
                if (!$iniciou) {
                    continue;
                }
            }
            if ($rot === 'TOTAL') {
                $totalPlanilha = $this->num($ws->getCell('E' . $i)->getValue());
                break;
            }
            $area = $this->num($ws->getCell('E' . $i)->getValue());
            if ($rot === '' || $area <= 0) {
                continue;
            }
            $qtd = $this->num($ws->getCell('F' . $i)->getValue());
            $qtd = $qtd > 0 ? $qtd : 1;
            if (preg_match('/^G\d+$/', $rot) || strpos($rot, 'GARAGEM') !== false) {
                $v = 'GARAGEM';
            } elseif (strpos($rot, 'LAZER') !== false) {
                $v = 'AREA_COMUM';
            } elseif (preg_match('/BARRILETE|CAIXA|RESERVAT|MAQUINA/', $rot)) {
                $v = 'INFRA';
            } elseif ($rot === 'TERREO' || preg_match('/^(TIPO|TIPOS|DUPLEX|COBERTURA|PAV|APTO|SALA)/', $rot)) {
                $v = 'UNIDADES';
            } else {
                $avisos[] = 'Linha ' . $i . ' ("' . trim((string) $ws->getCell('B' . $i)->getValue()) . '") não foi classificada e ficou de fora.';
                continue;
            }
            $total = round($area * $qtd, 2);
            $def[$v]['area_construida'] += $total;
            $def[$v]['itens'][] = trim((string) $ws->getCell('B' . $i)->getValue()) . ' ' . $qtd . '× ' . number_format($area, 2, ',', '.');
            $soma += $total;
        }
        if (!$iniciou) {
            throw new TerrenoException('Não encontrei o quadro de pavimentos (linha "TÉRREO" na coluna B) na aba "' . $aba . '". Escolha outra aba.');
        }
        if ($totalPlanilha !== null && abs($totalPlanilha - $soma) > 0.5) {
            $avisos[] = 'A soma lida (' . number_format($soma, 2, ',', '.') . ' m²) difere do TOTAL da planilha (' . number_format($totalPlanilha, 2, ',', '.') . ' m²). Confira antes de cadastrar.';
        }
        $grupos = [];
        foreach ($def as $v => $g) {
            if ($g['area_construida'] > 0) {
                $grupos[] = ['grupo' => $g['grupo'], 'vinculo' => $v, 'area_construida' => round($g['area_construida'], 2), 'validacao' => 'Preliminar', 'origem' => implode('; ', $g['itens'])];
            }
        }
        return ['abas' => $abas, 'aba' => $aba, 'grupos' => $grupos, 'total_lido' => round($soma, 2), 'total_planilha' => $totalPlanilha, 'avisos' => $avisos];
    }
}
