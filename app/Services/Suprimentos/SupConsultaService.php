<?php

namespace App\Services\Suprimentos;

/** Consultas somente leitura do módulo: painel de empreendimentos e detalhe (plano, solicitações e histórico). */
class SupConsultaService extends SupBase
{
    public function painel(): array
    {
        $db = $this->db(); $emps = SupPermissao::empreendimentos();
        $q = $db->table('emp_empreendimentos')->orderBy('codigo');
        if ($emps !== null) { $q->whereIn('id', $emps ?: [0]); }
        $lista = $q->get(['id', 'codigo', 'nome', 'status']);
        $pl = app(SupPlanoService::class);
        foreach ($lista as $e) {
            $o = $pl->orcamentoReferencia((int) $e->id);
            $p = $db->table('sup_planos')->where('emp_id', $e->id)->where('situacao', 'VIGENTE')->first();
            $e->orcamento = $o ? ['id' => (int) $o->id, 'versao' => (int) $o->versao] : null;
            $e->plano = $p ? ['versao' => (int) $p->versao, 'itens' => (int) $p->itens_qtd, 'total' => (float) $p->total_estimado, 'orc_versao' => (int) $p->orc_versao] : null;
            $e->desatualizado = $o && $p && ((int) $o->id !== (int) $p->orc_id);
            $e->solicitacoes = (int) $db->table('sup_solicitacoes')->where('emp_id', $e->id)->where('situacao', 'ATIVA')->count();
        }
        return $lista->all();
    }

    public function indicadores(array $lista): array
    {
        $k = ['empreendimentos' => count($lista), 'com_plano' => 0, 'total_plano' => 0.0, 'solicitacoes' => 0, 'sem_plano' => 0];
        foreach ($lista as $e) { if ($e->plano) { $k['com_plano']++; $k['total_plano'] += $e->plano['total']; } elseif ($e->orcamento) { $k['sem_plano']++; } $k['solicitacoes'] += $e->solicitacoes; }
        return $k;
    }

    public function detalhe(int $empId): array
    {
        $this->exigir('visualizar');
        $e = $this->empAcesso($empId);
        $db = $this->db(); $pl = app(SupPlanoService::class);
        $o = $pl->orcamentoReferencia($empId);
        $planos = $pl->listar($empId);
        $vig = null; foreach ($planos as $p) { if ($p->situacao === 'VIGENTE') { $vig = $p; break; } }
        $sol = app(SupSolicitacaoService::class)->listar($empId);
        $cot = app(SupCotacaoService::class)->listar($empId);
        $ped = app(SupPedidoService::class);
        $contratos = app(SupContratoService::class)->listar($empId);
        $fin = app(SupFinanceiroService::class)->painel($empId);
        $fq = app(SupFornecedorService::class)->listar($empId);
        $pedidos = $ped->listar($empId); $ctrl = $ped->controle($empId);
        $k = ['itens' => 0, 'valor_plano' => 0.0, 'valor_solicitado' => 0.0, 'com_saldo' => 0, 'sem_produto' => 0, 'contratacoes' => 0, 'solicitacoes_ativas' => count(array_filter($sol, function ($s) { return $s->situacao === 'ATIVA'; })), 'cotacoes_abertas' => count(array_filter($cot, function ($c) { return in_array($c->situacao, config('suprimentos.cotacoes_vivas'), true); })), 'cotacoes_adjudicadas' => count(array_filter($cot, function ($c) { return $c->situacao === 'ADJUDICADA'; })), 'pedidos_ativos' => count(array_filter($pedidos, function ($p) { return $p->situacao !== 'CANCELADO'; })), 'pedidos_aguardando' => count(array_filter($pedidos, function ($p) { return $p->situacao === 'AGUARDA_APROVACAO'; })), 'comprometido' => $ctrl['totais']['comprometido'], 'estouro' => $ctrl['totais']['estouro'], 'contratos_ativos' => count(array_filter($contratos, function ($c) { return $c->situacao === 'ATIVO'; })), 'contratos_valor' => round(array_sum(array_map(function ($c) { return $c->situacao === 'ATIVO' ? (float) $c->valor : 0; }, $contratos)), 2), 'fornecedores_irregulares' => count(array_filter($fq, function ($x) { return !$x->regular; })), 'a_pagar' => $fin['totais']['a_pagar'], 'retido' => $fin['totais']['retido'], 'contratos_pendentes' => count(array_filter($contratos, function ($c) { return in_array($c->situacao, ['AGUARDA_APROVACAO', 'AGUARDANDO_ASSINATURA'], true); }))];
        if ($vig) {
            $k['itens'] = count($vig->itens); $k['valor_plano'] = (float) $vig->total_estimado; $k['valor_solicitado'] = (float) $vig->solicitado_valor;
            foreach ($vig->itens as $i) { if ($i->saldo > 0.00005) { $k['com_saldo']++; } if ($i->sem_produto) { $k['sem_produto']++; } if ($i->tipo !== 'MATERIAL') { $k['contratacoes']++; } }
        }
        $pend = $pl->pendencias($empId, $o);
        return [
            'empreendimento' => ['id' => (int) $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco, 'status' => $e->status, 'ca_cod' => $e->ca_cod],
            'permissoes' => SupPermissao::todas(), 'limite_excedente' => SupPermissao::limite('autorizar_excedente'), 'hoje' => date('Y-m-d'),
            'orcamento' => $o ? ['id' => (int) $o->id, 'versao' => (int) $o->versao, 'total' => (float) $o->total, 'compras_geradas_em' => $o->compras_geradas_em] : null,
            'pendencias_plano' => $pend, 'desatualizado' => $o && $vig && (int) $o->id !== (int) $vig->orc_id,
            'planos' => $planos, 'plano_vigente' => $vig ? (int) $vig->id : null, 'solicitacoes' => $sol, 'kpis' => $k,
            'pedidos' => $pedidos, 'controle' => $ctrl, 'contratos' => $contratos, 'financeiro' => $fin, 'fornecedores_qualif' => $fq, 'doc_tipos' => config('suprimentos.documentos_fornecedor'), 'contas' => SupPermissao::pode('pedir') || SupPermissao::pode('contratar') || SupPermissao::pode('lancar_nota') ? $db->table('conta')->orderBy('Conta')->get(['Cod', 'Conta'])->all() : [],
            'recebimentos' => app(SupRecebimentoService::class)->listar($empId), 'notas' => app(SupNotaService::class)->listar($empId), 'recebimento_cfg' => ['situacoes' => config('suprimentos.situacoes_recebimento_pedido'), 'situacoesNota' => config('suprimentos.situacoes_nota')],
            'fora_plano' => app(SupForaDoPlano::class)->listar($empId), 'cotacoes' => $cot, 'itens_disponiveis' => SupPermissao::pode('cotar') ? app(SupCotacaoService::class)->itensDisponiveis($empId) : [], 'alcadas' => SupPermissao::pode('alcadas') || SupPermissao::pode('aprovar_cotacao') ? app(SupAlcadaService::class)->listar($empId) : [], 'usuarios' => SupPermissao::pode('alcadas') ? app(SupAlcadaService::class)->nomesUsuarios() : [], 'min_propostas' => (int) config('suprimentos.min_propostas'),
            'historico' => SupPermissao::pode('auditar') ? $db->table('sup_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(200)->get()->all() : [],
        ];
    }
}
