<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * SINAPI: importacao controlada por competencia, UF e regime (desonerado ou nao). A base importada e IMUTAVEL: nao ha
 * atualizacao nem exclusao de linhas; cada arquivo guarda nome, SHA-256, usuario, IP e data. Reimportar a mesma
 * competencia/UF/regime/tipo (ou o mesmo arquivo) e recusado. Personalizacao so por copia (composicao propria).
 * Vinculos ligam codigos SINAPI a produtos e unidades internas.
 */
class OrcSinapiService extends OrcBase
{
    private const ALIAS = [
        'codigo'      => ['codigo', 'codigo_do_insumo', 'codigo_da_composicao', 'cod', 'codigo_insumo', 'codigo_composicao', 'codigo_sinapi'],
        'descricao'   => ['descricao', 'descricao_do_insumo', 'descricao_da_composicao', 'descricao_insumo', 'descricao_composicao'],
        'unidade'     => ['unidade', 'und', 'unid', 'unidade_de_medida'],
        'preco'       => ['preco', 'preco_mediano_r', 'preco_mediano', 'preco_unitario', 'custo', 'custo_total', 'valor'],
        'classe'      => ['classe', 'classificacao', 'grupo', 'origem_de_preco'],
        'comp_codigo' => ['comp_codigo', 'codigo_da_composicao', 'codigo_composicao', 'composicao', 'codigo'],
        'item_codigo' => ['item_codigo', 'codigo_do_item', 'codigo_item', 'insumo', 'codigo_do_insumo'],
        'item_tipo'   => ['item_tipo', 'tipo_item', 'tipo'],
        'coeficiente' => ['coeficiente', 'coef', 'quantidade'],
    ];

    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        return trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
    }

    private function numero(string $v): ?float
    {
        $v = trim(str_replace(['R$', ' '], '', $v));
        if ($v === '') {
            return null;
        }
        if (strpos($v, ',') !== false) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) {
            $v = str_replace('.', '', $v);
        }
        return is_numeric($v) ? (float) $v : null;
    }

    public function competencias(): array
    {
        $r = [];
        // somente competencias PUBLICADAS aparecem para novos orcamentos (a automacao importa com publicada = 0 ate a aprovacao e publicacao)
        foreach ($this->db()->table('orc_sinapi_importacoes')->where('publicada', 1)->orderByDesc('competencia')->orderByDesc('revisao')->orderBy('uf')->orderBy('regime')->orderBy('tipo_arquivo')->get() as $i) {
            $k = $i->competencia . '|' . $i->uf . '|' . $i->regime . '|' . (int) $i->revisao;
            if (!isset($r[$k])) {
                $r[$k] = ['competencia' => $i->competencia, 'revisao' => (int) $i->revisao, 'uf' => $i->uf, 'regime' => $i->regime, 'arquivos' => []];
            }
            $r[$k]['arquivos'][] = ['id' => (int) $i->id, 'tipo_arquivo' => $i->tipo_arquivo, 'arquivo' => $i->arquivo, 'hash_sha256' => $i->hash_sha256, 'linhas' => (int) $i->linhas, 'rejeitadas' => (int) $i->rejeitadas, 'usuario' => $i->usuario, 'ip' => $i->ip, 'created_at' => (string) $i->created_at];
        }
        return array_values($r);
    }

    public function importar(int $empId, array $in, UploadedFile $arq): array
    {
        $this->exigir('importar');
        $this->empAcesso($empId);
        $cfg = config('orcamento.sinapi');
        $comp = trim((string) ($in['competencia'] ?? ''));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $comp)) {
            throw new TerrenoException('Informe a competência no formato AAAA-MM.');
        }
        $uf = strtoupper(trim((string) ($in['uf'] ?? '')));
        $regime = (string) ($in['regime'] ?? '');
        $tipo = (string) ($in['tipo_arquivo'] ?? '');
        if (!in_array($uf, $cfg['ufs_aceitas'], true)) {
            throw new TerrenoException('UF inválida.');
        }
        if (!isset($cfg['regimes'][$regime])) {
            throw new TerrenoException('Informe o regime: desonerado ou não desonerado.');
        }
        if (!isset($cfg['tipos_arquivo'][$tipo])) {
            throw new TerrenoException('Informe o conteúdo do arquivo (insumos, composições ou coeficientes).');
        }
        $ext = strtolower($arq->getClientOriginalExtension());
        if (!$arq->isValid() || !in_array($ext, $cfg['extensoes'], true)) {
            throw new TerrenoException('Arquivo inválido. Exporte a planilha do SINAPI em CSV (separador ponto e vírgula) e envie novamente.');
        }
        if ($arq->getSize() > $cfg['max_kb'] * 1024) {
            throw new TerrenoException('O arquivo excede o limite de ' . ($cfg['max_kb'] / 1024) . ' MB.');
        }
        $hash = hash_file('sha256', $arq->getRealPath());
        $db = $this->db();
        if ($x = $db->table('orc_sinapi_importacoes')->where('hash_sha256', $hash)->first()) {
            throw new TerrenoException('Este arquivo já foi importado (' . $x->competencia . '/' . $x->uf . '/' . $x->regime . '). A base SINAPI é imutável.');
        }
        if ($db->table('orc_sinapi_importacoes')->where(['competencia' => $comp, 'uf' => $uf, 'regime' => $regime, 'tipo_arquivo' => $tipo])->exists()) {
            throw new TerrenoException('Já existe importação de ' . $cfg['tipos_arquivo'][$tipo] . ' para ' . $comp . '/' . $uf . '/' . $cfg['regimes'][$regime] . '. A base SINAPI é imutável: competências importadas são preservadas e não podem ser substituídas.');
        }
        $parse = $this->ler($arq->getRealPath(), $tipo);
        if (!$parse['linhas']) {
            throw new TerrenoException(array_merge(['Nenhuma linha válida encontrada no arquivo.'], array_slice($parse['erros'], 0, 8)));
        }
        if ($parse['rejeitadas'] > max(10, count($parse['linhas']) * 0.5)) {
            throw new TerrenoException(array_merge(['Muitas linhas rejeitadas (' . $parse['rejeitadas'] . ' de ' . ($parse['rejeitadas'] + count($parse['linhas'])) . '). Confira o layout do arquivo.'], array_slice($parse['erros'], 0, 8)));
        }
        return $this->tx(function ($desfazer) use ($empId, $arq, $ext, $hash, $comp, $uf, $regime, $tipo, $parse, $db) {
            $caminho = $arq->storeAs('sinapi/' . session('base') . '/' . $comp . '_' . $uf . '_' . $regime, $tipo . '_' . bin2hex(random_bytes(6)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $iid = (int) $db->table('orc_sinapi_importacoes')->insertGetId([
                'competencia' => $comp, 'uf' => $uf, 'regime' => $regime, 'tipo_arquivo' => $tipo, 'arquivo' => mb_substr($this->nomeArquivo($arq), 0, 200), 'caminho' => $caminho, 'hash_sha256' => $hash,
                'linhas' => count($parse['linhas']), 'rejeitadas' => $parse['rejeitadas'], 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'ip' => request()->ip(),
            ]);
            $base = ['importacao_id' => $iid, 'competencia' => $comp, 'uf' => $uf, 'regime' => $regime];
            foreach (array_chunk($parse['linhas'], 400) as $bloco) {
                $db->table($tipo === 'COEFICIENTE' ? 'orc_sinapi_coef' : 'orc_sinapi_itens')->insert(array_map(function ($l) use ($base, $tipo) {
                    return $base + ($tipo === 'COEFICIENTE' ? $l : $l + ['tipo' => $tipo]);
                }, $bloco));
            }
            $this->registrar($empId, 'SINAPI IMPORTADO', null, ['competencia' => $comp, 'uf' => $uf, 'regime' => $regime, 'tipo' => $tipo, 'arquivo' => $arq->getClientOriginalName(), 'sha256' => $hash, 'linhas' => count($parse['linhas']), 'rejeitadas' => $parse['rejeitadas']]);
            return ['message' => 'SINAPI ' . $comp . '/' . $uf . ' importado: ' . count($parse['linhas']) . ' linha(s)' . ($parse['rejeitadas'] ? ', ' . $parse['rejeitadas'] . ' rejeitada(s)' : '') . '.', 'id' => $iid, 'rejeitadas' => array_slice($parse['erros'], 0, 10)];
        });
    }

    /** Le o CSV: detecta delimitador e codificacao, normaliza cabecalhos e valida cada linha. */
    private function ler(string $caminho, string $tipo): array
    {
        $f = fopen($caminho, 'r');
        $cab = null; $map = []; $linhas = []; $erros = []; $rej = 0; $vistos = []; $n = 0; $delim = ';';
        while (($raw = fgets($f)) !== false) {
            $n++;
            if ($n === 1) {
                $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
            }
            if (!mb_check_encoding($raw, 'UTF-8')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
            }
            if (trim($raw) === '') {
                continue;
            }
            if ($cab === null) {
                $delim = (substr_count($raw, ';') >= substr_count($raw, ',') && substr_count($raw, ';') >= substr_count($raw, "\t")) ? ';' : (substr_count($raw, "\t") > substr_count($raw, ',') ? "\t" : ',');
                $cab = array_map(function ($c) { return $this->norm($c); }, str_getcsv(rtrim($raw, "\r\n"), $delim));
                $need = $tipo === 'COEFICIENTE' ? ['comp_codigo', 'item_codigo', 'coeficiente'] : ['codigo', 'descricao', 'preco'];
                foreach (array_unique(array_merge($need, ['unidade', 'classe', 'item_tipo'])) as $campo) {
                    foreach (self::ALIAS[$campo] as $a) {
                        $p = array_search($a, $cab, true);
                        if ($p !== false) { $map[$campo] = $p; break; }
                    }
                }
                if ($tipo === 'COEFICIENTE' && isset($map['comp_codigo'], $map['item_codigo']) && $map['comp_codigo'] === $map['item_codigo']) {
                    $pos = array_keys($cab, 'codigo');
                    $map['comp_codigo'] = $pos[0] ?? $map['comp_codigo'];
                }
                $faltam = array_values(array_filter($need, function ($c) use ($map) { return !isset($map[$c]); }));
                if ($faltam) {
                    fclose($f);
                    throw new TerrenoException('Cabeçalho do arquivo não reconhecido. Colunas obrigatórias ausentes: ' . implode(', ', $faltam) . '. Colunas encontradas: ' . implode(', ', $cab) . '.');
                }
                continue;
            }
            $c = str_getcsv(rtrim($raw, "\r\n"), $delim);
            $g = function ($campo) use ($map, $c) { return isset($map[$campo]) ? trim((string) ($c[$map[$campo]] ?? '')) : ''; };
            if ($tipo === 'COEFICIENTE') {
                $cc = $g('comp_codigo'); $ic = $g('item_codigo'); $co = $this->numero($g('coeficiente'));
                if ($cc === '' || $ic === '' || $co === null || $co <= 0) { $rej++; if (count($erros) < 30) { $erros[] = 'Linha ' . $n . ': composição, item ou coeficiente inválido.'; } continue; }
                $it = strtoupper($g('item_tipo'));
                $linhas[] = ['comp_codigo' => mb_substr($cc, 0, 20), 'item_tipo' => in_array($it, ['INSUMO', 'COMPOSICAO'], true) ? $it : 'INSUMO', 'item_codigo' => mb_substr($ic, 0, 20), 'coeficiente' => round($co, 6)];
                continue;
            }
            $cod = $g('codigo'); $desc = $g('descricao'); $preco = $this->numero($g('preco'));
            if ($cod === '' || $desc === '' || $preco === null || $preco < 0) { $rej++; if (count($erros) < 30) { $erros[] = 'Linha ' . $n . ': código, descrição ou preço inválido.'; } continue; }
            if (isset($vistos[$cod])) { $rej++; if (count($erros) < 30) { $erros[] = 'Linha ' . $n . ': código ' . $cod . ' repetido no arquivo.'; } continue; }
            $vistos[$cod] = true;
            $linhas[] = ['codigo' => mb_substr($cod, 0, 20), 'descricao' => mb_substr($desc, 0, 300), 'unidade' => $g('unidade') !== '' ? mb_substr($g('unidade'), 0, 12) : null, 'classe' => $g('classe') !== '' ? mb_substr($g('classe'), 0, 60) : null, 'preco' => round($preco, 4)];
        }
        fclose($f);
        if ($cab === null) {
            throw new TerrenoException('O arquivo está vazio.');
        }
        return ['linhas' => $linhas, 'rejeitadas' => $rej, 'erros' => $erros];
    }

    public function buscar(string $q, string $tipo, ?string $competencia, ?string $uf, ?string $regime, ?int $revisao = null): array
    {
        $this->exigir('visualizar');
        $q = trim($q);
        if (mb_strlen($q) < 2 || !$competencia) {
            return [];
        }
        $uf = $uf ?: 'SC';
        $regime = $regime ?: 'NAO_DESONERADO';
        $revisao = $revisao ?? (\App\Services\Sinapi\SinapiImportacaoService::revisaoVigente($this->db(), $competencia, $uf, $regime) ?? 0);
        $qb = $this->db()->table('orc_sinapi_itens')->where('competencia', $competencia)->where('uf', $uf)->where('regime', $regime)->where('revisao', $revisao)->where('tipo', $tipo);
        $qb->where(function ($w) use ($q) { $w->where('codigo', 'like', $q . '%')->orWhere('descricao', 'like', '%' . $q . '%'); });
        return $qb->orderBy('codigo')->limit(30)->get(['codigo', 'descricao', 'unidade', 'preco'])->all();
    }

    /** Estrutura SINAPI de uma composicao (para copia). */
    public function estruturaComposicao(string $comp, string $uf, string $regime, string $codigo, ?int $revisao = null): array
    {
        $db = $this->db();
        $revisao = $revisao ?? (\App\Services\Sinapi\SinapiImportacaoService::revisaoVigente($db, $comp, $uf, $regime) ?? 0);
        $cab = $db->table('orc_sinapi_itens')->where(['competencia' => $comp, 'uf' => $uf, 'regime' => $regime, 'revisao' => $revisao, 'tipo' => 'COMPOSICAO', 'codigo' => $codigo])->first();
        if (!$cab) {
            throw new TerrenoException('A composição SINAPI ' . $codigo . ' não existe na competência ' . $comp . '/' . $uf . '.');
        }
        $linhas = $db->table('orc_sinapi_coef')->where(['competencia' => $comp, 'uf' => $uf, 'regime' => $regime, 'revisao' => $revisao, 'comp_codigo' => $codigo])->get();
        return ['cab' => $cab, 'linhas' => $linhas, 'revisao' => $revisao];
    }

    // ------------------------------------------------------------------ vinculos
    public function salvarVinculo(int $empId, array $in): int
    {
        $this->exigir('precificar');
        $this->empAcesso($empId);
        $tipo = ($in['sinapi_tipo'] ?? 'INSUMO') === 'COMPOSICAO' ? 'COMPOSICAO' : 'INSUMO';
        $cod = $this->txt($in['sinapi_codigo'] ?? '', 20);
        if (!$cod) {
            throw new TerrenoException('Informe o código SINAPI.');
        }
        $disp = !empty($in['dispensado']) ? 1 : 0;
        $tipoInt = in_array($in['tipo_interno'] ?? 'PRODUTO', ['PRODUTO', 'SERVICO', 'UNIDADE'], true) ? ($in['tipo_interno'] ?? 'PRODUTO') : 'PRODUTO';
        $prod = !empty($in['prod_id']) ? (int) $in['prod_id'] : null;
        $und = $this->txt($in['unidade_interna'] ?? '', 10);
        $fator = $this->num($in['fator'] ?? 1) ?: 1.0;
        $erros = [];
        if ($prod && !$this->db()->table('prod')->where('Id', $prod)->exists()) {
            $erros[] = 'Produto não encontrado no cadastro.';
        }
        if (!$disp && !$prod && !$und) {
            $erros[] = 'Informe o produto ou a unidade interna (ou marque "dispensar vínculo").';
        }
        if ($fator <= 0) {
            $erros[] = 'O fator de conversão deve ser maior que zero.';
        }
        if ($erros) {
            throw new TerrenoException($erros);
        }
        return $this->tx(function () use ($empId, $tipo, $cod, $tipoInt, $prod, $und, $fator, $disp, $in) {
            $db = $this->db();
            $dados = ['tipo_interno' => $tipoInt, 'prod_id' => $prod, 'unidade_interna' => $und, 'fator' => $fator, 'dispensado' => $disp, 'observacao' => $this->txt($in['observacao'] ?? '', 200), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now()];
            $ant = $db->table('orc_vinculos')->where(['sinapi_tipo' => $tipo, 'sinapi_codigo' => $cod])->first();
            if ($ant) {
                $db->table('orc_vinculos')->where('id', $ant->id)->update($dados);
                $id = (int) $ant->id;
            } else {
                $id = (int) $db->table('orc_vinculos')->insertGetId($dados + ['sinapi_tipo' => $tipo, 'sinapi_codigo' => $cod, 'created_at' => now()]);
            }
            $this->registrar($empId, $ant ? 'VÍNCULO SINAPI ALTERADO' : 'VÍNCULO SINAPI CRIADO', $ant, $dados + ['sinapi_tipo' => $tipo, 'sinapi_codigo' => $cod]);
            return $id;
        });
    }

    public function excluirVinculo(int $empId, int $vid): void
    {
        $this->exigir('excluir');
        $this->empAcesso($empId);
        $this->tx(function () use ($empId, $vid) {
            $v = $this->db()->table('orc_vinculos')->where('id', $vid)->first();
            if (!$v) {
                throw new TerrenoException('Vínculo não encontrado.', 404);
            }
            $this->db()->table('orc_vinculos')->where('id', $vid)->delete();
            $this->registrar($empId, 'VÍNCULO SINAPI EXCLUÍDO', $v);
        });
    }

    public function vinculos(): array
    {
        return $this->db()->table('orc_vinculos as v')->leftJoin('prod as p', 'p.Id', '=', 'v.prod_id')->orderBy('v.sinapi_codigo')->limit(500)
            ->get(['v.*', 'p.descricao as produto'])->all();
    }

    public function buscarProdutos(string $q): array
    {
        $this->exigir('visualizar');
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        return $this->db()->table('prod')->where(function ($w) use ($q) { $w->where('descricao', 'like', '%' . $q . '%')->orWhere('Id', is_numeric($q) ? (int) $q : -1); })->orderBy('descricao')->limit(30)->get(['Id', 'descricao', 'und'])->all();
    }
}
