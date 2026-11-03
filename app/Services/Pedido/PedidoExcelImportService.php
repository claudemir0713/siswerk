<?php

namespace App\Services\Pedido;

use App\Models\pedido;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class PedidoExcelImportService
{
    public function lerArquivo($arquivo): array
    {
        $spreadsheet = IOFactory::load($arquivo->getRealPath());

        /*
        |--------------------------------------------------------------------------
        | Obrigatório ler a aba Solicitação
        |--------------------------------------------------------------------------
        */
        $sheet = $spreadsheet->getSheetByName('Solicitação');

        if (!$sheet) {
            $nomesAbas = [];

            foreach ($spreadsheet->getAllSheets() as $aba) {
                $nomesAbas[] = '[' . $aba->getTitle() . ']';
            }

            throw new \Exception(
                'A planilha deve possuir uma aba chamada "Solicitação". Abas encontradas no arquivo: ' . implode(', ', $nomesAbas)
            );
        }

        $pedido = $this->lerCabecalhoPedido($sheet);

        if (empty($pedido['nr_pedido'])) {
            throw new \Exception('Não foi possível identificar o número do pedido na aba Solicitação.');
        }

        $pedidoExistente = pedido::where('nr_pedido', $pedido['nr_pedido'])->first();

        if ($pedidoExistente) {
            throw new \Exception('Já existe um pedido cadastrado com o número ' . $pedido['nr_pedido'] . '.');
        }

        $itens = $this->lerItensPedido($sheet);

        if (count($itens) === 0) {
            throw new \Exception('Nenhum item válido foi encontrado na aba Solicitação.');
        }

        return [
            'pedido' => $pedido,
            'itens'  => $itens,
        ];
    }

    private function lerCabecalhoPedido($sheet): array
    {
        $obra = $this->buscarValorPorRotulo($sheet, 'Obra');
        $nrPedido = $this->buscarValorPorRotulo($sheet, 'Nº Pedido');
        $necessidadePara = $this->buscarValorPorRotulo($sheet, 'Necessidade para');
        $dataSolicitacao = $this->buscarValorPorRotulo($sheet, 'Data da Solicitação');
        $etapa = $this->buscarValorPorRotulo($sheet, 'Para ser Usado em Qual Etapa da Obra');
        $obs = $this->buscarValorPorRotulo($sheet, 'Obs');

        return [
            'nr_pedido'    => $nrPedido,
            'obra'         => $obra,
            'etapa'        => $etapa,
            'data_pedido'  => $this->converterDataExcel($dataSolicitacao),
            'data_entrega' => $this->converterDataExcel($necessidadePara),
            'status'       => 'Aberto',
            'cond_pgto'    => '',
            'total'        => '0.00',
            'obs'          => $obs,
        ];
    }

    private function lerItensPedido($sheet): array
    {
        $linhaCabecalhoItens = $this->encontrarLinhaCabecalhoItens($sheet);

        if (!$linhaCabecalhoItens) {
            throw new \Exception('Não foi possível localizar o cabeçalho dos itens na aba Solicitação.');
        }

        $colunas = $this->identificarColunasItens($sheet, $linhaCabecalhoItens);

        if (
            empty($colunas['item']) ||
            empty($colunas['descricao']) ||
            empty($colunas['quantidade']) ||
            empty($colunas['unidade']) ||
            empty($colunas['cod'])
        ) {
            throw new \Exception('Não foi possível identificar as colunas Item, Descrição, Quantidade, Unidade e Cod na aba Solicitação.');
        }

        $itens = [];
        $linhaInicial = $linhaCabecalhoItens + 1;
        $ultimaLinha = $sheet->getHighestRow();

        for ($linha = $linhaInicial; $linha <= $ultimaLinha; $linha++) {
            $numeroItem = trim((string) $this->lerValorCelula($sheet->getCell($colunas['item'] . $linha)));
            $descricao = trim((string) $this->lerValorCelula($sheet->getCell($colunas['descricao'] . $linha)));
            $quantidade = $this->lerValorCelula($sheet->getCell($colunas['quantidade'] . $linha));
            $und = trim((string) $this->lerValorCelula($sheet->getCell($colunas['unidade'] . $linha)));
            $cod = trim((string) $this->lerValorCelula($sheet->getCell($colunas['cod'] . $linha)));

            if (empty($descricao)) {
                continue;
            }

            if (empty($cod)) {
                throw new \Exception('O item "' . $descricao . '" está sem código na coluna Cod.');
            }

            $quantidade = $this->normalizarNumero($quantidade);

            /*
            |--------------------------------------------------------------------------
            | Importante:
            |--------------------------------------------------------------------------
            | Não estou mais descartando quantidade zerada.
            | Assim, se a planilha vier com descrição e Cod, o item aparece na tela
            | para o usuário ajustar a quantidade antes de salvar.
            */
            $itens[] = [
                'item'           => $numeroItem,
                'descricao'      => $descricao,
                'cod'            => $cod,
                'und'            => $und,
                'quantidade'     => $quantidade,
                'valor_unitario' => 0,
                'valor_total'    => 0,
            ];
        }

        return $itens;
    }

    private function buscarValorPorRotulo($sheet, $rotulo)
    {
        $ultimaLinha = $sheet->getHighestRow();
        $ultimaColuna = $sheet->getHighestColumn();

        $rotuloNormalizado = $this->normalizarTexto($rotulo);
        $indiceUltimaColuna = Coordinate::columnIndexFromString($ultimaColuna);

        for ($linha = 1; $linha <= $ultimaLinha; $linha++) {
            for ($indiceColuna = 1; $indiceColuna <= $indiceUltimaColuna; $indiceColuna++) {
                $coluna = Coordinate::stringFromColumnIndex($indiceColuna);

                $valorCelula = trim((string) $this->lerValorCelula($sheet->getCell($coluna . $linha)));

                if ($valorCelula === '') {
                    continue;
                }

                $valorNormalizado = $this->normalizarTexto($valorCelula);

                if (str_contains($valorNormalizado, $rotuloNormalizado)) {
                    if (str_contains($valorCelula, ':')) {
                        $partes = explode(':', $valorCelula, 2);

                        if (isset($partes[1]) && trim($partes[1]) !== '') {
                            return trim($partes[1]);
                        }
                    }

                    for ($i = $indiceColuna + 1; $i <= $indiceUltimaColuna; $i++) {
                        $colunaDireita = Coordinate::stringFromColumnIndex($i);
                        $valorDireita = trim((string) $this->lerValorCelula($sheet->getCell($colunaDireita . $linha)));

                        if ($valorDireita !== '') {
                            return $valorDireita;
                        }
                    }
                }
            }
        }

        return null;
    }

    private function encontrarLinhaCabecalhoItens($sheet)
    {
        $ultimaLinha = $sheet->getHighestRow();
        $ultimaColuna = $sheet->getHighestColumn();
        $indiceUltimaColuna = Coordinate::columnIndexFromString($ultimaColuna);

        for ($linha = 1; $linha <= $ultimaLinha; $linha++) {
            $temItem = false;
            $temDescricao = false;
            $temQuantidade = false;
            $temUnidade = false;
            $temCod = false;

            for ($indiceColuna = 1; $indiceColuna <= $indiceUltimaColuna; $indiceColuna++) {
                $coluna = Coordinate::stringFromColumnIndex($indiceColuna);

                $valor = $this->normalizarTexto(
                    trim((string) $this->lerValorCelula($sheet->getCell($coluna . $linha)))
                );

                if ($valor === 'item') {
                    $temItem = true;
                }

                if ($valor === 'descricao') {
                    $temDescricao = true;
                }

                if ($valor === 'quantidade') {
                    $temQuantidade = true;
                }

                if ($valor === 'unidade' || $valor === 'und') {
                    $temUnidade = true;
                }

                if ($valor === 'cod' || $valor === 'codigo') {
                    $temCod = true;
                }
            }

            if ($temItem && $temDescricao && $temQuantidade && $temUnidade && $temCod) {
                return $linha;
            }
        }

        return null;
    }

    private function identificarColunasItens($sheet, $linhaCabecalho): array
    {
        $ultimaColuna = $sheet->getHighestColumn();
        $indiceUltimaColuna = Coordinate::columnIndexFromString($ultimaColuna);

        $colunas = [
            'item'       => null,
            'descricao'  => null,
            'quantidade' => null,
            'unidade'    => null,
            'cod'        => null,
        ];

        for ($indiceColuna = 1; $indiceColuna <= $indiceUltimaColuna; $indiceColuna++) {
            $coluna = Coordinate::stringFromColumnIndex($indiceColuna);

            $valor = $this->normalizarTexto(
                trim((string) $this->lerValorCelula($sheet->getCell($coluna . $linhaCabecalho)))
            );

            if ($valor === 'item') {
                $colunas['item'] = $coluna;
            }

            if ($valor === 'descricao') {
                $colunas['descricao'] = $coluna;
            }

            if ($valor === 'quantidade') {
                $colunas['quantidade'] = $coluna;
            }

            if ($valor === 'unidade' || $valor === 'und') {
                $colunas['unidade'] = $coluna;
            }

            if ($valor === 'cod' || $valor === 'codigo') {
                $colunas['cod'] = $coluna;
            }
        }

        return $colunas;
    }

    private function converterDataExcel($valor)
    {
        if (empty($valor)) {
            return null;
        }

        try {
            if (is_numeric($valor)) {
                return Date::excelToDateTimeObject($valor)->format('Y-m-d');
            }

            $valor = trim((string) $valor);

            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $valor)) {
                return Carbon::createFromFormat('d/m/Y', $valor)->format('Y-m-d');
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
                return $valor;
            }

            return Carbon::parse($valor)->format('Y-m-d');

        } catch (\Exception $e) {
            return null;
        }
    }

    private function normalizarTexto($texto): string
    {
        $texto = trim((string) $texto);
        $texto = mb_strtolower($texto, 'UTF-8');

        $texto = str_replace(
            ['á', 'à', 'ã', 'â', 'ä', 'é', 'è', 'ê', 'ë', 'í', 'ì', 'î', 'ï', 'ó', 'ò', 'õ', 'ô', 'ö', 'ú', 'ù', 'û', 'ü', 'ç'],
            ['a', 'a', 'a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'i', 'i', 'o', 'o', 'o', 'o', 'o', 'u', 'u', 'u', 'u', 'c'],
            $texto
        );

        $texto = str_replace(':', '', $texto);

        return trim($texto);
    }

    public function normalizarNumero($valor): float
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        if (is_numeric($valor)) {
            return (float) $valor;
        }

        $valor = trim((string) $valor);
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);

        return (float) $valor;
    }

    private function lerValorCelula($cell)
    {
        try {
            if ($cell->isFormula()) {
                $valorCache = $cell->getOldCalculatedValue();

                if ($valorCache !== null && $valorCache !== '') {
                    return $valorCache;
                }

                return '';
            }

            return $cell->getFormattedValue();

        } catch (\Exception $e) {
            try {
                return $cell->getOldCalculatedValue();
            } catch (\Exception $e2) {
                return '';
            }
        }
    }
}
