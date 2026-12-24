<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Pedidos de compra a partir da cotação ADJUDICADA, com controle orçamentário. Um pedido por fornecedor e por solicitação (o
 * cadastro legado liga um pedido a uma única solicitação). Cada item carrega o orçado do plano; o COMPROMETIDO de um item do plano
 * (chave) é a soma dos pedidos que consomem orçado. Se o pedido faz o comprometido passar do orçado (além da tolerância), ele vira
 * AGUARDA_APROVACAO e exige alçada "ESTOURO_ORCAMENTO" de quem não o gerou. A EMISSÃO baixa o saldo da solicitação em
 * sup_solicitacao_itens (fonte da verdade) e, com o espelho ligado (SupLegadoEspelho), copia o pedido para o cadastro antigo (status
 * ABERTO), onde o recebimento e a entrada de nota ainda acontecem. O cancelamento de pedido emitido só vale sem nenhum recebimento:
 * a cópia vira CANCELADA (nunca é excluída) e o saldo volta.
 */
class SupPedidoService extends SupBase
{
    private function ped(int $empId, int $id, bool $lock = false)
    {
        $q = $this->db()->table('sup_pedidos')->where('id', $id)->where('emp_id', $empId);
        $p = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$p) { throw new TerrenoException('Pedido não encontrado.', 404); }
        return $p;
    }

    private function nome(string $s): string { return mb_strtolower(config('suprimentos.situacoes_pedido')[$s] ?? $s); }
    private function numero(int $empId): string
    {
        $n = (int) $this->db()->table('sup_pedidos')->where('emp_id', $empId)->count() + 1;
        do { $num = 'SUPP-' . $empId . '-' . str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($this->db()->table('sup_pedidos')->where('numero', $num)->exists());
        return $num;
    }

    // ------------------------------------------------------------------ controle orçamentário

    /** Orçado por chave: a linha do plano mais recente que contém o item. */
    public function orcadoPorChave(int $empId): array
    {
        $r = [];
        foreach ($this->db()->table('sup_plano_itens as i')->join('sup_planos as p', 'p.id', '=', 'i.plano_id')->where('p.emp_id', $empId)->orderBy('p.versao')->get(['i.chave', 'i.valor_estimado']) as $x) { $r[$x->chave] = (float) $x->valor_estimado; }
        return $r;
    }

    /** Comprometido por chave (pedidos que consomem orçado), opcionalmente sem um pedido. */
    public function comprometidoPorChave(int $empId, ?int $semPedido = null, ?int $semContrato = null): array
    {
        $q = $this->db()->table('sup_pedido_itens as i')->join('sup_pedidos as p', 'p.id', '=', 'i.pedido_id')->where('p.emp_id', $empId)->whereIn('p.situacao', config('suprimentos.pedidos_comprometem'));
        if ($semPedido) { $q->where('p.id', '<>', $semPedido); }
        $r = $q->selectRaw('i.chave, SUM(i.valor_total) as v')->groupBy('i.chave')->pluck('v', 'chave')->all();
        $q2 = $this->db()->table('sup_contrato_itens as i')->join('sup_contratos as c', 'c.id', '=', 'i.contrato_id')->where('c.emp_id', $empId)->whereIn('c.situacao', config('suprimentos.contratos_comprometem'));
        if ($semContrato) { $q2->where('c.id', '<>', $semContrato); }
        foreach ($q2->selectRaw('i.chave, SUM(i.valor_total) as v')->groupBy('i.chave')->pluck('v', 'chave')->all() as $k => $v) { $r[$k] = (float) ($r[$k] ?? 0) + (float) $v; }
        return $r;
    }

    /** Estouro dos itens de um pedido contra o orçado, dado o comprometido dos demais pedidos. */
    public function estouro(int $empId, array $itens, ?int $semPedido = null, ?int $semContrato = null): array
    {
        $orc = $this->orcadoPorChave($empId); $comp = $this->comprometidoPorChave($empId, $semPedido, $semContrato); $tol = (float) config('suprimentos.tolerancia_estouro_pct') / 100;
        $tot = 0.0; $maxPct = 0.0; $porItem = [];
        foreach ($itens as $i) {
            $k = $i['chave']; $o = (float) ($orc[$k] ?? 0); $base = (float) ($comp[$k] ?? 0); $v = (float) $i['valor_total'];
            $limite = $o * (1 + $tol); $apos = $base + $v; $ex = max(0.0, min($v, $apos - $limite));
            if ($o <= 0.004) { $ex = $v; }
            $porItem[$k] = ['orcado' => $o, 'comprometido_antes' => $base, 'estouro' => round($ex, 2)];
            $tot += $ex; if ($o > 0.004) { $maxPct = max($maxPct, max(0, ($apos - $o) / $o * 100)); }
        }
        return ['valor' => round($tot, 2), 'pct' => round($maxPct, 4), 'itens' => $porItem];
    }

    // ------------------------------------------------------------------ geração

    public function gerar(int $empId, int $cotId, array $in): array
    {
        $this->exigir('pedir');
        return $this->tx(function () use ($empId, $cotId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db();
            $c = $db->table('sup_cotacoes')->where('id', $cotId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$c) { throw new TerrenoException('Cotação não encontrada.', 404); }
            if ($c->situacao !== 'ADJUDICADA') { throw new TerrenoException('Só a cotação adjudicada gera pedidos (esta está ' . mb_strtolower(config('suprimentos.situacoes_cotacao')[$c->situacao] ?? $c->situacao) . ').'); }
            $conta = (int) ($in['conta_id'] ?? 0);
            $erros = [];
            if (!$conta || !$db->table('conta')->where('Cod', $conta)->exists()) { $erros[] = 'Informe uma conta válida do plano de contas para o pedido.'; }
            $dt = (string) ($in['data_entrega'] ?? '');
            if (!$this->dataValida($dt) || $dt < date('Y-m-d')) { $erros[] = 'Informe a data de entrega (válida, a partir de hoje).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $adj = $db->table('sup_cotacao_adjudicacoes as a')->join('sup_cotacao_itens as ci', 'ci.id', '=', 'a.cotacao_item_id')->join('sup_cotacao_fornecedores as f', 'f.id', '=', 'a.cotacao_fornecedor_id')->join('sup_solicitacao_itens as si', 'si.id', '=', 'ci.sol_item_id')->join('sup_plano_itens as pi', 'pi.id', '=', 'ci.plano_item_id')
                ->where('a.cotacao_id', $cotId)->orderBy('a.cotacao_fornecedor_id')->orderBy('a.id')->get(['a.*', 'ci.sol_item_id', 'ci.descricao', 'ci.unidade', 'ci.quantidade as ci_qtd', 'ci.valor_orcado_unit', 'f.fornecedor_cli', 'f.nome as forn_nome', 'f.cond_pgto', 'si.sup_solicitacao_id', 'si.solicitacao_item_id', 'si.chave']);
            if ($adj->isEmpty()) { throw new TerrenoException('A cotação não tem adjudicação.'); }
            $jaPedidos = $db->table('sup_pedido_itens as i')->join('sup_pedidos as p', 'p.id', '=', 'i.pedido_id')->where('p.cotacao_id', $cotId)->where('p.situacao', '<>', 'CANCELADO')->pluck('p.numero', 'i.cotacao_item_id')->all();
            $grupos = []; $reconciliadas = []; $esp = SupLegadoEspelho::de($db);
            foreach ($adj as $a) {
                if (isset($jaPedidos[$a->cotacao_item_id])) { continue; }
                if (!isset($reconciliadas[$a->sup_solicitacao_id])) { $esp->reconciliar((int) $a->sup_solicitacao_id); $reconciliadas[$a->sup_solicitacao_id] = 1; }
                $s = $db->table('sup_solicitacoes')->where('id', $a->sup_solicitacao_id)->lockForUpdate()->first();
                if ($s->situacao !== 'ATIVA' || $s->atendimento === 'ATENDIDA') { throw new TerrenoException('A solicitação ' . $s->numero . ' não aceita pedidos (' . ($s->situacao !== 'ATIVA' ? 'cancelada' : 'já atendida') . ').'); }
                $li = $db->table('sup_solicitacao_itens')->where('id', $a->sol_item_id)->lockForUpdate()->first();
                if (!$li || $li->situacao === 'CANCELADO' || (float) $li->quantidade_saldo + 0.0005 < (float) $a->quantidade) { throw new TerrenoException('"' . $a->descricao . '": o saldo da solicitação (' . ($li ? (float) $li->quantidade_saldo : 0) . ') não comporta a quantidade adjudicada (' . (float) $a->quantidade . ').'); }
                $grupos[$a->cotacao_fornecedor_id . '|' . $a->sup_solicitacao_id][] = $a;
            }
            if (!$grupos) { throw new TerrenoException('Todos os itens adjudicados já têm pedido (' . implode(', ', array_unique($jaPedidos)) . ').'); }
            $ids = []; $aviso = [];
            foreach ($grupos as $linhas) {
                $l0 = $linhas[0];
                app(SupFornecedorService::class)->exigirApto($empId, (int) $l0->fornecedor_cli, 'geração do pedido', $in['justificativa_irregular'] ?? null);
                $itens = []; $vi = 0.0; $fr = 0.0;
                foreach ($linhas as $a) {
                    $itens[] = ['cotacao_item_id' => (int) $a->cotacao_item_id, 'sol_item_id' => (int) $a->sol_item_id, 'chave' => $a->chave, 'descricao' => $a->descricao, 'unidade' => $a->unidade, 'quantidade' => (float) $a->quantidade, 'vlr_unit' => round((float) $a->valor_item / max(0.0001, (float) $a->quantidade), 4), 'valor_total' => (float) $a->valor_item, 'orcado_valor' => round((float) $a->quantidade * (float) $a->valor_orcado_unit, 2)];
                    $vi += (float) $a->valor_item; $fr += (float) $a->frete_rateado;
                }
                $est = $this->estouro($empId, $itens);
                $sit = $est['valor'] > 0.004 ? 'AGUARDA_APROVACAO' : 'GERADO';
                $pid = (int) $db->table('sup_pedidos')->insertGetId(['numero' => $this->numero($empId), 'emp_id' => $empId, 'cotacao_id' => $cotId, 'cotacao_fornecedor_id' => $l0->cotacao_fornecedor_id, 'fornecedor_cli' => $l0->fornecedor_cli, 'fornecedor_nome' => $l0->forn_nome, 'sup_solicitacao_id' => $l0->sup_solicitacao_id, 'situacao' => $sit, 'conta_id' => $conta, 'cond_pgto' => $this->txt($in['cond_pgto'] ?? '', 100) ?: ($l0->cond_pgto ?: null), 'data_entrega' => $dt, 'valor_itens' => round($vi, 2), 'frete' => round($fr, 2), 'total' => round($vi + $fr, 2), 'estouro_valor' => $est['valor'], 'versao' => 1, 'criado_por_id' => auth()->id(), 'criado_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
                foreach ($itens as $it) { $db->table('sup_pedido_itens')->insert($it + ['pedido_id' => $pid]); }
                $this->registrar($empId, $sit === 'GERADO' ? 'PEDIDO GERADO' : 'PEDIDO GERADO COM ESTOURO DO ORÇADO', null, ['fornecedor' => $l0->forn_nome, 'itens' => count($itens), 'total' => round($vi + $fr, 2), 'estouro' => $est['valor'], 'cotacao' => $c->numero], null, null, null, 'PEDIDO', $pid);
                $ids[] = $pid; if ($sit !== 'GERADO') { $aviso[] = $l0->forn_nome; }
            }
            return ['ids' => $ids, 'estouro' => $aviso];
        });
    }

    // ------------------------------------------------------------------ ações

    public function acao(int $empId, int $pid, string $acao, array $in = []): array
    {
        $perm = ['aprovar' => 'aprovar_estouro', 'reprovar' => 'aprovar_estouro', 'emitir' => 'emitir_pedido', 'cancelar' => 'emitir_pedido'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function ($desfazer) use ($empId, $pid, $acao, $in) {
            $e = $this->empAcesso($empId); $db = $this->db(); $cfg = config('suprimentos'); $uid = (int) auth()->id(); $adm = in_array($uid, $cfg['administradores'], true);
            $p = $this->ped($empId, $pid, true);
            $up = ['versao' => (int) $p->versao + 1, 'updated_at' => now()]; $hist = ''; $just = null; $msg = '';
            $exige = function (array $de) use ($p) { if (!in_array($p->situacao, $de, true)) { throw new TerrenoException('O pedido está ' . $this->nome($p->situacao) . ': esta etapa não está disponível agora.'); } };
            switch ($acao) {
                case 'aprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('Registre o parecer da aprovação do estouro (mínimo de 10 caracteres).'); }
                    if ($cfg['segregacao_aprovacao'] && (int) $p->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem gerou o pedido não pode aprovar o estouro (segregação de funções).'); }
                    $itens = $this->itens((int) $p->id); $est = $this->estouro($empId, $itens, (int) $p->id);
                    if (!app(SupAlcadaService::class)->podeAprovar($empId, 'ESTOURO_ORCAMENTO', $est['valor'], $uid)) { throw new TerrenoException('Você não tem alçada "Estouro do orçado do item (R$)" para R$ ' . number_format($est['valor'], 2, ',', '.') . '.'); }
                    $up += ['situacao' => 'APROVADO', 'estouro_valor' => $est['valor'], 'estouro_aprovado' => $est['valor'], 'parecer' => $just, 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'PEDIDO: ESTOURO APROVADO'; break;
                case 'reprovar':
                    $exige(['AGUARDA_APROVACAO']);
                    $just = trim((string) ($in['parecer'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('A reprovação exige parecer (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'CANCELADO', 'parecer' => $just, 'motivo' => 'Estouro reprovado', 'decidido_por_id' => $uid, 'decidido_por' => $this->usuario(), 'decidido_em' => now()]; $hist = 'PEDIDO: ESTOURO REPROVADO'; break;
                case 'emitir':
                    $exige(['GERADO', 'APROVADO']);
                    $this->exigirOperavel($e);
                    app(SupFornecedorService::class)->exigirApto($empId, (int) $p->fornecedor_cli, 'emissão do pedido', $in['justificativa_irregular'] ?? null);
                    $itens = $this->itens((int) $p->id); $est = $this->estouro($empId, $itens, (int) $p->id);
                    if ($est['valor'] > (float) $p->estouro_aprovado + 0.005) { throw new TerrenoException('O comprometimento do orçado mudou desde a geração (estouro atual R$ ' . number_format($est['valor'], 2, ',', '.') . ', aprovado R$ ' . number_format((float) $p->estouro_aprovado, 2, ',', '.') . '). Cancele e gere o pedido de novo para passar pela aprovação.'); }
                    $r = $this->emitirPedido($p, $itens, $desfazer);
                    $up += ['situacao' => 'EMITIDO', 'pedido_id' => $r['pedido_id'], 'nr_pedido' => $r['nr_pedido'], 'data_pedido' => date('Y-m-d'), 'emitido_em' => now(), 'emitido_por' => $this->usuario()]; $hist = 'PEDIDO: EMITIDO'; $msg = ' Pedido ' . $r['nr_pedido'] . ' emitido' . ($r['pedido_id'] ? ' e copiado para o cadastro de compras.' : '.'); break;
                case 'cancelar':
                    $exige(['GERADO', 'AGUARDA_APROVACAO', 'APROVADO', 'EMITIDO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    if ($p->situacao === 'EMITIDO') { $this->cancelarEmitido($p); }
                    $up += ['situacao' => 'CANCELADO', 'motivo' => $just]; $hist = 'PEDIDO: CANCELADO'; break;
            }
            $db->table('sup_pedidos')->where('id', $pid)->update($up);
            $this->registrar($empId, $hist, ['situacao' => $p->situacao], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'PEDIDO', $pid);
            return ['message' => 'Pedido atualizado: ' . $this->nome($up['situacao'] ?? $p->situacao) . '.' . $msg];
        });
    }

    private function itens(int $pid): array
    {
        return $this->db()->table('sup_pedido_itens')->where('pedido_id', $pid)->orderBy('id')->get()->map(function ($x) { return (array) $x; })->all();
    }

    /**
     * Emite o pedido: baixa o saldo da solicitação em sup_* (fonte da verdade) e, se o espelho está ligado, grava a cópia no cadastro
     * antigo. Antes, adota o que o cadastro antigo mudou na solicitação (reconciliar).
     */
    private function emitirPedido($p, array $itens, callable $desfazer): array
    {
        $db = $this->db(); $esp = SupLegadoEspelho::de($db);
        $esp->reconciliar((int) $p->sup_solicitacao_id);
        $s = $db->table('sup_solicitacoes')->where('id', $p->sup_solicitacao_id)->lockForUpdate()->first();
        if ($s->situacao !== 'ATIVA' || $s->atendimento === 'ATENDIDA') { throw new TerrenoException('A solicitação ' . $s->numero . ' não aceita pedidos (' . ($s->situacao !== 'ATIVA' ? 'cancelada' : 'já atendida') . ').'); }
        $base = $s->numero . '-' . preg_replace('/[^0-9A-Za-z]/', '', (string) $p->fornecedor_cli); $nr = $base; $n = 1;
        while ($db->table('sup_pedidos')->where('nr_pedido', $nr)->exists() || $esp->nrPedidoExiste($nr)) { $n++; $nr = $base . '-' . $n; }
        foreach ($itens as $i) {
            $li = $db->table('sup_solicitacao_itens')->where('id', $i['sol_item_id'])->lockForUpdate()->first();
            if (!$li || $li->situacao === 'CANCELADO' || (float) $li->quantidade_saldo + 0.0005 < (float) $i['quantidade']) { throw new TerrenoException('"' . $i['descricao'] . '": o saldo da solicitação não comporta a quantidade do pedido.'); }
            $atend = (float) $li->quantidade_atendida + (float) $i['quantidade']; $saldo = max(0, (float) $li->quantidade - $atend);
            $db->table('sup_solicitacao_itens')->where('id', $li->id)->update(['quantidade_atendida' => $atend, 'quantidade_saldo' => $saldo, 'situacao' => $saldo <= 0.0005 ? 'ATENDIDO' : 'PARCIAL']);
        }
        $esp->recalcularCabecalho((int) $s->id);
        $r = $esp->emitirPedido($p, $itens, $s, $nr, $desfazer);
        $esp->aplicarSolicitacao((int) $s->id);
        return ['pedido_id' => $r['pedido_id'], 'nr_pedido' => $nr];
    }

    /** Cancela o pedido emitido: só sem nenhum recebimento; o saldo da solicitação volta em sup_* e a cópia no cadastro antigo fica CANCELADA. */
    private function cancelarEmitido($p): void
    {
        $db = $this->db(); $esp = SupLegadoEspelho::de($db);
        app(SupRecebimentoService::class)->reconciliarLegado((int) $p->id);
        if ($db->table('sup_pedidos')->where('id', $p->id)->value('recebimento') !== 'NENHUM' || $db->table('sup_recebimentos')->where('pedido_id', $p->id)->where('situacao', 'REGISTRADO')->exists()) { throw new TerrenoException('O pedido já teve recebimento de mercadoria: não pode ser cancelado.'); }
        $esp->exigirPedidoCancelavel($p);
        foreach ($this->itens((int) $p->id) as $i) {
            $li = $db->table('sup_solicitacao_itens')->where('id', $i['sol_item_id'])->lockForUpdate()->first();
            if (!$li || $li->situacao === 'CANCELADO') { continue; }
            $atend = max(0, (float) $li->quantidade_atendida - (float) $i['quantidade']);
            $db->table('sup_solicitacao_itens')->where('id', $li->id)->update(['quantidade_atendida' => $atend, 'quantidade_saldo' => max(0, (float) $li->quantidade - $atend), 'situacao' => $atend <= 0.0005 ? 'PENDENTE' : 'PARCIAL']);
        }
        $esp->recalcularCabecalho((int) $p->sup_solicitacao_id);
        $esp->cancelarPedido($p);
        $esp->aplicarSolicitacao((int) $p->sup_solicitacao_id);
    }

    // ------------------------------------------------------------------ consulta

    public function listar(int $empId): array
    {
        $db = $this->db();
        $ps = $db->table('sup_pedidos as p')->join('sup_cotacoes as c', 'c.id', '=', 'p.cotacao_id')->join('sup_solicitacoes as s', 's.id', '=', 'p.sup_solicitacao_id')->where('p.emp_id', $empId)->orderByDesc('p.id')->limit(300)->get(['p.*', 'c.numero as cotacao_numero', 's.numero as solicitacao_numero']);
        $its = $db->table('sup_pedido_itens')->whereIn('pedido_id', $ps->pluck('id')->all() ?: [0])->orderBy('id')->get()->groupBy('pedido_id');
        $esp = SupLegadoEspelho::de($db); $leg = $esp->pedidos($ps->pluck('pedido_id')->filter()->all());
        $orc = $this->orcadoPorChave($empId); $comp = $this->comprometidoPorChave($empId);
        foreach ($ps as $p) {
            $p->itens = ($its[$p->id] ?? collect())->map(function ($i) use ($orc, $comp) { $i->orcado_item_valor = (float) $i->orcado_valor; $i->orcado_chave = (float) ($orc[$i->chave] ?? 0); $i->comprometido_chave = (float) ($comp[$i->chave] ?? 0); return $i; })->values()->all();
            $l = $p->pedido_id ? ($leg[$p->pedido_id] ?? null) : null;
            $p->legado_status = $l ? $l->status : null;
            $its2 = collect($p->itens);
            $p->qtd_pedida = round((float) $its2->sum('quantidade'), 3); $p->qtd_recebida = round((float) $its2->sum('quantidade_recebida'), 3);
            $p->valor_recebido = round($its2->sum(function ($x) { return (float) $x->quantidade_recebida * (float) $x->vlr_unit; }), 2);
            $p->alcada_estouro = $p->situacao === 'AGUARDA_APROVACAO' ? ['tipo' => 'ESTOURO_ORCAMENTO', 'valor' => (float) $p->estouro_valor] : null;
        }
        return $ps->all();
    }

    /** Controle orçamentário do empreendimento: orçado x solicitado x comprometido por item do plano vigente e totais. */
    public function controle(int $empId): array
    {
        $db = $this->db();
        $vig = $db->table('sup_planos')->where('emp_id', $empId)->where('situacao', 'VIGENTE')->first();
        if (!$vig) { return ['itens' => [], 'totais' => ['orcado' => 0, 'comprometido' => 0, 'saldo' => 0, 'pct' => 0, 'estouro' => 0]]; }
        $comp = $this->comprometidoPorChave($empId); $sol = app(SupPlanoService::class)->solicitadoPorChave($empId);
        $its = $db->table('sup_plano_itens')->where('plano_id', $vig->id)->orderBy('mes')->orderBy('descricao')->get(); $out = []; $to = 0.0; $tc = 0.0; $te = 0.0;
        foreach ($its as $i) {
            $c = (float) ($comp[$i->chave] ?? 0); $o = (float) $i->valor_estimado; $unit = (float) $i->qtd_orcada > 0 ? $o / (float) $i->qtd_orcada : 0;
            $out[] = ['chave' => $i->chave, 'descricao' => $i->descricao, 'unidade' => $i->unidade, 'mes' => $i->mes, 'tipo' => $i->tipo, 'orcado' => round($o, 2), 'solicitado_valor' => round((float) ($sol[$i->chave] ?? 0) * $unit, 2), 'comprometido' => round($c, 2), 'saldo' => round($o - $c, 2), 'pct' => $o > 0 ? round($c / $o * 100, 2) : null, 'estourado' => $c > $o + 0.004];
            $to += $o; $tc += $c; $te += max(0, $c - $o);
        }
        $orcTot = (float) $db->table('orc_orcamentos')->where('id', $vig->orc_id)->value('total');
        return ['itens' => $out, 'totais' => ['orcado' => round($to, 2), 'comprometido' => round($tc, 2), 'saldo' => round($to - $tc, 2), 'pct' => $to > 0 ? round($tc / $to * 100, 2) : 0, 'estouro' => round($te, 2), 'orcamento_total' => round($orcTot, 2)]];
    }
}
