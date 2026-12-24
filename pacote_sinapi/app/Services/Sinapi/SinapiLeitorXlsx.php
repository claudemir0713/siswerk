<?php

namespace App\Services\Sinapi;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Le apenas o intervalo de linhas pedido (deteccao de cabecalho barata). */
class SinapiLinhasFiltro implements IReadFilter
{
    private $de;
    private $ate;

    public function __construct(int $de, int $ate)
    {
        $this->de = $de;
        $this->ate = $ate;
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        return $row >= $this->de && $row <= $this->ate;
    }
}

/**
 * Leitura das planilhas oficiais do SINAPI (XLSX). Detecta aba, linha de cabecalho e colunas por alias (o layout muda entre publicacoes)
 * e, quando o preco vem uma coluna por UF, usa a coluna da UF configurada (SC). Nada e gravado aqui.
 */
class SinapiLeitorXlsx
{
    const ALIAS = [
        'codigo'      => ['codigo', 'codigo_do_insumo', 'codigo_da_composicao', 'cod', 'codigo_insumo', 'codigo_composicao', 'codigo_sinapi'],
        'descricao'   => ['descricao', 'descricao_do_insumo', 'descricao_da_composicao', 'descricao_insumo', 'descricao_composicao'],
        'unidade'     => ['unidade', 'und', 'unid', 'unidade_de_medida'],
        'preco'       => ['preco', 'preco_mediano_r', 'preco_mediano', 'preco_unitario', 'custo', 'custo_total', 'valor'],
        'classe'      => ['classe', 'classificacao', 'grupo', 'origem_de_preco', 'origem_do_preco'],
        'comp_codigo' => ['codigo_da_composicao', 'codigo_composicao', 'composicao', 'comp_codigo'],
        'item_codigo' => ['codigo_do_item', 'codigo_item', 'item_codigo', 'codigo_do_insumo'],
        'item_tipo'   => ['tipo_item', 'item_tipo', 'tipo'],
        'coeficiente' => ['coeficiente', 'coef', 'quantidade'],
    ];

    private $uf;
    private $busca;

    public function __construct(?string $uf = null)
    {
        $this->uf = strtoupper($uf ?: (string) config('sinapi.uf', 'SC'));
        $this->busca = (int) config('sinapi.cabecalho_linhas_busca', 20);
    }

    private function reader()
    {
        $r = IOFactory::createReader('Xlsx');
        $r->setReadDataOnly(true);
        return $r;
    }

    public function nomesAbas(string $arq): array
    {
        return $this->reader()->listWorksheetNames($arq);
    }

    /**
     * Mapeia o arquivo: para cada regime e tipo configurado, aba + linha de cabecalho + colunas.
     * Retorna ['mapa' => [regime => [tipo => [...]]], 'abas' => [...], 'problemas' => [...]].
     */
    public function mapear(string $arq): array
    {
        $abas = $this->nomesAbas($arq);
        $mapa = [];
        $problemas = [];
        $cfg = (array) config('sinapi.abas');
        $normAbas = [];
        foreach ($abas as $a) {
            $normAbas[SinapiBase::norm($a)] = $a;
        }
        foreach ($cfg as $tipo => $porRegime) {
            foreach ($porRegime as $regime => $candidatas) {
                $aba = null;
                foreach ($candidatas as $c) {
                    foreach ($normAbas as $n => $orig) {
                        if ($n === $c || strpos($n, $c) === 0) {
                            if ($tipo === 'COEFICIENTE' && strpos($n, 'custo') !== false) {
                                continue;
                            }
                            $aba = $orig;
                            break 2;
                        }
                    }
                }
                if ($aba === null) {
                    continue;
                }
                $det = $this->detectar($arq, $aba, $tipo);
                if (isset($det['erro'])) {
                    $problemas[] = $aba . ': ' . $det['erro'];
                    continue;
                }
                $mapa[$regime][$tipo] = ['aba' => $aba] + $det;
            }
        }
        return ['mapa' => $mapa, 'abas' => $abas, 'problemas' => $problemas];
    }

    private function detectar(string $arq, string $aba, string $tipo): array
    {
        $r = $this->reader();
        $r->setLoadSheetsOnly([$aba]);
        $r->setReadFilter(new SinapiLinhasFiltro(1, $this->busca));
        $ss = $r->load($arq);
        $ws = $ss->getSheetByName($aba) ?: $ss->getActiveSheet();
        $maxCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestColumn());
        $linhas = [];
        for ($lin = 1; $lin <= $this->busca; $lin++) {
            $row = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $v = $ws->getCell([$c, $lin])->getValue();
                $row[$c] = is_scalar($v) ? trim((string) $v) : '';
            }
            $linhas[$lin] = $row;
        }
        $ss->disconnectWorksheets();
        unset($ss);

        foreach ($linhas as $lin => $row) {
            $norm = array_map(function ($v) { return SinapiBase::norm((string) $v); }, $row);
            $col = [];
            foreach (self::ALIAS as $campo => $aliases) {
                foreach ($aliases as $a) {
                    $p = array_search($a, $norm, true);
                    if ($p !== false) {
                        $col[$campo] = $p;
                        break;
                    }
                }
            }
            if ($tipo === 'COEFICIENTE') {
                if (isset($col['comp_codigo'], $col['item_codigo'], $col['coeficiente'])) {
                    return ['linha_cab' => $lin, 'colunas' => ['comp_codigo' => $col['comp_codigo'], 'item_codigo' => $col['item_codigo'], 'item_tipo' => $col['item_tipo'] ?? null, 'coeficiente' => $col['coeficiente']]];
                }
                continue;
            }
            if (!isset($col['codigo'], $col['descricao'])) {
                continue;
            }
            // preco: coluna da UF (cabecalho com a sigla, na linha ou ate 2 acima) ou coluna de preco unica
            $precoCol = null;
            for ($k = $lin; $k >= max(1, $lin - 2); $k--) {
                $p = array_search($this->uf, array_map('strtoupper', $linhas[$k]), true);
                if ($p !== false) {
                    $precoCol = $p;
                    break;
                }
            }
            if ($precoCol === null && isset($col['preco'])) {
                $precoCol = $col['preco'];
            }
            if ($precoCol === null) {
                return ['erro' => 'cabeçalho encontrado na linha ' . $lin . ', mas sem coluna de preço para ' . $this->uf];
            }
            return ['linha_cab' => $lin, 'colunas' => ['codigo' => $col['codigo'], 'descricao' => $col['descricao'], 'unidade' => $col['unidade'] ?? null, 'classe' => $col['classe'] ?? null, 'preco' => $precoCol]];
        }
        return ['erro' => 'cabeçalho não reconhecido nas primeiras ' . $this->busca . ' linhas'];
    }

    /**
     * Formulas nao sao calculadas (o valor em cache nao e confiavel): so aceitamos =HYPERLINK(destino; texto) e usamos o ULTIMO argumento,
     * que e o codigo exibido. Qualquer outra formula vira nulo (a linha e tratada como invalida).
     */
    private function valorDeFormula(string $f)
    {
        if (preg_match('/^=HYPERLINK\(.*,\s*(?:"([^"]*)"|([0-9A-Za-z._-]+))\s*\)\s*$/s', $f, $m)) {
            $v = isset($m[2]) && $m[2] !== '' ? $m[2] : ($m[1] ?? '');
            return trim($v);
        }
        return null;
    }

    /**
     * Le a aba inteira e devolve ['linhas' => [...], 'rejeitadas' => n, 'erros' => [...]] no formato canonico.
     * INSUMO/COMPOSICAO: codigo, descricao, unidade, classe, preco. COEFICIENTE: comp_codigo, item_tipo, item_codigo, coeficiente.
     */
    public function ler(string $arq, array $det, string $tipo): array
    {
        $r = $this->reader();
        $r->setLoadSheetsOnly([$det['aba']]);
        $ss = $r->load($arq);
        $ws = $ss->getSheetByName($det['aba']) ?: $ss->getActiveSheet();
        $ult = $ws->getHighestDataRow();
        $c = $det['colunas'];
        $get = function ($col, $lin) use ($ws) {
            if ($col === null) {
                return null;
            }
            $v = $ws->getCell([$col, $lin])->getValue();
            if (is_string($v) && strlen($v) > 1 && $v[0] === '=') {
                $v = $this->valorDeFormula($v);        // a CAIXA publica o codigo da composicao como =HYPERLINK(..., codigo)
            }
            return is_scalar($v) ? (is_string($v) ? trim($v) : $v) : null;
        };
        $linhas = [];
        $rej = 0;
        $erros = [];
        $vistos = [];
        $compAtual = '';
        for ($lin = $det['linha_cab'] + 1; $lin <= $ult; $lin++) {
            if ($tipo === 'COEFICIENTE') {
                $cc = (string) $get($c['comp_codigo'], $lin);
                $ic = (string) $get($c['item_codigo'], $lin);
                if ($cc !== '') {
                    $compAtual = $cc;
                }
                if ($ic === '' || $compAtual === '') {
                    continue;                                         // linha de cabecalho de composicao ou vazia
                }
                $co = SinapiBase::numero($get($c['coeficiente'], $lin));
                if ($co !== null && $co == 0) {
                    continue;                                         // coeficiente 0 (arredondado) existe nos dados oficiais: nao e erro, so nao entra
                }
                if ($co === null || $co < 0) {
                    $rej++;
                    if (count($erros) < 30) { $erros[] = 'Aba ' . $det['aba'] . ' linha ' . $lin . ': coeficiente inválido.'; }
                    continue;
                }
                $it = strtoupper(SinapiBase::norm((string) $get($c['item_tipo'], $lin)));
                $linhas[] = ['comp_codigo' => mb_substr($compAtual, 0, 20), 'item_tipo' => strpos($it, 'COMPOS') === 0 ? 'COMPOSICAO' : 'INSUMO', 'item_codigo' => mb_substr($ic, 0, 20), 'coeficiente' => round($co, 6)];
                continue;
            }
            $cod = (string) $get($c['codigo'], $lin);
            $desc = (string) $get($c['descricao'], $lin);
            if ($cod === '' && $desc === '') {
                continue;                                             // linha em branco / separador
            }
            $preco = SinapiBase::numero($get($c['preco'], $lin));
            if ($cod === '' || $desc === '' || $preco === null || $preco < 0) {
                // preco vazio na UF = item sem preco para SC: nao e erro de leitura, apenas nao entra
                if ($cod !== '' && $desc !== '' && ($get($c['preco'], $lin) === null || $get($c['preco'], $lin) === '' || $get($c['preco'], $lin) === '-')) {
                    continue;
                }
                $rej++;
                if (count($erros) < 30) { $erros[] = 'Aba ' . $det['aba'] . ' linha ' . $lin . ': código, descrição ou preço inválido.'; }
                continue;
            }
            $cod = preg_replace('/\.0+$/', '', $cod);                 // codigo numerico lido como 123.0
            if (isset($vistos[$cod])) {
                $rej++;
                if (count($erros) < 30) { $erros[] = 'Aba ' . $det['aba'] . ' linha ' . $lin . ': código ' . $cod . ' repetido.'; }
                continue;
            }
            $vistos[$cod] = true;
            $und = $get($c['unidade'], $lin);
            $cls = $get($c['classe'], $lin);
            $linhas[] = ['codigo' => mb_substr($cod, 0, 20), 'descricao' => mb_substr($desc, 0, 300), 'unidade' => $und !== null && $und !== '' ? mb_substr((string) $und, 0, 12) : null, 'classe' => $cls !== null && $cls !== '' ? mb_substr((string) $cls, 0, 60) : null, 'preco' => round((float) $preco, 4)];
        }
        $ss->disconnectWorksheets();
        unset($ss);
        return ['linhas' => $linhas, 'rejeitadas' => $rej, 'erros' => $erros];
    }
}
