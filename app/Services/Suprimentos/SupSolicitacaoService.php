<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Solicitações de compra geradas a partir do plano de compras VIGENTE, com controle de saldo orçado por item. A solicitação, os
 * itens e o saldo (quantidade atendida e a atender) vivem em sup_solicitacoes/sup_solicitacao_itens, com numeração própria
 * (S{centro}/{sequência}). O cadastro antigo recebe só uma cópia, gravada por SupLegadoEspelho enquanto o recebimento e a nota fiscal
 * ainda estão lá. Pedir acima do saldo exige a permissão "autorizar_excedente" (cujo limite é o % máximo de excesso sobre a quantidade
 * orçada) e justificativa. O cancelamento só vale sem pedido; o saldo volta ao plano e nada é excluído.
 */
class SupSolicitacaoService extends SupBase
{
    private function saldoPorChave(int $empId): array { return app(SupPlanoService::class)->solicitadoPorChave($empId); }

    public function criar(int $empId, array $in): int
    {
        $this->exigir('solicitar');
        $id = $this->tx(function ($desfazer) use ($empId, $in) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            if (!$e->ca_cod) { throw new TerrenoException('O empreendimento não tem centro de custo (ca) definido: ele é a origem da numeração da solicitação.'); }
            $plano = $db->table('sup_planos')->where('id', (int) ($in['plano_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$plano) { throw new TerrenoException('Plano de compras não encontrado.', 404); }
            if ($plano->situacao !== 'VIGENTE') { throw new TerrenoException('Só o plano vigente aceita solicitações (este está ' . mb_strtolower(config('suprimentos.situacoes_plano')[$plano->situacao] ?? $plano->situacao) . ').'); }
            $dn = (string) ($in['data_necessidade'] ?? '');
            if (!$this->dataValida($dn) || $dn < date('Y-m-d')) { throw new TerrenoException('Informe a data de necessidade (válida e não anterior a hoje).'); }
            $linhas = (array) ($in['itens'] ?? []);
            if (!$linhas) { throw new TerrenoException('Selecione ao menos um item do plano.'); }
            $just = trim((string) ($in['justificativa'] ?? ''));
            $uid = (int) auth()->id();
            $ja = $this->saldoPorChave($empId); $usado = [];
            $erros = []; $prep = []; $exc = false; $totalValor = 0.0;
            foreach ($linhas as $n => $l) {
                $pi = $db->table('sup_plano_itens')->where('id', (int) ($l['plano_item_id'] ?? 0))->where('plano_id', $plano->id)->first();
                $rot = 'Item ' . ($n + 1);
                if (!$pi) { $erros[] = $rot . ': item não pertence ao plano.'; continue; }
                $rot = $pi->descricao;
                if (isset($usado[$pi->id])) { $erros[] = $rot . ': item repetido na solicitação.'; continue; }
                $usado[$pi->id] = 1;
                if ($pi->tipo !== 'MATERIAL') { $erros[] = $rot . ': contratação de serviço não é solicitada aqui (segue para o módulo de contratos).'; continue; }
                if (!$pi->prod_id || !$db->table('prod')->where('Id', $pi->prod_id)->exists()) { $erros[] = $rot . ': material sem produto cadastrado vinculado. Vincule o produto no orçamento e gere o plano de novo.'; continue; }
                $q = round($this->num($l['quantidade'] ?? 0), 4);
                if ($q <= 0) { $erros[] = $rot . ': informe a quantidade.'; continue; }
                $saldo = round((float) $pi->qtd_orcada - (float) ($ja[$pi->chave] ?? 0), 4);
                $ex = round(max(0, $q - max(0, $saldo)), 4);
                if ($ex > 0) {
                    $exc = true;
                    $pct = (float) $pi->qtd_orcada > 0 ? round(($q - max(0, $saldo)) / (float) $pi->qtd_orcada * 100, 4) : 100.0;
                    if (!SupPermissao::pode('autorizar_excedente')) { $erros[] = $rot . ': a quantidade (' . $this->fmt($q) . ') excede o saldo orçado (' . $this->fmt(max(0, $saldo)) . ') e você não tem permissão para autorizar excedente.'; continue; }
                    $lim = SupPermissao::limite('autorizar_excedente');
                    if ($lim !== null && $pct > $lim + 0.00005) { $erros[] = $rot . ': o excedente de ' . $this->fmt($pct) . '% da quantidade orçada passa do seu limite (' . $this->fmt($lim) . '%).'; continue; }
                }
                $unit = (float) $pi->qtd_orcada > 0 ? (float) $pi->valor_estimado / (float) $pi->qtd_orcada : 0;
                $prep[] = ['pi' => $pi, 'q' => $q, 'ex' => $ex, 'valor' => round($q * $unit, 2), 'dn' => !empty($l['data_necessidade']) && $this->dataValida((string) $l['data_necessidade']) && $l['data_necessidade'] >= date('Y-m-d') ? (string) $l['data_necessidade'] : $dn];
                $totalValor += round($q * $unit, 2);
            }
            if ($erros) { throw new TerrenoException($erros); }
            if ($exc && mb_strlen($just) < 10) { throw new TerrenoException('Solicitar acima do saldo orçado exige justificativa (mínimo de 10 caracteres).'); }
            $numero = 'S' . $e->ca_cod . '/' . str_pad((string) SupNumeracao::proximo($db, $empId, 'SOLICITACAO'), 4, '0', STR_PAD_LEFT);
            $obs = mb_substr('Plano de compras V' . $plano->versao . ($plano->orc_id ? ' (orçamento V' . $plano->orc_versao . ')' : ' (sem orçamento)') . ' — ' . ($this->txt($in['obs'] ?? '', 300) ?: 'sem observação'), 0, 500);
            $sup = (int) $db->table('sup_solicitacoes')->insertGetId(['emp_id' => $empId, 'plano_id' => $plano->id, 'solicitacao_id' => null, 'numero' => $numero, 'situacao' => 'ATIVA', 'atendimento' => 'PENDENTE', 'data_necessidade' => $dn, 'obs' => $obs,
                'excedente' => $exc ? 1 : 0, 'justificativa' => $just ?: null, 'usuario_id' => $uid, 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $paraEspelho = [];
            foreach ($prep as $x) {
                $pi = $x['pi'];
                $und = $pi->unidade ?: $db->table('prod')->where('Id', $pi->prod_id)->value('und');
                $iid = (int) $db->table('sup_solicitacao_itens')->insertGetId(['sup_solicitacao_id' => $sup, 'plano_item_id' => $pi->id, 'chave' => $pi->chave, 'solicitacao_item_id' => null, 'quantidade' => $x['q'], 'quantidade_atendida' => 0, 'quantidade_saldo' => $x['q'],
                    'situacao' => 'PENDENTE', 'data_necessidade' => $x['dn'], 'obs' => $x['ex'] > 0 ? 'Excedente autorizado' : null, 'valor_estimado' => $x['valor'], 'excedente_qtd' => $x['ex']]);
                $paraEspelho[] = ['id' => $iid, 'prod_id' => $pi->prod_id, 'descricao' => $pi->descricao, 'und' => $und, 'quantidade' => $x['q'], 'data_necessidade' => $x['dn'], 'excedente' => $x['ex'] > 0];
            }
            $legado = SupLegadoEspelho::de($db)->criarSolicitacao($e, (object) ['id' => $sup, 'numero' => $numero, 'data_necessidade' => $dn, 'obs' => $obs], $paraEspelho, $desfazer);
            $this->registrar($empId, $exc ? 'SOLICITAÇÃO CRIADA COM EXCEDENTE' : 'SOLICITAÇÃO CRIADA', null, ['numero' => $numero, 'plano' => (int) $plano->versao, 'itens' => count($prep), 'valor_estimado' => round($totalValor, 2), 'excedente' => $exc, 'espelho_legado' => $legado ? true : false], $just ?: null, null, null, 'SOLICITACAO', $sup);
            return ['sup' => $sup, 'legado' => $legado];
        });
        if ($id['legado']) {
            try { app(\App\Services\BotCompras\Avisos::class)->novaSolicitacao((string) session('base'), (int) $id['legado']); } catch (\Throwable $e) { /* aviso é opcional */ }
        }
        return (int) $id['sup'];
    }

    private function fmt($v): string { return number_format((float) $v, 4, ',', '.'); }

    public function cancelar(int $empId, int $supId, string $motivo): void
    {
        $this->exigir('solicitar');
        $this->tx(function () use ($empId, $supId, $motivo) {
            $this->empAcesso($empId);
            $db = $this->db(); $esp = SupLegadoEspelho::de($db);
            if (mb_strlen(trim($motivo)) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
            $s = $db->table('sup_solicitacoes')->where('id', $supId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$s) { throw new TerrenoException('Solicitação não encontrada.', 404); }
            if ($s->situacao !== 'ATIVA') { throw new TerrenoException('A solicitação já está cancelada.'); }
            $notas = $esp->reconciliar($supId);
            $s = $db->table('sup_solicitacoes')->where('id', $supId)->first();
            if ($s->situacao !== 'ATIVA') { throw new TerrenoException('A solicitação já foi cancelada no cadastro antigo de compras.'); }
            $esp->exigirSolicitacaoCancelavel($s);
            if ($s->atendimento !== 'PENDENTE') { throw new TerrenoException('A solicitação já está ' . mb_strtolower(config('suprimentos.atendimentos_solicitacao')[$s->atendimento] ?? $s->atendimento) . ' (há pedido): só se cancela sem pedido.'); }
            $cot = $db->table('sup_cotacao_itens as ci')->join('sup_cotacoes as c', 'c.id', '=', 'ci.cotacao_id')->join('sup_solicitacao_itens as i', 'i.id', '=', 'ci.sol_item_id')->where('i.sup_solicitacao_id', $supId)->whereIn('c.situacao', config('suprimentos.cotacoes_vivas'))->value('c.numero');
            if ($cot) { throw new TerrenoException('Há item desta solicitação na cotação ' . $cot . ': cancele a cotação antes.'); }
            $pg = $db->table('sup_pedidos')->where('sup_solicitacao_id', $supId)->where('situacao', '<>', 'CANCELADO')->value('numero');
            if ($pg) { throw new TerrenoException('Há pedido ' . $pg . ' gerado a partir desta solicitação: cancele o pedido antes.'); }
            if ($s->solicitacao_id && ($esp->pedidosPorSolicitacao([(int) $s->solicitacao_id])[(int) $s->solicitacao_id] ?? 0) > 0) { throw new TerrenoException('Já existe pedido para esta solicitação no cadastro antigo de compras.'); }
            $db->table('sup_solicitacoes')->where('id', $supId)->update(['situacao' => 'CANCELADA', 'motivo_cancelamento' => trim($motivo), 'cancelada_em' => date('Y-m-d H:i:s'), 'updated_at' => now()]);
            $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $supId)->update(['situacao' => 'CANCELADO', 'quantidade_saldo' => 0]);
            $esp->aplicarSolicitacao($supId);
            $this->registrar($empId, 'SOLICITAÇÃO CANCELADA', ['atendimento' => $s->atendimento], ['situacao' => 'CANCELADA', 'reconciliacao' => $notas], trim($motivo), null, null, 'SOLICITACAO', $supId);
        });
    }

    public function listar(int $empId): array
    {
        $db = $this->db(); $esp = SupLegadoEspelho::de($db);
        $ss = $db->table('sup_solicitacoes as s')->join('sup_planos as p', 'p.id', '=', 's.plano_id')->where('s.emp_id', $empId)->orderByDesc('s.id')->limit(300)->get(['s.*', 'p.versao as plano_versao']);
        $its = $db->table('sup_solicitacao_itens as i')->join('sup_plano_itens as pi', 'pi.id', '=', 'i.plano_item_id')->whereIn('i.sup_solicitacao_id', $ss->pluck('id')->all() ?: [0])->orderBy('i.id')
            ->get(['i.sup_solicitacao_id', 'i.plano_item_id', 'i.quantidade', 'i.quantidade_atendida', 'i.quantidade_saldo', 'i.situacao', 'i.valor_estimado', 'i.excedente_qtd', 'pi.descricao', 'pi.unidade', 'pi.mes'])->groupBy('sup_solicitacao_id');
        $ped = $db->table('sup_pedidos')->whereIn('sup_solicitacao_id', $ss->pluck('id')->all() ?: [0])->where('situacao', '<>', 'CANCELADO')->selectRaw('sup_solicitacao_id as sid, COUNT(*) as n')->groupBy('sup_solicitacao_id')->pluck('n', 'sid')->all();
        $leg = $esp->statusSolicitacoes($ss->pluck('solicitacao_id')->filter()->all());
        foreach ($ss as $s) {
            $s->status_legado = $s->solicitacao_id ? ($leg[$s->solicitacao_id] ?? null) : null;
            $s->itens = ($its[$s->id] ?? collect())->values()->all(); $s->pedidos = (int) ($ped[$s->id] ?? 0);
            $s->valor_estimado = round(array_sum(array_map(function ($i) { return (float) $i->valor_estimado; }, $s->itens)), 2);
        }
        return $this->comAlmoxarifado($empId, $db, $esp, $ss->all());
    }

    /**
     * Junta as solicitacoes feitas na tela do almoxarifado (cadastro de compras, sem plano) da mesma obra.
     * Entram so as que NAO sao copia de uma solicitacao do plano; elas so aparecem aqui, nao tem saldo nem cancelamento por aqui.
     */
    private function comAlmoxarifado(int $empId, $db, $esp, array $doPlano): array
    {
        $e = $this->empAcesso($empId);
        if (!$e->ca_cod) { return $doPlano; }
        $leg = $db->table('solicitacao_compras')->where('id_centro_custo', $e->ca_cod)
            ->whereNotIn('id', function ($q) { $q->select('solicitacao_id')->from('sup_solicitacoes')->whereNotNull('solicitacao_id'); })
            ->orderByDesc('id')->limit(100)->get();
        if ($leg->isEmpty()) { return $doPlano; }
        $ids = $leg->pluck('id')->all();
        $its = $db->table('solicitacao_compra_items')->whereIn('solicitacao_compra_id', $ids)->orderBy('id')->get(['solicitacao_compra_id', 'descricao', 'und', 'quantidade'])->groupBy('solicitacao_compra_id');
        $nomes = \Illuminate\Support\Facades\DB::table('users')->whereIn('id', $leg->pluck('usuario_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id');
        $ped = $esp->pedidosPorSolicitacao(array_map('intval', $ids));
        $extra = [];
        foreach ($leg as $l) {
            $extra[] = (object) [
                'id' => 'a' . $l->id, 'legacy_id' => (int) $l->id, 'origem' => 'ALMOXARIFADO', 'numero' => $l->nr_solicitacao, 'plano_versao' => null, 'excedente' => 0,
                'usuario' => $nomes[$l->usuario_id] ?? '', 'created_at' => $l->created_at ?? $l->data_solicitacao, 'data_necessidade' => $l->data_necessidade,
                'status_legado' => $l->status, 'pedidos' => (int) ($ped[$l->id] ?? 0), 'valor_estimado' => null, 'motivo_cancelamento' => null,
                'situacao' => $l->status === config('suprimentos.status_legado_cancelado') ? 'CANCELADA' : 'ATIVA',
                'itens' => ($its[$l->id] ?? collect())->map(function ($i) { return (object) ['descricao' => $i->descricao, 'unidade' => $i->und, 'quantidade' => $i->quantidade]; })->values()->all(),
            ];
        }
        $todas = array_merge($doPlano, $extra);
        usort($todas, function ($x, $y) { return strcmp((string) $y->created_at, (string) $x->created_at); });
        return $todas;
    }
}
