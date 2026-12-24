<?php

namespace App\Services\Orcamento;

use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Protecoes do Orcamento Executivo contra dados inconsistentes de outros modulos. SOMENTE LEITURA sobre ca, terreno_*, emp_*, fluxo:
 * nada aqui escolhe, mescla, reaponta, corrige ou apaga registro de outro modulo. Quando a origem nao e inequivoca, bloqueia e audita.
 *
 *  1. centroCusto()      - o ca_cod do empreendimento tem de ser o mesmo em todas as origens (emp, oportunidade, ativo, lancamentos da aquisicao)
 *                          e nao pode haver outro empreendimento constituido a partir da mesma oportunidade (caso 2904 x 2905).
 *  2. estruturaFisica()  - a estrutura fisica e so origem de leitura; confere consistencia interna e a configuracao de referencia
 *                          (config/orcamento.php > estrutura_referencia). Divergencia = bloqueio, nunca alteracao.
 *  3. custoTerreno()     - compara aprovacao, proposta, contrato, ativo, financeiro e o custo herdado na viabilidade; enquanto divergir,
 *                          bloqueia consolidacao economica, margem/TIR definitivas, aprovacao economica e congelamento da linha de base.
 */
class OrcIntegridadeService extends OrcBase
{
    private const TOL = 0.01;

    protected function brl($v): string
    {
        return 'R$ ' . number_format((float) $v, 2, ',', '.');
    }

    // ------------------------------------------------------------------ 1. centro de custo / empreendimento
    /** @return array{ok:bool,codigos:array,origens:array,problemas:array,definitivo:?int} */
    public function centroCusto(int $empId): array
    {
        $db = $this->db();
        $e = $this->emp($empId);
        $origens = [];
        $add = function (string $fonte, $cod, string $ref) use (&$origens) { $origens[] = ['fonte' => $fonte, 'ca_cod' => $cod === null || $cod === '' ? null : (int) $cod, 'ref' => $ref]; };
        $add('Empreendimento (emp_empreendimentos)', $e->ca_cod, $e->codigo . ' #' . $e->id);
        $op = null;
        if ($e->oportunidade_id) {
            $op = $db->table('terreno_oportunidades')->where('id', $e->oportunidade_id)->first();
            $add('Oportunidade de terreno (conclusão da aquisição)', $op->ca_cod ?? null, $op ? $op->codigo : '#' . $e->oportunidade_id);
            $at = $db->table('terreno_ativos')->where('oportunidade_id', $e->oportunidade_id)->first();
            if ($at) { $add('Ativo do terreno (terreno_ativos)', $at->ca_cod, 'ativo #' . $at->id); }
            $fids = $db->table('terreno_pagamentos')->where('oportunidade_id', $e->oportunidade_id)->whereNotNull('fluxo_id')->pluck('fluxo_id')->all();
            foreach (FluxoPonte::de($db)->titulos($fids, ['N', 'CodCa'])->groupBy('CodCa') as $ca => $grupo) { $add('Lançamentos financeiros da aquisição (fluxo.CodCa)', $ca === '' ? null : $ca, $grupo->count() . ' lançamento(s)'); }
        }
        $problemas = [];
        // outros empreendimentos constituidos a partir da mesma oportunidade (duplicidade de conversao)
        $irmaos = $e->oportunidade_id ? $db->table('emp_empreendimentos')->where('oportunidade_id', $e->oportunidade_id)->where('id', '<>', $e->id)->get(['id', 'codigo', 'ca_cod', 'status']) : collect();
        foreach ($irmaos as $i) { $add('Outro empreendimento da mesma oportunidade', $i->ca_cod, $i->codigo . ' #' . $i->id . ' (' . $i->status . ')'); }

        $cods = array_values(array_unique(array_filter(array_map(function ($o) { return $o['ca_cod']; }, $origens))));
        sort($cods);
        if (!$e->ca_cod) { $problemas[] = 'O empreendimento não tem centro de custo (ca_cod).'; }
        if (count($cods) > 1) {
            $problemas[] = 'Centros de custo divergentes entre as origens: ' . implode(' e ', $cods) . '. Nenhum foi escolhido, mesclado ou reapontado; a definição cabe a quem responde pela aquisição.';
        }
        foreach ($cods as $c) {
            if (!$db->table('ca')->where('Cod', $c)->exists()) { $problemas[] = 'O centro de custo ' . $c . ' não existe no cadastro (ca).'; }
        }
        if ($irmaos->count()) { $problemas[] = 'Há ' . $irmaos->count() . ' outro(s) empreendimento(s) constituído(s) da mesma oportunidade de terreno.'; }
        return ['ok' => !$problemas, 'codigos' => $cods, 'origens' => $origens, 'problemas' => $problemas, 'definitivo' => count($cods) === 1 && !$irmaos->count() ? $cods[0] : null];
    }

    // ------------------------------------------------------------------ 2. estrutura fisica (leitura)
    /** @return array{ok:bool,problemas:array,avisos:array,resumo:array} */
    public function estruturaFisica(int $empId): array
    {
        $db = $this->db();
        $cfg = config('orcamento.estrutura_referencia');
        $p = []; $av = [];
        $unid = $db->table('emp_unidades')->where('emp_id', $empId)->get();
        $est = $db->table('emp_estrutura')->where('emp_id', $empId)->get();
        $tips = $db->table('emp_tipologias')->where('emp_id', $empId)->get()->keyBy('id');
        $estIds = $est->pluck('id')->flip();

        $porTip = [];
        foreach ($unid as $u) {
            if (!$u->tipologia_id) { $p[] = 'Unidade ' . $u->numero . ' (emp_unidades #' . $u->id . ') sem tipologia.'; }
            elseif (!isset($tips[$u->tipologia_id])) { $p[] = 'Unidade ' . $u->numero . ' (emp_unidades #' . $u->id . ') aponta para tipologia #' . $u->tipologia_id . ' que não pertence ao empreendimento.'; }
            else { $c = $tips[$u->tipologia_id]->codigo; $porTip[$c] = ($porTip[$c] ?? 0) + 1; }
            if ($u->estrutura_id && !isset($estIds[$u->estrutura_id])) { $p[] = 'Unidade ' . $u->numero . ' (emp_unidades #' . $u->id . ') aponta para a estrutura #' . $u->estrutura_id . ' inexistente neste empreendimento.'; }
            if (abs((float) $u->area_total - ((float) $u->area_privativa + (float) $u->area_comum)) > self::TOL) { $p[] = 'Unidade ' . $u->numero . ' (emp_unidades #' . $u->id . '): área total ' . number_format((float) $u->area_total, 2, ',', '.') . ' difere de privativa + comum.'; }
        }
        foreach ($est as $s) {
            if ($s->pai_id && !isset($estIds[$s->pai_id])) { $p[] = 'Estrutura "' . $s->nome . '" (emp_estrutura #' . $s->id . ') tem pai #' . $s->pai_id . ' inexistente.'; }
        }
        foreach ($tips as $t) {
            $n = (int) ($porTip[$t->codigo] ?? 0);
            if ((int) $t->quantidade !== $n) { $p[] = 'Tipologia ' . $t->codigo . ' (emp_tipologias #' . $t->id . '): quantidade cadastrada ' . (int) $t->quantidade . ' diverge das ' . $n . ' unidade(s) vinculadas.'; }
        }
        $fr = (float) $unid->sum('fracao_ideal');
        if ($fr > 0 && abs($fr - 100) > 0.001) { $p[] = 'A soma das frações ideais das unidades é ' . number_format($fr, 6, ',', '.') . '% (esperado 100%).'; }

        $area = function (string $tipo) use ($est) { return round((float) $est->where('tipo', $tipo)->sum('area_construida'), 2); };
        $res = ['unidades' => $unid->count(), 'por_tipologia' => $porTip, 'area_privativa' => round((float) $unid->sum('area_privativa'), 2), 'garagem' => $area('GARAGEM'), 'areas_comuns' => $area('AREA_COMUM'), 'infra' => $area('INFRA')];

        // configuracao de referencia a preservar: aplica-se ao empreendimento cujo centro de custo esta entre os codigos listados
        $e = $this->emp($empId);
        $cods = array_map('intval', (array) ($cfg['aplica_ca_cod'] ?? []));
        $cc = $this->centroCusto($empId);
        if ($cfg && ($cods === [] || in_array((int) $e->ca_cod, $cods, true) || array_intersect($cc['codigos'], $cods))) {
            $cmp = function (string $rot, $atual, $ref, int $dec = 2) use (&$p) { if ($ref !== null && abs((float) $atual - (float) $ref) > ($dec ? 0.005 : 0)) { $p[] = 'Configuração divergente — ' . $rot . ': atual ' . number_format((float) $atual, $dec, ',', '.') . ', preservado ' . number_format((float) $ref, $dec, ',', '.') . '. Nada foi restaurado nem alterado.'; } };
            $cmp('unidades', $res['unidades'], $cfg['unidades'] ?? null, 0);
            foreach (($cfg['tipologias'] ?? []) as $cod => $qtd) { $cmp('tipologia ' . $cod, $porTip[$cod] ?? 0, $qtd, 0); }
            $cmp('área privativa total (m²)', $res['area_privativa'], $cfg['area_privativa'] ?? null);
            $cmp('garagem (m²)', $res['garagem'], $cfg['garagem'] ?? null);
            $cmp('áreas comuns (m²)', $res['areas_comuns'], $cfg['areas_comuns'] ?? null);
            $cmp('infraestrutura externa (m²)', $res['infra'], $cfg['infra'] ?? null);
        }
        if (!$unid->count()) { $av[] = 'O empreendimento ainda não tem unidades físicas cadastradas.'; }
        return ['ok' => !$p, 'problemas' => $p, 'avisos' => $av, 'resumo' => $res];
    }

    // ------------------------------------------------------------------ 3. custo do terreno x viabilidade
    /** @return array{ok:bool,bloqueado:bool,origens:array,divergencias:array,avisos:array} */
    public function custoTerreno(int $empId): array
    {
        $db = $this->db();
        $e = $this->emp($empId);
        $or = []; $div = []; $av = [];
        $dif = function ($a, $b) { return abs((float) $a - (float) $b) > self::TOL; };
        if (!$e->oportunidade_id) {
            return ['ok' => false, 'bloqueado' => true, 'origens' => [], 'divergencias' => ['O empreendimento não tem oportunidade de terreno de origem: o custo do terreno não pode ser conferido.'], 'avisos' => []];
        }
        $oid = (int) $e->oportunidade_id;
        $apr = $db->table('terreno_aprovacoes')->where('oportunidade_id', $oid)->where('status', 'APROVADA')->orderByDesc('id')->first();
        $prop = $db->table('terreno_propostas')->where('oportunidade_id', $oid)->where('status', 'ACEITA')->orderByDesc('rodada')->first();
        $con = $db->table('terreno_contratos')->where('oportunidade_id', $oid)->first();
        $ati = $db->table('terreno_ativos')->where('oportunidade_id', $oid)->first();
        $tipos = (array) config('terreno.tipos_preco');
        $pag = $db->table('terreno_pagamentos')->where('oportunidade_id', $oid)->where('status', 'GERADO')->get();
        $fin = null;
        if ($pag->count()) {
            $f = FluxoPonte::de($db)->titulos($pag->pluck('fluxo_id')->filter()->all(), ['N', 'Valor']);
            $mapa = $f->pluck('Valor', 'N');
            $fin = ['preco' => 0.0, 'total' => 0.0];
            foreach ($pag as $g) { $v = abs((float) ($mapa[$g->fluxo_id] ?? 0)); $fin['total'] += $v; if (in_array($g->tipo, $tipos, true)) { $fin['preco'] += $v; } }
        }
        $via = $db->table('emp_viabilidades')->where('emp_id', $empId)->orderByDesc('congelada')->orderByDesc('versao')->first();
        $viaT = $db->table('terreno_viabilidades')->where('oportunidade_id', $oid)->where('congelada', 1)->orderByDesc('versao')->first();

        $o = function (string $rot, $valor, string $fonte) use (&$or) { $or[] = ['rotulo' => $rot, 'valor' => $valor === null ? null : round((float) $valor, 2), 'fonte' => $fonte]; };
        $o('Aprovação — valor recomendado', $apr->valor_recomendado ?? null, $apr ? 'terreno_aprovacoes #' . $apr->id : 'sem aprovação');
        $o('Aprovação — valor máximo', $apr->valor_maximo ?? null, $apr ? 'terreno_aprovacoes #' . $apr->id : 'sem aprovação');
        $o('Proposta aceita', $prop->valor ?? null, $prop ? 'terreno_propostas #' . $prop->id . ' (rodada ' . $prop->rodada . ')' : 'sem proposta aceita');
        $o('Contrato', $con->valor ?? null, $con ? 'terreno_contratos #' . $con->id : 'sem contrato');
        $o('Ativo — valor de aquisição', $ati->valor_aquisicao ?? null, $ati ? 'terreno_ativos #' . $ati->id : 'sem ativo');
        $o('Ativo — valor total (com despesas)', $ati->valor_total ?? null, $ati ? 'terreno_ativos #' . $ati->id : 'sem ativo');
        $o('Financeiro — preço (sinal/parcelas)', $fin ? $fin['preco'] : null, $fin ? 'fluxo, ' . $pag->count() . ' lançamento(s) gerado(s)' : 'sem lançamentos');
        $o('Financeiro — total lançado', $fin ? $fin['total'] : null, $fin ? 'fluxo' : 'sem lançamentos');
        $o('Custo herdado na viabilidade do empreendimento', $via->custo_terreno ?? null, $via ? 'emp_viabilidades V' . $via->versao . ($via->congelada ? ' (congelada)' : ' (rascunho)') : 'sem viabilidade');
        $o('Viabilidade da compra (congelada)', $viaT->custo_terreno ?? null, $viaT ? 'terreno_viabilidades V' . $viaT->versao : 'sem viabilidade da compra');

        if (!$ati) { $div[] = 'Não há ativo de terreno (aquisição não concluída): o custo do terreno não pode ser confirmado.'; }
        if (!$con) { $div[] = 'Não há contrato de aquisição registrado.'; }
        if (!$prop) { $div[] = 'Não há proposta aceita registrada.'; }
        if ($ati && $con && $dif($ati->valor_aquisicao, $con->valor)) { $div[] = 'Ativo (' . $this->brl($ati->valor_aquisicao) . ') difere do contrato (' . $this->brl($con->valor) . ').'; }
        if ($prop && $con && $dif($prop->valor, $con->valor)) { $div[] = 'Proposta aceita (' . $this->brl($prop->valor) . ') difere do contrato (' . $this->brl($con->valor) . ').'; }
        if ($fin && $con && $dif($fin['preco'], $con->valor)) { $div[] = 'Financeiro — preço lançado (' . $this->brl($fin['preco']) . ') difere do contrato (' . $this->brl($con->valor) . ').'; }
        if ($ati && $fin && $dif($fin['total'], $ati->valor_total)) { $div[] = 'Financeiro — total lançado (' . $this->brl($fin['total']) . ') difere do valor total do ativo (' . $this->brl($ati->valor_total) . ').'; }
        if ($ati && !$fin) { $div[] = 'Não há lançamentos financeiros gerados para conferir com o ativo.'; }
        if ($apr && $con) {
            $teto = $apr->valor_maximo !== null ? (float) $apr->valor_maximo : ($apr->valor_recomendado !== null ? (float) $apr->valor_recomendado : null);
            if ($teto !== null && (float) $con->valor - $teto > self::TOL) { $div[] = 'Contrato (' . $this->brl($con->valor) . ') acima do valor aprovado (' . $this->brl($teto) . ').'; }
        } elseif (!$apr) { $div[] = 'Não há aprovação de aquisição registrada.'; }
        if ($ati && $via && $dif($via->custo_terreno, $ati->valor_total)) { $div[] = 'Custo do terreno herdado na viabilidade (' . $this->brl($via->custo_terreno) . ') difere do ativo (' . $this->brl($ati->valor_total) . ').'; }
        if (!$via) { $div[] = 'Não há viabilidade do empreendimento para comparar com o custo do terreno.'; }
        if ($ati && $viaT && $dif($viaT->custo_terreno, $ati->valor_total)) { $av[] = 'A viabilidade congelada da compra usa ' . $this->brl($viaT->custo_terreno) . ' para o terreno, diferente do ativo (' . $this->brl($ati->valor_total) . ').'; }
        return ['ok' => !$div, 'bloqueado' => (bool) $div, 'origens' => $or, 'divergencias' => $div, 'avisos' => $av];
    }

    // ------------------------------------------------------------------ guardas (bloqueiam e auditam)
    /** Registra a operacao bloqueada fora de qualquer transacao (para nao ser desfeita junto), evitando repeticao em 10 minutos. */
    private function auditar(int $empId, string $acao, array $detalhe, ?int $orcId = null): void
    {
        try {
            $db = $this->db();
            $json = json_encode($detalhe, JSON_UNESCAPED_UNICODE);
            $rep = $db->table('orc_historicos')->where('emp_id', $empId)->where('acao', mb_substr($acao, 0, 80))->where('dados_novos', $json)->where('created_at', '>=', now()->subMinutes(10))->exists();
            if (!$rep) { $this->registrar($empId, $acao, null, $detalhe, null, null, null, $orcId); }
        } catch (\Throwable $x) { /* a auditoria nao pode mascarar o bloqueio */ }
    }

    /** Bloqueia a operacao se o centro de custo/empreendimento nao for inequivoco. Chamar ANTES de abrir a transacao. */
    public function exigirCentroCusto(int $empId, string $operacao): void
    {
        $c = $this->centroCusto($empId);
        if ($c['ok']) { return; }
        $this->auditar($empId, 'BLOQUEIO CENTRO DE CUSTO', ['operacao' => $operacao, 'codigos' => $c['codigos'], 'problemas' => $c['problemas'], 'origens' => $c['origens']]);
        throw new TerrenoException(array_merge(['Operação bloqueada (' . $operacao . '): o centro de custo/empreendimento não é inequívoco.' . ($c['codigos'] ? ' Códigos encontrados: ' . implode(' e ', $c['codigos']) . '.' : '')], $c['problemas'], ['Nada foi vinculado, alterado ou corrigido. Regularize a origem (aquisição/conversão) e tente novamente.']), 409);
    }

    /** Bloqueia o vinculo com a estrutura fisica se ela estiver inconsistente ou divergir da configuracao preservada. Chamar ANTES da transacao. */
    public function exigirEstrutura(int $empId, string $operacao): void
    {
        $s = $this->estruturaFisica($empId);
        if ($s['ok']) { return; }
        $this->auditar($empId, 'BLOQUEIO ESTRUTURA FÍSICA', ['operacao' => $operacao, 'problemas' => $s['problemas'], 'resumo' => $s['resumo']]);
        throw new TerrenoException(array_merge(['Vínculo bloqueado (' . $operacao . '): a estrutura física está inconsistente. Ela é somente leitura para o orçamento e não foi alterada.'], array_slice($s['problemas'], 0, 12), count($s['problemas']) > 12 ? ['… e mais ' . (count($s['problemas']) - 12) . ' registro(s).'] : []), 409);
    }

    /** Bloqueia a consolidacao economica enquanto o custo do terreno divergir. Chamar ANTES da transacao. */
    public function exigirCustoTerreno(int $empId, string $operacao): void
    {
        $t = $this->custoTerreno($empId);
        if ($t['ok']) { return; }
        $this->auditar($empId, 'BLOQUEIO CUSTO DO TERRENO', ['operacao' => $operacao, 'divergencias' => $t['divergencias'], 'origens' => $t['origens']]);
        throw new TerrenoException(array_merge(['Operação bloqueada (' . $operacao . '): o custo do terreno diverge entre as origens.'], $t['divergencias'], ['Consolidação econômica, margem e TIR definitivas, aprovação econômica e congelamento da linha de base ficam bloqueados. Nenhum valor foi alterado.']), 409);
    }
}
