<?php

namespace App\Services\Orcamento;

/**
 * Validacoes da EAP e dos quantitativos, linha a linha, com severidade (BLOQUEADOR | INFORMATIVA), onde corrigir e a proxima acao.
 * As pendencias bloqueadoras impedem submeter/congelar a linha de base (ver OrcBloqueioService, chave EAP_QUANT_VALIDACAO).
 * Pendencias que ja tem bloqueador proprio no fluxo (preco, quantitativo, vinculo fisico) aparecem aqui com 'coberta' = true
 * para nao serem contadas duas vezes.
 */
class OrcValidacaoService extends OrcBase
{
    public function avaliar($o): array
    {
        $db = $this->db();
        $cfg = config('orcamento');
        $nos = $db->table('orc_eap')->where('orc_id', $o->id)->where('ativo', 1)->get()->keyBy('id');
        $todos = $db->table('orc_eap')->where('orc_id', $o->id)->get()->keyBy('id');
        $itens = $db->table('orc_itens')->where('orc_id', $o->id)->get()->keyBy('eap_id');
        $quants = $db->table('orc_quantitativos')->where('orc_id', $o->id)->where('situacao', '!=', 'SUBSTITUIDO')->get()->groupBy('eap_id');
        $locais = $db->table('orc_eap_local')->where('orc_id', $o->id)->get()->groupBy('eap_id');
        $comps = $db->table('orc_composicoes')->get()->keyBy('id');
        $mapa = app(OrcSinapiMapaService::class);
        $conta = app(OrcEapService::class)->contagem((int) $o->id);
        $filhosAtivos = $nos->groupBy('pai_id');
        $r = [];
        $p = function ($sev, $chave, $no, $problema, $acao, $aba, $coberta = false) use (&$r) {
            $r[] = ['severidade' => $sev, 'chave' => $chave, 'eap_id' => $no ? (int) $no->id : null, 'item' => $no ? $no->codigo . ' ' . $no->nome : '—', 'problema' => $problema, 'acao' => $acao, 'aba' => $aba, 'coberta' => $coberta];
        };
        $B = 'BLOQUEADOR'; $I = 'INFORMATIVA';
        $estrutural = ['OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'];

        // duplicidade entre irmaos ativos
        foreach ($nos->groupBy('pai_id') as $pai => $irm) {
            $vistos = [];
            foreach ($irm as $n) {
                $k = OrcEapService::norm($n->nome);
                if (isset($vistos[$k])) { $p($B, 'DUPLICADO', $n, 'Duplicado de ' . $vistos[$k]->codigo . ': mesmo nome sob o mesmo pai.', 'Exclua ou inative um dos dois, ou renomeie.', 'eap'); } else { $vistos[$k] = $n; }
            }
        }
        foreach ($nos as $n) {
            if ($n->tipo !== 'SERVICO') {
                if (in_array($n->tipo, ['ETAPA'], true) && $n->natureza !== 'ATIVIDADE' && !$filhosAtivos->has($n->id)) { $p($I, 'AGRUPADOR_VAZIO', $n, 'Agrupador sem filhos.', 'Inclua subitens, aplique um modelo ou inative.', 'eap'); }
                continue;
            }
            $it = $itens[$n->id] ?? null;
            $qs = $quants[$n->id] ?? collect();
            $qtd = (float) $qs->sum('quantidade');
            // preco / composicao
            if (!$it || $it->preco_adotado === null || (float) $it->preco_adotado <= 0) { $p($B, 'SEM_COMPOSICAO', $n, 'Sem composição ou preço definido.', 'Defina composição própria, SINAPI, cotação, contrato ou valor manual justificado.', 'precos', true); }
            // quantitativo
            if ($qtd <= 0) { $p($B, 'SEM_QUANT', $n, 'Sem quantitativo.', 'Lance, importe ou gere o quantitativo (projeto, planilha, estrutura física, tipologia ou regra).', 'quant', true); }
            foreach ($qs as $q) {
                if ($n->und && OrcEapService::unidadeCanon($q->und) !== OrcEapService::unidadeCanon($n->und)) { $p($B, 'UNIDADE_QUANT', $n, 'Unidade do quantitativo (' . $q->und . ') diverge da EAP (' . $n->und . ').', 'Corrija a unidade do quantitativo ou da EAP.', 'quant'); }
                if ($q->situacao === 'EM_REVISAO') { $p($B, 'QUANT_EM_REVISAO', $n, 'Quantitativo “' . $q->descricao . '” em revisão.', 'Valide ou corrija o quantitativo.', 'quant'); }
                elseif ($q->situacao === 'ESTIMADO') { $p($I, 'QUANT_ESTIMADO', $n, 'Quantitativo “' . $q->descricao . '” é uma estimativa (' . ($cfg['origens_quantitativo'][$q->origem] ?? $q->origem) . ') ainda não validada.', 'Valide com o projeto antes de congelar.', 'quant'); }
                elseif ($q->situacao === 'VALIDADO' && $o->situacao === 'RASCUNHO') { /* pronto para congelar */ }
            }
            // unidade da composicao
            if ($it) {
                $uc = null; $origem = null;
                if ($it->fonte === 'PROPRIA' && $it->composicao_id && isset($comps[$it->composicao_id])) { $uc = $comps[$it->composicao_id]->unidade; $origem = 'composição ' . $comps[$it->composicao_id]->codigo; }
                elseif ($it->fonte === 'SINAPI' && $it->sinapi_codigo) { $uc = $mapa->unidadeSinapi($o, $it->sinapi_codigo); $origem = 'composição SINAPI ' . $it->sinapi_codigo; }
                if ($uc && $n->und && OrcEapService::unidadeCanon($uc) !== OrcEapService::unidadeCanon($n->und)) { $p($B, 'UNIDADE_COMPOSICAO', $n, 'Unidade da ' . $origem . ' (' . $uc . ') diverge da EAP (' . $n->und . ').', 'Escolha composição na mesma unidade ou corrija a unidade do serviço.', 'precos'); }
                if (in_array($it->fonte, ['SINAPI', 'PROPRIA'], true) && $it->preco_adotado !== null && !isset($conta[$n->id]) && $n->totalizacao !== 'SOMENTE_FILHOS') { $p($I, 'NAO_SOMA', $n, 'Item precificado que não entra no total: um item superior usa “valor próprio”.', 'Ajuste a totalização do item superior para evitar valor oculto.', 'eap'); }
            }
            // totalizacao
            $filhosPreco = $filhosAtivos->get($n->id, collect())->where('tipo', 'SERVICO')->count();
            if ($n->totalizacao === 'SOMENTE_FILHOS' && !$filhosPreco) { $p($B, 'TOTALIZACAO_VAZIA', $n, 'Totaliza somente os filhos, mas não tem filhos com preço: o valor do item não entra no orçamento.', 'Mude a totalização para valor próprio ou inclua os filhos.', 'eap'); }
            if ($n->totalizacao === 'PROPRIO' && $filhosPreco) { $p($I, 'FILHOS_IGNORADOS', $n, $filhosPreco . ' filho(s) precificado(s) não somam (totalização por valor próprio).', 'Use “valor próprio + filhos” ou “somente filhos” se eles devem somar.', 'eap'); }
            // vinculo fisico
            $ligado = isset($locais[$n->id]); $x = $n->pai_id ? ($todos[$n->pai_id] ?? null) : null;
            while (!$ligado && $x) { if (in_array($x->tipo, $estrutural, true) || isset($locais[$x->id])) { $ligado = true; } $x = $x->pai_id ? ($todos[$x->pai_id] ?? null) : null; }
            if (!$ligado) { $p($B, 'SEM_LOCAL', $n, 'Sem vínculo físico: não está em obra, bloco, pavimento ou área comum, nem na matriz EAP × Local.', 'Vincule o serviço a um local na aba EAP × Local.', 'local', true); }
        }
        foreach ($nos as $n) {
            if (in_array($n->tipo, $estrutural, true) && in_array($n->tipo, $cfg['eap_exige_vinculo'], true) && !$n->estrutura_id) { $p($B, 'SEM_ESTRUTURA', $n, 'Sem vínculo com a estrutura física.', 'Vincule ao cadastro de estrutura física no item da EAP.', 'eap', true); }
        }
        return $r;
    }

    /** Resumo para a tela: contagens e a proxima acao (primeiro bloqueador). */
    public function resumo(array $lista): array
    {
        $b = array_values(array_filter($lista, function ($x) { return $x['severidade'] === 'BLOQUEADOR'; }));
        return ['bloqueadores' => count($b), 'informativas' => count($lista) - count($b), 'proxima' => $b ? $b[0]['item'] . ' — ' . $b[0]['problema'] . ' ' . $b[0]['acao'] : null];
    }
}
