<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Cache;

/**
 * Quantitativos do orcamento: quantidade final = quantidade-base x (1 + perda%), origem rastreavel (projeto, BIM/IFC, Revit, Eberick,
 * QiBuilder, planilha, estrutura fisica, tipologia, regra parametrica ou manual), situacoes (Estimado, Em revisao, Validado,
 * Congelado, Substituido), importacao com previa, regras parametricas sobre dados reais do empreendimento e validacao/congelamento
 * em lote. Quantitativo congelado so muda por nova revisao do orcamento. Nada aqui altera cronograma, compras, contratos ou medicoes.
 */
class OrcQuantService extends OrcBase
{
    private function salvarLinha($o, int $empId, int $oid, array $in, bool $permitirCongelado = false): int
    {
        $db = $this->db();
        $cfg = config('orcamento');
        $erros = [];
        $no = $db->table('orc_eap')->where('id', (int) ($in['eap_id'] ?? 0))->where('orc_id', $oid)->first();
        if (!$no) { $erros[] = 'Informe o item da EAP.'; }
        elseif (!$no->ativo) { $erros[] = 'O item da EAP está inativo.'; }
        $desc = $this->txt($in['descricao'] ?? '', 150);
        $und = $this->txt($in['und'] ?? '', 10);
        $base = $this->num($in['qtd_base'] ?? ($in['quantidade'] ?? 0));
        $perda = $this->num($in['perda_pct'] ?? 0);
        $origem = (string) ($in['origem'] ?? '');
        $ref = ($in['referencia'] ?? '') === 'AREA_CONSTRUIDA' ? 'AREA_CONSTRUIDA' : null;
        $mem = $this->txt($in['memoria'] ?? '', 4000);
        $sit = (string) ($in['situacao'] ?? 'ESTIMADO');
        $arq = $this->txt($in['arquivo_origem'] ?? '', 255);
        if (!$desc) { $erros[] = 'Informe a descrição do quantitativo.'; }
        if (!$und) { $erros[] = 'Informe a unidade de medida.'; }
        if ($base <= 0) { $erros[] = 'A quantidade-base deve ser maior que zero.'; }
        if ($perda < 0 || $perda > 100) { $erros[] = 'A perda deve estar entre 0% e 100%.'; }
        if (!isset($cfg['origens_quantitativo'][$origem])) { $erros[] = 'Informe a origem do quantitativo.'; }
        if (!isset($cfg['situacoes_quantitativo'][$sit]) || (!$permitirCongelado && in_array($sit, ['CONGELADO', 'SUBSTITUIDO'], true))) { $erros[] = 'Situação inválida. Use Estimado, Em revisão ou Validado (o congelamento é feito em lote, após a validação).'; }
        if (!$mem || mb_strlen($mem) < $cfg['memoria_min']) { $erros[] = 'Registre a memória de cálculo (mínimo de ' . $cfg['memoria_min'] . ' caracteres).'; }
        if (in_array($origem, $cfg['origens_arquivo'], true) && !$arq) { $erros[] = 'A origem ' . ($cfg['origens_quantitativo'][$origem] ?? $origem) . ' exige o arquivo/documento de origem.'; }
        if ($no && $no->tipo !== 'SERVICO' && !$ref) { $erros[] = 'Quantitativos de custo só podem ser lançados em serviços e itens orçamentários. Itens superiores aceitam apenas quantitativo de referência (área construída).'; }
        if ($no && $no->tipo === 'SERVICO' && $ref) { $erros[] = 'A referência de área construída vale para bloco, pavimento, unidade ou área comum, não para serviço.'; }
        if ($no && $no->tipo === 'SERVICO' && $no->und && $und && OrcEapService::unidadeCanon($no->und) !== OrcEapService::unidadeCanon($und)) {
            $erros[] = 'A unidade do quantitativo (' . $und . ') diverge da unidade de medida do serviço na EAP (' . $no->und . ').';
        }
        $proj = !empty($in['projeto_id']) ? (int) $in['projeto_id'] : null;
        $ver = !empty($in['versao_id']) ? (int) $in['versao_id'] : null;
        if ($origem === 'PROJETO' && (!$proj || !$ver)) { $erros[] = 'Quantitativo de projeto exige a disciplina e a versão do projeto.'; }
        if ($proj && !$db->table('emp_projetos')->where('id', $proj)->where('emp_id', $empId)->exists()) { $erros[] = 'Disciplina não encontrada.'; }
        if ($ver && !$db->table('emp_projeto_versoes')->where('id', $ver)->where('projeto_id', (int) $proj)->exists()) { $erros[] = 'A versão informada não pertence à disciplina.'; }
        $tip = !empty($in['tipologia_id']) ? (int) $in['tipologia_id'] : null;
        if ($tip && !$db->table('emp_tipologias')->where('id', $tip)->where('emp_id', $empId)->exists()) { $erros[] = 'Tipologia não encontrada.'; }
        $loc = !empty($in['local_id']) ? (int) $in['local_id'] : null;
        if ($loc && !$db->table('orc_eap_local')->where('id', $loc)->where('orc_id', $oid)->exists()) { $erros[] = 'Local da matriz EAP × Local não encontrado.'; }
        $id = (int) ($in['id'] ?? 0);
        $ant = null;
        if ($id) {
            $ant = $db->table('orc_quantitativos')->where('id', $id)->where('orc_id', $oid)->first();
            if (!$ant) { throw new TerrenoException('Quantitativo não encontrado.', 404); }
            if ($ant->situacao === 'CONGELADO' && !$permitirCongelado) { $erros[] = 'Quantitativo congelado só pode ser alterado por uma nova revisão do orçamento.'; }
            if ($ant->situacao === 'SUBSTITUIDO') { $erros[] = 'Quantitativo substituído é histórico e não pode ser alterado.'; }
        }
        if ($erros) { throw new TerrenoException($erros); }
        $final = round($base * (1 + $perda / 100), 4);
        $dados = ['eap_id' => $no->id, 'descricao' => $desc, 'und' => $und, 'qtd_base' => round($base, 4), 'perda_pct' => round($perda, 2), 'quantidade' => $final, 'origem' => $origem, 'referencia' => $ref, 'memoria' => $mem,
            'formula' => $this->txt($in['formula'] ?? '', 500), 'arquivo_origem' => $arq, 'revisao_doc' => $this->txt($in['revisao_doc'] ?? '', 30), 'localizacao' => $this->txt($in['localizacao'] ?? '', 150),
            'projeto_id' => $proj, 'versao_id' => $ver, 'tipologia_id' => $tip, 'local_id' => $loc, 'situacao' => $sit, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'updated_at' => now(),
            'validado_por' => $sit === 'VALIDADO' ? $this->usuario() : null, 'validado_em' => $sit === 'VALIDADO' ? now() : null] + (isset($in['importacao_id']) ? ['importacao_id' => (int) $in['importacao_id']] : []);
        if ($id) { $db->table('orc_quantitativos')->where('id', $id)->update($dados); }
        else { $id = (int) $db->table('orc_quantitativos')->insertGetId($dados + ['orc_id' => $oid, 'created_at' => now()]); }
        $this->registrar($empId, $ant ? 'QUANTITATIVO ALTERADO' : 'QUANTITATIVO INCLUÍDO', $ant, $dados, null, null, null, $oid);
        return $id;
    }

    private function aposAlterar(int $empId, int $oid): void
    {
        $this->tocar($oid);
        app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
    }

    public function salvar(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $ig = app(OrcIntegridadeService::class);
        $ig->exigirCentroCusto($empId, 'lançar quantitativo');
        if (in_array((string) ($in['origem'] ?? ''), ['ESTRUTURA_FISICA', 'TIPOLOGIA', 'PARAMETRICO'], true) || !empty($in['tipologia_id']) || !empty($in['local_id'])) { $ig->exigirEstrutura($empId, 'quantitativo vinculado à estrutura física'); }
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $id = $this->salvarLinha($o, $empId, $oid, $in);
            $this->aposAlterar($empId, $oid);
            return $id;
        });
    }

    public function excluir(int $empId, int $oid, int $qid): void
    {
        $this->exigir('excluir');
        $this->tx(function () use ($empId, $oid, $qid) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $q = $this->db()->table('orc_quantitativos')->where('id', $qid)->where('orc_id', $oid)->first();
            if (!$q) { throw new TerrenoException('Quantitativo não encontrado.', 404); }
            if (in_array($q->situacao, ['CONGELADO', 'SUBSTITUIDO'], true)) { throw new TerrenoException('Quantitativo ' . mb_strtolower(config('orcamento.situacoes_quantitativo')[$q->situacao]) . ' não pode ser excluído: crie uma nova revisão do orçamento.'); }
            $this->db()->table('orc_quantitativos')->where('id', $qid)->delete();
            $this->aposAlterar($empId, $oid);
            $this->registrar($empId, 'QUANTITATIVO EXCLUÍDO', $q, null, null, null, null, $oid);
        });
    }

    /** Validacao e congelamento em lote. acao: validar | revisar | congelar. */
    public function lote(int $empId, int $oid, string $acao, array $ids): array
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($empId, $oid, $acao, $ids) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            if (!in_array($acao, ['validar', 'revisar', 'congelar'], true)) { throw new TerrenoException('Ação inválida.'); }
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (!$ids) { throw new TerrenoException('Selecione ao menos um quantitativo.'); }
            $linhas = $db->table('orc_quantitativos')->where('orc_id', $oid)->whereIn('id', $ids)->get();
            $cfg = config('orcamento');
            $ok = 0; $erros = []; $naoValidados = 0;
            foreach ($linhas as $q) {
                $rot = $q->descricao;
                if ($q->situacao === 'CONGELADO' || $q->situacao === 'SUBSTITUIDO') { $erros[] = $rot . ': já está ' . mb_strtolower($cfg['situacoes_quantitativo'][$q->situacao]) . '.'; continue; }
                if ($acao === 'revisar') { $db->table('orc_quantitativos')->where('id', $q->id)->update(['situacao' => 'EM_REVISAO', 'validado_por' => null, 'validado_em' => null, 'updated_at' => now()]); $ok++; continue; }
                $no = $db->table('orc_eap')->where('id', $q->eap_id)->first();
                $p = [];
                if (!$q->memoria || mb_strlen(trim($q->memoria)) < $cfg['memoria_min']) { $p[] = 'sem memória de cálculo'; }
                if ($no && $no->und && $q->referencia === null && OrcEapService::unidadeCanon($no->und) !== OrcEapService::unidadeCanon($q->und)) { $p[] = 'unidade diverge da EAP'; }
                if (in_array($q->origem, $cfg['origens_arquivo'], true) && !$q->arquivo_origem) { $p[] = 'sem arquivo de origem'; }
                if ($acao === 'congelar' && $q->situacao !== 'VALIDADO') { $naoValidados++; continue; }
                if ($p) { $erros[] = $rot . ': ' . implode(', ', $p) . '.'; continue; }
                if ($acao === 'validar') { $db->table('orc_quantitativos')->where('id', $q->id)->update(['situacao' => 'VALIDADO', 'validado_por' => $this->usuario(), 'validado_em' => now(), 'updated_at' => now()]); }
                else { $db->table('orc_quantitativos')->where('id', $q->id)->update(['situacao' => 'CONGELADO', 'congelado_em' => now(), 'updated_at' => now()]); }
                $ok++;
            }
            if ($ok) { $this->tocar($oid); }
            $this->registrar($empId, ['validar' => 'QUANTITATIVOS VALIDADOS', 'revisar' => 'QUANTITATIVOS ENVIADOS PARA REVISÃO', 'congelar' => 'QUANTITATIVOS CONGELADOS'][$acao], null, ['aplicados' => $ok, 'recusados' => count($erros)], null, null, null, $oid);
            $dica = $naoValidados ? $naoValidados . ' ainda não ' . ($naoValidados > 1 ? 'estão validados' : 'está validado') . ': clique em "Validar selecionados" primeiro e depois em "Congelar".' : '';
            if (!$ok) { throw new TerrenoException(array_filter(array_merge($dica ? [$dica] : ['Nenhum quantitativo foi alterado:'], array_slice($erros, 0, 5), count($erros) > 5 ? ['... e mais ' . (count($erros) - 5) . '.'] : []))); }
            return ['message' => $ok . ' quantitativo(s) atualizado(s).' . ($dica ? ' ' . $dica : '') . ($erros ? ' ' . count($erros) . ' recusado(s): ' . implode(' ', array_slice($erros, 0, 4)) : '')];
        });
    }

    // ------------------------------------------------------------------ regras parametricas (dados reais do empreendimento)
    /** Valor-base de uma regra sobre os dados cadastrados (estrutura fisica, unidades e tipologias). */
    public function regraBase(int $empId, string $regra, ?int $tipologiaId = null): array
    {
        $db = $this->db();
        $area = function (array $tipos) use ($db, $empId) { return (float) $db->table('emp_estrutura')->where('emp_id', $empId)->whereIn('tipo', $tipos)->sum('area_construida'); };
        switch ($regra) {
            case 'UNIDADES_TOTAL': return ['base' => (float) $db->table('emp_unidades')->where('emp_id', $empId)->count(), 'und' => 'UN', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'unidades físicas'];
            case 'AREA_PRIVATIVA_TOTAL': return ['base' => (float) $db->table('emp_unidades')->where('emp_id', $empId)->sum('area_privativa'), 'und' => 'M2', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'área privativa das unidades'];
            case 'AREA_CONSTRUIDA_TOTAL': return ['base' => $area(['PAVIMENTO', 'GARAGEM', 'AREA_COMUM']), 'und' => 'M2', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'área construída (pavimentos, garagem e áreas comuns)'];
            case 'AREA_GARAGEM': return ['base' => $area(['GARAGEM']), 'und' => 'M2', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'área de garagem'];
            case 'AREA_COMUM_TOTAL': return ['base' => $area(['AREA_COMUM']), 'und' => 'M2', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'áreas comuns'];
            case 'AREA_INFRA': return ['base' => $area(['INFRA']), 'und' => 'M2', 'origem' => 'ESTRUTURA_FISICA', 'rotulo' => 'infraestrutura externa'];
            case 'VERBA': return ['base' => 1.0, 'und' => 'SV', 'origem' => 'PARAMETRICO', 'rotulo' => 'verba'];
            case 'TIPOLOGIA':
                $t = $tipologiaId ? $db->table('emp_tipologias')->where('id', $tipologiaId)->where('emp_id', $empId)->first() : null;
                if (!$t) { throw new TerrenoException('Selecione a tipologia.'); }
                $n = (float) $db->table('emp_unidades')->where('emp_id', $empId)->where('tipologia_id', $t->id)->count();
                return ['base' => $n > 0 ? $n : (float) $t->quantidade, 'und' => 'UN', 'origem' => 'TIPOLOGIA', 'rotulo' => 'unidades da tipologia ' . $t->codigo];
        }
        throw new TerrenoException('Regra paramétrica inválida.');
    }

    public function regraPrevia(int $empId, array $in): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $b = $this->regraBase($empId, (string) ($in['regra'] ?? ''), !empty($in['tipologia_id']) ? (int) $in['tipologia_id'] : null);
        $fator = $this->num($in['fator'] ?? 1) ?: 1.0; $perda = $this->num($in['perda_pct'] ?? 0);
        return $b + ['base_x_fator' => round($b['base'] * $fator, 4), 'final' => round($b['base'] * $fator * (1 + $perda / 100), 4)];
    }

    /** Aplica a regra em TODOS os servicos ativos da EAP cuja unidade combina com a da regra. Quem nao combina (ou falha) e pulado. */
    public function aplicarRegraTodos(int $empId, int $oid, array $in): array
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $regra = (string) ($in['regra'] ?? '');
        $b = $this->regraBase($empId, $regra, !empty($in['tipologia_id']) ? (int) $in['tipologia_id'] : null);
        $uReg = OrcEapService::unidadeCanon($b['und']);
        $nos = $this->db()->table('orc_eap')->where('orc_id', $oid)->where('tipo', 'SERVICO')->where('ativo', 1)->orderBy('codigo')->get();
        $ok = 0; $pulados = 0; $falhas = [];
        foreach ($nos as $n) {
            $uc = OrcEapService::unidadeCanon($n->und);
            if (!$n->und || !($uc === $uReg || ($regra === 'VERBA' && in_array($uc, ['SV', 'VB'], true)))) { $pulados++; continue; }
            try { $this->aplicarRegra($empId, $oid, ['eap_id' => $n->id] + $in); $ok++; }
            catch (TerrenoException $e) { $falhas[] = $n->codigo . ': ' . (is_array($e->getMessage()) ? '' : $e->getMessage()); }
        }
        return ['ok' => $ok, 'pulados' => $pulados, 'falhas' => $falhas];
    }

    /** Cria ou atualiza (mesmo servico e mesma regra) o quantitativo calculado pela regra. Fica como Estimado. */
    public function aplicarRegra(int $empId, int $oid, array $in): int
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $ig = app(OrcIntegridadeService::class);
        $ig->exigirCentroCusto($empId, 'aplicar regra paramétrica');
        $ig->exigirEstrutura($empId, 'aplicar regra paramétrica');
        return $this->tx(function () use ($empId, $oid, $in) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $regra = (string) ($in['regra'] ?? '');
            $tip = !empty($in['tipologia_id']) ? (int) $in['tipologia_id'] : null;
            $b = $this->regraBase($empId, $regra, $tip);
            $fator = $this->num($in['fator'] ?? 1); if ($fator <= 0) { $fator = 1.0; }
            $perda = $this->num($in['perda_pct'] ?? 0);
            $no = $db->table('orc_eap')->where('id', (int) ($in['eap_id'] ?? 0))->where('orc_id', $oid)->first();
            if (!$no) { throw new TerrenoException('Informe o serviço.'); }
            if ($b['base'] <= 0) { throw new TerrenoException('A regra resultou em zero: o empreendimento não tem ' . $b['rotulo'] . ' cadastrada(o).'); }
            $tag = '[' . $regra . ($tip ? ':' . $tip : '') . ']';
            $existente = $db->table('orc_quantitativos')->where('orc_id', $oid)->where('eap_id', $no->id)->where('formula', 'like', $tag . '%')->where('situacao', '!=', 'SUBSTITUIDO')->first();
            $formula = $tag . ' ' . rtrim(rtrim(number_format($b['base'], 4, ',', '.'), '0'), ',') . ' ' . $b['rotulo'] . ' × ' . rtrim(rtrim(number_format($fator, 4, ',', '.'), '0'), ',') . ' × (1 + ' . rtrim(rtrim(number_format($perda, 2, ',', '.'), '0'), ',') . '%)';
            $dados = ['eap_id' => $no->id, 'descricao' => $this->txt($in['descricao'] ?? ($no->nome . ' — ' . config('orcamento.regras_parametricas')[$regra]), 150), 'und' => $no->und ?: $b['und'], 'qtd_base' => $b['base'] * $fator, 'perda_pct' => $perda,
                'origem' => $fator == 1.0 && $regra !== 'TIPOLOGIA' ? $b['origem'] : ($regra === 'TIPOLOGIA' && $fator == 1.0 ? 'TIPOLOGIA' : 'PARAMETRICO'), 'situacao' => 'ESTIMADO', 'formula' => $formula,
                'memoria' => 'Regra paramétrica: ' . $formula . '. Base lida do cadastro do empreendimento em ' . date('d/m/Y') . '; estimativa a validar pelo projeto.', 'tipologia_id' => $tip, 'id' => $existente ? $existente->id : 0];
            $verbaOk = $regra === 'VERBA' && in_array(OrcEapService::unidadeCanon($no->und), ['SV', 'VB'], true);
            if (!$verbaOk && $no->und && OrcEapService::unidadeCanon($no->und) !== OrcEapService::unidadeCanon($b['und'])) {
                throw new TerrenoException('A regra produz ' . $b['und'] . ' e o serviço está em ' . $no->und . '. Ajuste a unidade da EAP ou use outra regra.');
            }
            $id = $this->salvarLinha($o, $empId, $oid, $dados);
            $this->aposAlterar($empId, $oid);
            return $id;
        });
    }

    // ------------------------------------------------------------------ importacao de planilhas
    private const COLS = [
        'eap' => ['eap', 'codigo', 'codigo_eap', 'cod_eap', 'codigo eap', 'item'], 'descricao' => ['descricao', 'servico', 'servico/descricao', 'item_descricao', 'nome'],
        'local' => ['local', 'localizacao', 'pavimento', 'bloco'], 'und' => ['und', 'unidade', 'un', 'unid'], 'qtd' => ['quantidade', 'qtd', 'qtd_base', 'qtd.', 'quantidade_base'],
        'perda' => ['perda', 'perda_pct', 'perda%', 'perda (%)'], 'memoria' => ['memoria', 'memoria_calculo', 'memoria de calculo', 'observacao'], 'formula' => ['formula', 'fórmula'],
    ];

    private function lerArquivo(string $caminho, string $ext): array
    {
        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $f = \PhpOffice\PhpSpreadsheet\IOFactory::load($caminho)->getActiveSheet()->toArray(null, true, true, false);
        } else {
            $txt = (string) file_get_contents($caminho);
            if (!mb_check_encoding($txt, 'UTF-8')) { $txt = mb_convert_encoding($txt, 'UTF-8', 'ISO-8859-1'); }
            $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
            $linha1 = strtok($txt, "\n");
            $sep = substr_count($linha1, ';') >= substr_count($linha1, ',') ? ';' : (substr_count($linha1, "\t") > substr_count($linha1, ',') ? "\t" : ',');
            $f = [];
            foreach (preg_split('/\r\n|\n|\r/', $txt) as $l) { if (trim($l) !== '') { $f[] = str_getcsv($l, $sep); } }
        }
        return $f;
    }

    private function mapaColunas(array $cab): array
    {
        $m = [];
        foreach ($cab as $i => $h) {
            $h = OrcEapService::norm((string) $h);
            foreach (self::COLS as $campo => $nomes) { if (!isset($m[$campo]) && in_array($h, array_map([OrcEapService::class, 'norm'], $nomes), true)) { $m[$campo] = $i; } }
        }
        return $m;
    }

    /** Le a planilha, valida e devolve a previa (nada e gravado). Guarda as linhas por 2h para a confirmacao. */
    public function importarPrevia(int $empId, int $oid, $arquivo, string $origem, ?string $revisao): array
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $o = $this->orc($empId, $oid);
        $this->editavel($o);
        $cfg = config('orcamento');
        if (!$arquivo || !$arquivo->isValid()) { throw new TerrenoException('Envie o arquivo da planilha.'); }
        $ext = strtolower($arquivo->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'], true)) { throw new TerrenoException('Formato não aceito. Use CSV, TXT ou XLSX.'); }
        if ($arquivo->getSize() > 10 * 1024 * 1024) { throw new TerrenoException('O arquivo excede 10 MB.'); }
        if (!isset($cfg['origens_quantitativo'][$origem]) || $origem === 'PROJETO') { throw new TerrenoException('Informe a origem da planilha (planilha do projetista, BIM/IFC, Revit, Eberick, QiBuilder, estrutura física...).'); }
        try { $f = $this->lerArquivo($arquivo->getRealPath(), $ext); } catch (\Throwable $e) { throw new TerrenoException('Não foi possível ler o arquivo: ' . $e->getMessage()); }
        if (count($f) < 2) { throw new TerrenoException('A planilha está vazia.'); }
        $col = $this->mapaColunas(array_shift($f));
        foreach (['eap', 'und', 'qtd'] as $obr) { if (!isset($col[$obr])) { throw new TerrenoException('Coluna obrigatória não encontrada: ' . ['eap' => 'código EAP', 'und' => 'unidade', 'qtd' => 'quantidade'][$obr] . '. Cabeçalhos aceitos: código EAP, serviço, local, unidade, quantidade, perda, memória, fórmula.'); } }
        if (count($f) > 3000) { throw new TerrenoException('A planilha tem mais de 3.000 linhas. Divida o arquivo.'); }

        $db = $this->db();
        $nos = $db->table('orc_eap')->where('orc_id', $oid)->get();
        $porCod = $nos->keyBy(function ($n) { return mb_strtoupper($n->codigo); });
        $atual = $db->table('orc_quantitativos')->where('orc_id', $oid)->where('situacao', '!=', 'SUBSTITUIDO')->get();
        $anterior = $o->base_id ? $db->table('orc_quantitativos')->where('orc_id', $o->base_id)->where('situacao', '!=', 'SUBSTITUIDO')->get() : collect();
        $codAnt = $o->base_id ? $db->table('orc_eap')->where('orc_id', $o->base_id)->pluck('codigo', 'id')->all() : [];
        $qAnt = [];
        foreach ($anterior as $q) { $c = $codAnt[$q->eap_id] ?? null; if ($c) { $qAnt[mb_strtoupper($c)] = ($qAnt[mb_strtoupper($c)] ?? 0) + (float) $q->quantidade; } }
        $get = function ($lin, $campo) use ($col) { return isset($col[$campo]) ? trim((string) ($lin[$col[$campo]] ?? '')) : ''; };
        $linhas = []; $vistos = [];
        foreach ($f as $i => $lin) {
            if (!array_filter($lin, function ($x) { return trim((string) $x) !== ''; })) { continue; }
            $codigo = $get($lin, 'eap'); $local = $get($lin, 'local'); $und = $get($lin, 'und');
            $base = $this->num($get($lin, 'qtd')); $perda = $this->num($get($lin, 'perda'));
            $no = $porCod[mb_strtoupper($codigo)] ?? null;
            $st = 'OK'; $msg = [];
            if (!$no) { $st = 'MAPEAR'; $msg[] = 'Código ' . ($codigo ?: '(vazio)') . ' não existe na EAP — mapeie para um serviço.'; }
            elseif (!$no->ativo) { $st = 'ERRO'; $msg[] = 'Item da EAP inativo.'; }
            elseif ($no->tipo !== 'SERVICO') { $st = 'ERRO'; $msg[] = 'O item não é serviço: quantitativo de custo só em serviço.'; }
            elseif ($no->und && $und && OrcEapService::unidadeCanon($no->und) !== OrcEapService::unidadeCanon($und)) { $st = 'ERRO'; $msg[] = 'Unidade ' . $und . ' diverge da EAP (' . $no->und . ').'; }
            if ($base <= 0) { $st = 'ERRO'; $msg[] = 'Quantidade inválida.'; }
            if ($perda < 0 || $perda > 100) { $st = 'ERRO'; $msg[] = 'Perda fora de 0–100%.'; }
            if (!$und) { $st = 'ERRO'; $msg[] = 'Unidade ausente.'; }
            $chave = mb_strtoupper($codigo) . '|' . OrcEapService::norm($local);
            if (isset($vistos[$chave])) { $st = 'ERRO'; $msg[] = 'Duplicada no arquivo (mesmo item e local da linha ' . $vistos[$chave] . ').'; } else { $vistos[$chave] = $i + 2; }
            $exist = $no ? $atual->first(function ($q) use ($no, $local) { return (int) $q->eap_id === (int) $no->id && OrcEapService::norm($q->localizacao) === OrcEapService::norm($local); }) : null;
            if ($exist && $st === 'OK') {
                if ($exist->situacao === 'CONGELADO') { $st = 'ERRO'; $msg[] = 'Já existe quantitativo congelado para este item e local: só por nova revisão.'; }
                else { $st = 'SUBSTITUI'; $msg[] = 'Substitui o quantitativo existente (' . number_format((float) $exist->quantidade, 2, ',', '.') . ').'; }
            }
            $fin = round($base * (1 + $perda / 100), 4);
            $linhas[] = ['n' => $i + 2, 'codigo' => $codigo, 'eap_id' => $no ? (int) $no->id : null, 'descricao' => $get($lin, 'descricao') ?: ($no ? $no->nome : ''), 'local' => $local, 'und' => $und, 'qtd_base' => $base, 'perda' => $perda, 'final' => $fin,
                'memoria' => $get($lin, 'memoria'), 'formula' => $get($lin, 'formula'), 'status' => $st, 'msg' => $msg, 'atual' => $exist ? (float) $exist->quantidade : null,
                'anterior' => $qAnt[mb_strtoupper($codigo)] ?? null, 'dif_pct' => ($qAnt[mb_strtoupper($codigo)] ?? 0) > 0 ? round(($fin - $qAnt[mb_strtoupper($codigo)]) / $qAnt[mb_strtoupper($codigo)] * 100, 2) : null];
        }
        $token = bin2hex(random_bytes(12));
        Cache::put('orcimp:' . auth()->id() . ':' . $token, ['oid' => $oid, 'origem' => $origem, 'revisao' => $this->txt($revisao, 30), 'arquivo' => mb_substr($arquivo->getClientOriginalName(), 0, 200), 'hash' => hash_file('sha256', $arquivo->getRealPath()), 'linhas' => $linhas], now()->addHours(2));
        $c = [];
        foreach ($linhas as $l) { $c[$l['status']] = ($c[$l['status']] ?? 0) + 1; }
        return ['token' => $token, 'linhas' => $linhas, 'contagem' => $c, 'arquivo' => $arquivo->getClientOriginalName()];
    }

    /** Confirma a importacao: grava as linhas OK/SUBSTITUI e as MAPEAR resolvidas em $mapa [codigo => eap_id]. */
    public function importarAplicar(int $empId, int $oid, string $token, array $mapa): array
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        app(OrcIntegridadeService::class)->exigirCentroCusto($empId, 'importar quantitativos');
        return $this->tx(function () use ($empId, $oid, $token, $mapa) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $chave = 'orcimp:' . auth()->id() . ':' . $token;
            $imp = Cache::get($chave);
            if (!$imp || (int) $imp['oid'] !== $oid) { throw new TerrenoException('A prévia expirou. Envie a planilha novamente.'); }
            $impId = (int) $db->table('orc_quant_importacoes')->insertGetId(['orc_id' => $oid, 'origem' => $imp['origem'], 'revisao_doc' => $imp['revisao'], 'arquivo' => $imp['arquivo'], 'hash_sha256' => $imp['hash'], 'linhas' => count($imp['linhas']), 'usuario' => $this->usuario(), 'created_at' => now()]);
            $ok = 0; $pulo = [];
            $sit = in_array($imp['origem'], ['ESTRUTURA_FISICA', 'TIPOLOGIA', 'PARAMETRICO'], true) ? 'ESTIMADO' : 'EM_REVISAO';
            foreach ($imp['linhas'] as $l) {
                $eapId = $l['eap_id'];
                if ($l['status'] === 'MAPEAR') {
                    $eapId = isset($mapa[$l['codigo']]) ? (int) $mapa[$l['codigo']] : null;
                    if (!$eapId) { $pulo[] = 'Linha ' . $l['n'] . ': código ' . $l['codigo'] . ' sem mapeamento.'; continue; }
                    $no = $db->table('orc_eap')->where('id', $eapId)->where('orc_id', $oid)->first();
                    if (!$no || $no->tipo !== 'SERVICO' || !$no->ativo || ($no->und && OrcEapService::unidadeCanon($no->und) !== OrcEapService::unidadeCanon($l['und']))) { $pulo[] = 'Linha ' . $l['n'] . ': o item mapeado não é um serviço ativo com a mesma unidade.'; continue; }
                } elseif (!in_array($l['status'], ['OK', 'SUBSTITUI'], true)) { $pulo[] = 'Linha ' . $l['n'] . ': ' . implode(' ', $l['msg']); continue; }
                $existente = $db->table('orc_quantitativos')->where('orc_id', $oid)->where('eap_id', $eapId)->where('situacao', '!=', 'SUBSTITUIDO')->get()
                    ->first(function ($q) use ($l) { return OrcEapService::norm($q->localizacao) === OrcEapService::norm($l['local']); });
                if ($existente && $existente->situacao === 'CONGELADO') { $pulo[] = 'Linha ' . $l['n'] . ': quantitativo congelado.'; continue; }
                $mem = $l['memoria'] ?: 'Importado de ' . $imp['arquivo'] . ' (' . (config('orcamento.origens_quantitativo')[$imp['origem']] ?? $imp['origem']) . ($imp['revisao'] ? ', rev. ' . $imp['revisao'] : '') . '), linha ' . $l['n'] . '.';
                try {
                    $novo = $this->salvarLinha($o, $empId, $oid, ['eap_id' => $eapId, 'descricao' => $l['descricao'] ?: 'Quantitativo importado', 'und' => $l['und'], 'qtd_base' => $l['qtd_base'], 'perda_pct' => $l['perda'], 'origem' => $imp['origem'], 'situacao' => $sit, 'memoria' => $mem,
                        'formula' => $l['formula'], 'arquivo_origem' => $imp['arquivo'], 'revisao_doc' => $imp['revisao'], 'localizacao' => $l['local'], 'importacao_id' => $impId]);
                } catch (TerrenoException $e) { $pulo[] = 'Linha ' . $l['n'] . ': ' . $e->getMessage(); continue; }
                if ($existente) { $db->table('orc_quantitativos')->where('id', $existente->id)->update(['situacao' => 'SUBSTITUIDO', 'updated_at' => now()]); }
                $ok++;
            }
            $db->table('orc_quant_importacoes')->where('id', $impId)->update(['aplicadas' => $ok]);
            $this->aposAlterar($empId, $oid);
            Cache::forget($chave);
            $this->registrar($empId, 'QUANTITATIVOS IMPORTADOS', null, ['arquivo' => $imp['arquivo'], 'origem' => $imp['origem'], 'linhas' => count($imp['linhas']), 'aplicadas' => $ok, 'recusadas' => count($pulo)], null, null, null, $oid);
            return ['message' => $ok . ' quantitativo(s) importado(s) como ' . mb_strtolower(config('orcamento.situacoes_quantitativo')[$sit]) . '.' . ($pulo ? ' ' . count($pulo) . ' linha(s) não importada(s): ' . implode(' ', array_slice($pulo, 0, 3)) : '')];
        });
    }
}
