<?php

namespace App\Services\Comercial;

/**
 * Leitura para a tela: painel por empreendimento, espelho de vendas (bloco > pavimento > unidade) e detalhe da area de
 * trabalho (tabelas, regras, itens, complementos, historico). Os precos do espelho vem da tabela vigente (ou, sem vigente,
 * da ultima versao publicada ou em andamento, marcada como "sem tabela vigente").
 */
class ComConsultaService extends ComBase
{
    public function espelho(int $empId): array
    {
        $db = $this->db();
        app(ComUnidadeService::class)->sincronizar($empId);
        $unid = $db->table('emp_unidades as u')->join('com_unidades as c', 'c.unidade_id', '=', 'u.id')->leftJoin('emp_tipologias as t', 't.id', '=', 'u.tipologia_id')->where('u.emp_id', $empId)
            ->orderByRaw('CAST(u.numero AS UNSIGNED), u.numero')->get(['u.*', 'c.situacao as sit', 'c.motivo', 'c.vista', 'c.diferenciais', 'c.versao as cversao', 'c.updated_at as csit_em', 'c.usuario as csit_por', 't.codigo as tip_codigo', 't.descricao as tip_desc']);
        $est = $db->table('emp_estrutura')->where('emp_id', $empId)->get()->keyBy('id');
        $vig = app(ComTabelaService::class)->vigente($empId);
        $ref = $vig ?: $db->table('com_tabelas')->where('emp_id', $empId)->whereIn('situacao', ['PUBLICADA', 'APROVADA', 'EM_ANALISE', 'RASCUNHO'])->orderByDesc('versao')->first();
        $itens = $ref ? $db->table('com_tabela_itens')->where('tabela_id', $ref->id)->get()->keyBy('unidade_id') : collect();
        $r = [];
        foreach ($unid as $u) {
            $pav = $u->estrutura_id ? ($est[$u->estrutura_id] ?? null) : null;
            $blo = $pav && $pav->pai_id ? ($est[$pav->pai_id] ?? null) : null;
            if ($pav && $pav->tipo === 'BLOCO') { $blo = $pav; $pav = null; }
            $it = $itens[$u->id] ?? null;
            $r[] = ['id' => (int) $u->id, 'numero' => $u->numero, 'bloco_id' => $blo ? (int) $blo->id : 0, 'bloco' => $blo ? $blo->nome : 'Sem bloco', 'pavimento' => $pav ? $pav->nome : '—', 'pavimento_ordem' => $pav ? (int) $pav->ordem : 0,
                'tipologia' => $u->tip_codigo, 'tipologia_desc' => $u->tip_desc, 'area_privativa' => (float) $u->area_privativa, 'area_comum' => (float) $u->area_comum, 'area_total' => (float) $u->area_total, 'fracao_ideal' => (float) $u->fracao_ideal,
                'quartos' => (int) $u->quartos, 'suites' => (int) $u->suites, 'vagas' => (int) $u->vagas, 'vaga_ident' => $u->vaga_ident, 'posicao_solar' => $u->posicao_solar, 'vista' => $u->vista, 'diferenciais' => $u->diferenciais,
                'planta' => $u->planta_nome, 'situacao' => $u->sit, 'motivo' => $u->motivo, 'versao' => (int) $u->cversao, 'situacao_em' => (string) $u->csit_em, 'situacao_por' => $u->csit_por,
                'preco' => $it ? (float) $it->preco_final : null, 'custo' => $it ? (float) $it->custo_estimado : null, 'margem' => $it ? $it->margem_pct : null];
        }
        return ['unidades' => $r, 'tabela_ref' => $ref ? ['id' => (int) $ref->id, 'versao' => (int) $ref->versao, 'situacao' => $ref->situacao, 'vigente' => (bool) $vig] : null];
    }

    public function unidade(int $empId, int $unidadeId): array
    {
        $this->exigir('visualizar');
        $this->empAcesso($empId);
        $db = $this->db();
        $e = collect($this->espelho($empId)['unidades'])->firstWhere('id', $unidadeId);
        if (!$e) { return ['unidade' => null]; }
        return ['unidade' => $e, 'bloqueios' => app(ComUnidadeService::class)->bloqueios($empId, $unidadeId),
            'historico' => $db->table('com_historicos')->where('emp_id', $empId)->where('entidade', 'UNIDADE')->where('entidade_id', $unidadeId)->orderByDesc('id')->limit(100)->get()->all(),
            'complementos' => $db->table('com_complementos')->where('emp_id', $empId)->where('unidade_id', $unidadeId)->get()->all()];
    }

    private function kpis(array $unidades, $tabela): array
    {
        $k = ['unidades' => count($unidades), 'situacoes' => [], 'vgv_total' => 0.0, 'vgv_disponivel' => 0.0, 'vgv_reservado' => 0.0, 'vgv_vendido' => 0.0, 'vendidas_qtd' => 0, 'margem_media' => null, 'ticket_medio' => null, 'sem_preco' => 0];
        $m = []; $sv = 0.0;
        foreach (array_keys(config('comercial.situacoes_unidade')) as $s) { $k['situacoes'][$s] = 0; }
        foreach ($unidades as $u) {
            $k['situacoes'][$u['situacao']]++;
            $p = (float) ($u['preco'] ?? 0);
            if ($p <= 0) { $k['sem_preco']++; }
            $k['vgv_total'] += $p;
            if ($u['situacao'] === 'DISPONIVEL') { $k['vgv_disponivel'] += $p; }
            elseif (in_array($u['situacao'], ['RESERVADA', 'EM_PROPOSTA'], true)) { $k['vgv_reservado'] += $p; }
            elseif (in_array($u['situacao'], ['VENDIDA', 'PERMUTADA'], true)) { $k['vgv_vendido'] += $p; $k['vendidas_qtd']++; $sv += $p; }
            if ($u['margem'] !== null) { $m[] = (float) $u['margem']; }
        }
        if ($m) { $k['margem_media'] = round(array_sum($m) / count($m), 2); }
        if ($k['vendidas_qtd']) { $k['ticket_medio'] = round($sv / $k['vendidas_qtd'], 2); }
        return $k;
    }

    public function painel(): array
    {
        $this->exigir('visualizar');
        $db = $this->db();
        $permitidos = ComPermissao::empreendimentos();
        $q = $db->table('emp_empreendimentos')->orderBy('codigo');
        if ($permitidos !== null) { $q->whereIn('id', $permitidos ?: [0]); }
        $lista = [];
        foreach ($q->get() as $e) {
            if (!$db->table('emp_unidades')->where('emp_id', $e->id)->exists()) { continue; }
            $esp = $this->espelho((int) $e->id);
            $e->liberado = $this->liberadoComercial((int) $e->id);
            $e->tabela = $esp['tabela_ref'];
            $e->k = $this->kpis($esp['unidades'], $esp['tabela_ref']);
            $lista[] = $e;
        }
        return $lista;
    }

    public function indicadores(array $lista): array
    {
        $i = ['empreendimentos' => count($lista), 'vgv_total' => 0.0, 'vgv_vendido' => 0.0, 'disponiveis' => 0, 'bloqueadas' => 0, 'sem_preco' => 0];
        foreach ($lista as $e) {
            $i['vgv_total'] += $e->k['vgv_total']; $i['vgv_vendido'] += $e->k['vgv_vendido']; $i['disponiveis'] += $e->k['situacoes']['DISPONIVEL'];
            $i['bloqueadas'] += $e->k['situacoes']['BLOQ_COMERCIAL'] + $e->k['situacoes']['BLOQ_TECNICO']; $i['sem_preco'] += $e->k['sem_preco'];
        }
        return $i;
    }

    public function detalhe(int $empId, ?int $tid = null): array
    {
        $this->exigir('visualizar');
        $e = $this->empAcesso($empId);
        $db = $this->db();
        $esp = $this->espelho($empId);
        $tabelas = $db->table('com_tabelas')->where('emp_id', $empId)->orderBy('finalidade')->orderByDesc('versao')->get(['id', 'finalidade', 'versao', 'situacao', 'vigencia_ini', 'vigencia_fim', 'vgv', 'justificativa', 'usuario', 'created_at', 'aprovado_por', 'aprovado_em', 'publicado_em', 'base_id'])->all();
        $vig = app(ComTabelaService::class)->vigente($empId);
        $sel = $tid ?: ($vig ? (int) $vig->id : ($tabelas ? (int) $tabelas[0]->id : null));
        $t = $sel ? $db->table('com_tabelas')->where('id', $sel)->where('emp_id', $empId)->first() : null;
        $out = [
            'empreendimento' => ['id' => (int) $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco, 'status' => $e->status, 'preco_m2' => (float) $e->preco_m2, 'margem_minima' => (float) $e->margem_minima],
            'permissoes' => ComPermissao::todas(), 'limite_alcada' => ComPermissao::limite('aprovar'), 'hoje' => date('Y-m-d'), 'liberado' => $this->liberadoComercial($empId),
            'espelho' => $esp['unidades'], 'tabela_ref' => $esp['tabela_ref'], 'kpis' => $this->kpis($esp['unidades'], $esp['tabela_ref']), 'tabelas' => $tabelas, 'vigente' => $vig ? (int) $vig->id : null,
            'complementos' => app(ComUnidadeService::class)->complementos($empId),
            'estrutura' => $db->table('emp_estrutura')->where('emp_id', $empId)->orderBy('ordem')->orderBy('id')->get(['id', 'pai_id', 'tipo', 'nome'])->all(),
            'orcamentos' => $db->table('orc_orcamentos')->where('emp_id', $empId)->whereIn('situacao', ['APROVADO', 'SUPERADO'])->orderByDesc('versao')->get(['id', 'versao', 'situacao', 'total'])->all(),
            'historico' => $db->table('com_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(200)->get()->all(), 'tabela' => null,
        ];
        $verCrm = ComPermissao::pode('crm') || ComPermissao::pode('propor') || ComPermissao::pode('aprovar_proposta');
        $out['crm'] = ['leads' => [], 'oportunidades' => []]; $out['propostas'] = []; $out['conversao'] = ['canal' => [], 'corretor' => [], 'etapa' => []]; $out['alcadas'] = []; $out['usuarios'] = [];
        if ($verCrm) {
            $out['crm'] = app(ComCrmService::class)->listar($empId);
            $out['conversao'] = app(ComCrmService::class)->conversao($empId);
            $out['propostas'] = app(ComPropostaService::class)->listar($empId);
            $out['alcadas'] = app(ComAlcadaService::class)->listar($empId);
            $out['usuarios'] = app(ComAlcadaService::class)->nomesUsuarios();
        }
        $out['reservas'] = $verCrm ? app(ComReservaService::class)->listar($empId) : [];
        $rv = $out['reservas'];
        $out['kpis']['reservas_ativas'] = count(array_filter($rv, function ($x) { return in_array($x->situacao, ['ATIVA', 'EM_ANALISE', 'APROVADA'], true); }));
        $out['kpis']['reservas_vencendo'] = count(array_filter($rv, function ($x) { return in_array($x->situacao, ['ATIVA', 'EM_ANALISE', 'APROVADA'], true) && strtotime($x->vencimento) <= time() + 172800; }));
        $out['kpis']['sinal_recebido'] = round(array_sum(array_map(function ($x) { return in_array($x->situacao, ['ATIVA', 'EM_ANALISE', 'APROVADA'], true) ? (float) $x->sinal_recebido : 0; }, $rv)), 2);
        $out['contratos'] = $verCrm ? app(ComContratoService::class)->listar($empId) : [];
        $out['recebiveis'] = $verCrm ? app(ComRecebivelService::class)->listar($empId) : [];
        $out['kpis']['contratos_aguardando'] = count(array_filter($out['contratos'], function ($x) { return $x->situacao === 'AGUARDANDO_ASSINATURA'; }));
        $out['kpis']['contratos_ativos'] = count(array_filter($out['contratos'], function ($x) { return $x->situacao === 'ATIVO'; }));
        $ab = array_filter($out['recebiveis'], function ($x) { return $x->situacao === 'ABERTA'; });
        $out['kpis']['receber_total'] = round(array_sum(array_map(function ($x) { return (float) $x->valor_original - (float) $x->valor_recebido; }, $ab)), 2);
        $out['kpis']['receber_30d'] = round(array_sum(array_map(function ($x) { return $x->vencimento && $x->vencimento <= date('Y-m-d', strtotime('+30 days')) ? (float) $x->valor_original - (float) $x->valor_recebido : 0; }, $ab)), 2);
        $out['complementos_livres'] = array_values(array_filter($out['complementos'], function ($x) { return $x->situacao === 'DISPONIVEL'; }));
        $out['indices'] = $verCrm ? app(ComIndiceService::class)->listar() : [];
        $out['reajuste'] = $verCrm ? app(ComReajusteService::class)->listar($empId) : ['regras' => [], 'eventos' => [], 'calculos' => []];
        $out['reajuste_pendencias'] = $verCrm ? app(ComReajusteService::class)->pendencias($empId) : [];
        $out['kpis']['reajustes_pendentes'] = count($out['reajuste_pendencias']);
        $rg = $verCrm ? app(ComRenegociacaoService::class)->listar($empId) : ['lista' => [], 'elegiveis' => []];
        $out['renegociacoes'] = $rg['lista']; $out['reneg_elegiveis'] = $rg['elegiveis'];
        $out['kpis']['renegociacoes_andamento'] = count(array_filter($rg['lista'], function ($x) { return in_array($x->situacao, ['SIMULADA', 'AGUARDA_APROVACAO', 'APROVADA'], true); }));
        $verFin = ComPermissao::pode('carteira') || ComPermissao::pode('comissionar') || ComPermissao::pode('aprovar_comissao') || ComPermissao::pode('pagar_comissao') || ComPermissao::pode('relatorios');
        $out['carteira'] = app(ComCarteiraService::class)->carteira($empId);
        $out['comissoes'] = $verFin ? app(ComComissaoService::class)->listar($empId) : [];
        $out['kpis']['carteira_vencida'] = $out['carteira']['totais']['vencido'] ?? 0; $out['kpis']['carteira_saldo'] = $out['carteira']['totais']['saldo'] ?? 0;
        $out['kpis']['comissao_a_pagar'] = round(array_sum(array_map(function ($x) { return $x->posicao['liberado'] - $x->posicao['pago']; }, $out['comissoes'])), 2);
        $out['permutas'] = $verCrm ? app(ComPermutaService::class)->listar($empId) : [];
        $out['kpis']['permutas_andamento'] = count(array_filter($out['permutas'], function ($x) { return !in_array($x->situacao, ['LIQUIDADA', 'RECUSADA', 'CANCELADA'], true); }));
        $out['kpis']['permutas_aprovadas_valor'] = round(array_sum(array_map(function ($x) { return in_array($x->situacao, ['APROVADA', 'TRANSFERENCIA', 'RECEBIDA', 'LIQUIDADA'], true) ? (float) $x->valor_aprovado : 0; }, $out['permutas'])), 2);
        $pp = $out['propostas'];
        $out['kpis']['propostas_abertas'] = count(array_filter($pp, function ($p) { return in_array($p->situacao, ['CALCULADA', 'ENVIADA', 'EM_APROVACAO', 'APROVADA'], true); }));
        $out['kpis']['propostas_aprovacao'] = count(array_filter($pp, function ($p) { return $p->situacao === 'EM_APROVACAO'; }));
        $out['kpis']['propostas_vencendo'] = count(array_filter($pp, function ($p) { return in_array($p->situacao, ['ENVIADA', 'EM_APROVACAO', 'APROVADA'], true) && $p->validade <= date('Y-m-d', strtotime('+2 days')); }));
        $d = array_values(array_filter($pp, function ($p) { return in_array($p->situacao, ['ENVIADA', 'EM_APROVACAO', 'APROVADA', 'CONVERTIDA'], true) && (float) $p->desconto_pct > 0; }));
        $out['kpis']['desconto_medio'] = $d ? round(array_sum(array_map(function ($p) { return (float) $p->desconto_pct; }, $d)) / count($d), 2) : null;
        $out['kpis']['oportunidades'] = count($out['crm']['oportunidades']);
        $out['config_tabela'] = $vig ? ['id' => (int) $vig->id, 'versao' => (int) $vig->versao, 'comissao_pct' => (float) $vig->comissao_pct, 'desconto_max_pct' => (float) $vig->desconto_max_pct, 'margem_minima' => (float) $vig->margem_minima, 'entrada_min_pct' => (float) $vig->entrada_min_pct,
            'condicoes' => $vig->condicoes ? json_decode($vig->condicoes, true) : null, 'indices' => $vig->indices ? json_decode($vig->indices, true) : null] : null;
        $out['conclusao_prevista'] = $e->conclusao_prevista;
        if ($t) {
            $srv = app(ComTabelaService::class);
            $itens = $db->table('com_tabela_itens as i')->join('emp_unidades as u', 'u.id', '=', 'i.unidade_id')->where('i.tabela_id', $t->id)->orderByRaw('CAST(u.numero AS UNSIGNED), u.numero')->get(['i.*', 'u.numero']);
            foreach ($itens as $i) { $i->calculo = $i->calculo ? json_decode($i->calculo, true) : null; }
            $bloq = $srv->avaliar($t);
            $t->condicoes = $t->condicoes ? json_decode($t->condicoes, true) : null;
            $t->indices = $t->indices ? json_decode($t->indices, true) : null;
            $out['tabela'] = $t;
            $out['regras'] = $db->table('com_tabela_regras')->where('tabela_id', $t->id)->orderBy('id')->get()->all();
            $out['itens'] = $itens->all();
            $out['bloqueadores'] = $bloq;
            $out['integridade'] = in_array($t->situacao, ['EM_ANALISE', 'APROVADA', 'PUBLICADA', 'ENCERRADA', 'SUBSTITUIDA'], true) && $t->hash_conteudo ? ($srv->hashConteudo((int) $t->id) === $t->hash_conteudo) : null;
        }
        return $out;
    }
}
