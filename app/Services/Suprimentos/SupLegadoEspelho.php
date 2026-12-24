<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * Espelho do cadastro antigo de compras (solicitacao_compras, solicitacao_compra_items, pedido, pedido_items, pedido_historico,
 * pedido_recebimentos). É o ÚNICO ponto do módulo Suprimentos que toca nessas tabelas.
 *
 * A fonte da verdade da solicitação, do saldo e do pedido é sup_*. O espelho grava uma cópia no cadastro antigo enquanto o
 * recebimento e a entrada de nota fiscal ainda vivem lá (config suprimentos.espelhar_legado). Desligado, as escritas não fazem nada
 * e as leituras devolvem vazio: pedidos novos deixam de aparecer no recebimento antigo.
 *
 * Como o cadastro antigo ainda tem tela própria, reconciliar() adota o que ele mudou nas solicitações espelhadas (cancelamento e
 * quantidade atendida por pedido feito lá) para o saldo de sup_* nunca ficar atrás da realidade.
 */
class SupLegadoEspelho
{
    /** @var ConnectionInterface */
    private $db;

    private function __construct(ConnectionInterface $db)
    {
        $this->db = $db;
    }

    public static function de(ConnectionInterface $db): self
    {
        return new self($db);
    }

    public static function ativo(): bool
    {
        return (bool) config('suprimentos.espelhar_legado', true);
    }

    // ------------------------------------------------------------------ solicitação

    /** Grava a solicitação e os itens no cadastro antigo e guarda os ids nas tabelas sup_*. Devolve o id legado (ou null se desligado). */
    public function criarSolicitacao($emp, $sup, array $itens, callable $desfazer): ?int
    {
        if (!self::ativo()) {
            return null;
        }
        $db = $this->db; $agora = date('Y-m-d H:i:s');
        $sid = (int) $db->table('solicitacao_compras')->insertGetId(['nr_solicitacao' => $sup->numero, 'codigo_centro' => null, 'sequencia_centro' => null, 'id_centro_custo' => $emp->ca_cod, 'id_conta' => null,
            'data_solicitacao' => date('Y-m-d'), 'data_necessidade' => $sup->data_necessidade, 'status' => 'SOLICITADO', 'obs' => $sup->obs, 'usuario_id' => auth()->id(), 'enviada_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora]);
        $desfazer(function () use ($db, $sid, $sup) {
            $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $sid)->delete();
            $db->table('solicitacao_compras')->where('id', $sid)->delete();
            $db->table('sup_solicitacoes')->where('id', $sup->id)->update(['solicitacao_id' => null]);
        });
        $db->table('sup_solicitacoes')->where('id', $sup->id)->update(['solicitacao_id' => $sid]);
        foreach ($itens as $i) {
            $iid = (int) $db->table('solicitacao_compra_items')->insertGetId(['solicitacao_compra_id' => $sid, 'produto_id' => $i['prod_id'], 'descricao' => mb_substr($i['descricao'], 0, 255), 'und' => $i['und'], 'quantidade' => $i['quantidade'],
                'quantidade_atendida' => 0, 'quantidade_saldo' => $i['quantidade'], 'data_necessidade' => $i['data_necessidade'], 'status' => 'PENDENTE', 'obs' => $i['excedente'] ? 'Excedente autorizado' : null, 'created_at' => $agora, 'updated_at' => $agora]);
            $db->table('sup_solicitacao_itens')->where('id', $i['id'])->update(['solicitacao_item_id' => $iid]);
        }
        return $sid;
    }

    /**
     * Compara a solicitação com a cópia no cadastro antigo e adota o que mudou lá: cancelamento (se nada foi pedido aqui) e quantidade
     * atendida a mais (pedido feito na tela antiga). Se a cópia ficou ATRÁS de sup_*, empurra o valor correto. Devolve frases do que fez.
     */
    public function reconciliar(int $supId): array
    {
        if (!self::ativo()) {
            return [];
        }
        $db = $this->db; $notas = [];
        $s = $db->table('sup_solicitacoes')->where('id', $supId)->lockForUpdate()->first();
        if (!$s || !$s->solicitacao_id) {
            return [];
        }
        $leg = $db->table('solicitacao_compras')->where('id', $s->solicitacao_id)->lockForUpdate()->first();
        if (!$leg) {
            return ['A cópia da solicitação não existe mais no cadastro antigo.'];
        }
        $agora = date('Y-m-d H:i:s');
        if ($leg->status === config('suprimentos.status_legado_cancelado') && $s->situacao === 'ATIVA') {
            $temPedido = $db->table('sup_pedidos')->where('sup_solicitacao_id', $supId)->where('situacao', '<>', 'CANCELADO')->exists();
            if (!$temPedido) {
                $db->table('sup_solicitacoes')->where('id', $supId)->update(['situacao' => 'CANCELADA', 'cancelada_em' => $agora, 'motivo_cancelamento' => 'Cancelada no cadastro antigo de compras.', 'updated_at' => now()]);
                $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $supId)->update(['situacao' => 'CANCELADO']);
                return ['Solicitação cancelada no cadastro antigo: o cancelamento foi adotado.'];
            }
        }
        $mudou = false;
        foreach ($db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $supId)->whereNotNull('solicitacao_item_id')->lockForUpdate()->get() as $i) {
            $li = $db->table('solicitacao_compra_items')->where('id', $i->solicitacao_item_id)->first();
            if (!$li) {
                continue;
            }
            $la = (float) $li->quantidade_atendida; $sa = (float) $i->quantidade_atendida;
            if ($la > $sa + 0.0005) {
                $saldo = max(0.0, (float) $i->quantidade - $la);
                $db->table('sup_solicitacao_itens')->where('id', $i->id)->update(['quantidade_atendida' => $la, 'quantidade_saldo' => $saldo, 'situacao' => $saldo <= 0 ? 'ATENDIDO' : 'PARCIAL']);
                $notas[] = 'Item "' . $li->descricao . '": ' . $this->q($la - $sa) . ' atendido(s) no cadastro antigo foram adotados no saldo.';
                $mudou = true;
            } elseif ($la < $sa - 0.0005) {
                $db->table('solicitacao_compra_items')->where('id', $li->id)->update(['quantidade_atendida' => $i->quantidade_atendida, 'quantidade_saldo' => $i->quantidade_saldo, 'updated_at' => $agora]);
                $notas[] = 'Item "' . $li->descricao . '": a cópia no cadastro antigo estava atrasada e foi corrigida.';
            }
        }
        if ($mudou) {
            // o cadastro antigo atendeu algo: o cabeçalho de sup_* é recalculado e o status da cópia acompanha
            $this->recalcularCabecalho($supId);
            $this->aplicarSolicitacao($supId);
        }
        return $notas;
    }

    /** Com a cópia ligada, a solicitação só é cancelada pelo módulo enquanto o cadastro antigo ainda a tem como SOLICITADO (não em análise, nem atendida lá). */
    public function exigirSolicitacaoCancelavel($s): void
    {
        if (!self::ativo() || !$s->solicitacao_id) {
            return;
        }
        $leg = $this->db->table('solicitacao_compras')->where('id', $s->solicitacao_id)->first();
        if ($leg && !in_array($leg->status, config('suprimentos.status_legado_cancelavel'), true)) {
            throw new TerrenoException('A solicitação está "' . $leg->status . '" no cadastro de compras: só se cancela enquanto está SOLICITADO.');
        }
    }

    /** Recalcula o atendimento da solicitação a partir dos itens de sup_*. */
    public function recalcularCabecalho(int $supId): void
    {
        $db = $this->db;
        $its = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $supId)->where('situacao', '<>', 'CANCELADO')->get(['quantidade_atendida', 'quantidade_saldo']);
        if ($its->isEmpty()) {
            return;
        }
        $pend = $its->filter(function ($x) { return (float) $x->quantidade_saldo > 0.0005; })->count();
        $atend = (float) $its->sum('quantidade_atendida');
        $at = $pend === 0 ? 'ATENDIDA' : ($atend > 0.0005 ? 'PARCIAL' : 'PENDENTE');
        $db->table('sup_solicitacoes')->where('id', $supId)->update(['atendimento' => $at, 'atendida_em' => $at === 'ATENDIDA' ? date('Y-m-d H:i:s') : null, 'updated_at' => now()]);
    }

    /** Empurra para a cópia legada o estado atual da solicitação em sup_*. */
    public function aplicarSolicitacao(int $supId): void
    {
        if (!self::ativo()) {
            return;
        }
        $db = $this->db; $agora = date('Y-m-d H:i:s');
        $s = $db->table('sup_solicitacoes')->where('id', $supId)->first();
        if (!$s || !$s->solicitacao_id) {
            return;
        }
        $map = ['PENDENTE' => 'PENDENTE', 'PARCIAL' => 'PARCIAL', 'ATENDIDO' => 'ATENDIDO', 'CANCELADO' => 'CANCELADO'];
        foreach ($db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $supId)->whereNotNull('solicitacao_item_id')->get() as $i) {
            $db->table('solicitacao_compra_items')->where('id', $i->solicitacao_item_id)->update(['quantidade_atendida' => $i->quantidade_atendida, 'quantidade_saldo' => $i->quantidade_saldo, 'status' => $map[$i->situacao] ?? 'PENDENTE', 'updated_at' => $agora]);
        }
        if ($s->situacao === 'CANCELADA') {
            $st = config('suprimentos.status_legado_cancelado');
        } else {
            $st = $s->atendimento === 'ATENDIDA' ? 'PEDIDO GERADO' : ($s->atendimento === 'PARCIAL' ? 'PARCIAL' : 'SOLICITADO');
        }
        $db->table('solicitacao_compras')->where('id', $s->solicitacao_id)->update(['status' => $st, 'atendida_em' => $s->atendimento === 'ATENDIDA' ? ($s->atendida_em ?: $agora) : null, 'cancelada_em' => $s->situacao === 'CANCELADA' ? ($s->cancelada_em ?: $agora) : null, 'updated_at' => $agora]);
    }

    // ------------------------------------------------------------------ pedido

    /** Grava o pedido emitido no cadastro antigo (pedido, itens e histórico). Devolve ['pedido_id' => id|null]. */
    public function emitirPedido($p, array $itens, $sol, string $nr, callable $desfazer): array
    {
        if (!self::ativo() || !$sol->solicitacao_id) {
            return ['pedido_id' => null];
        }
        $db = $this->db; $agora = date('Y-m-d H:i:s');
        $leg = $db->table('solicitacao_compras')->where('id', $sol->solicitacao_id)->first();
        if (!$leg) {
            return ['pedido_id' => null];
        }
        $pedId = (int) $db->table('pedido')->insertGetId(['solicitacao_compra_id' => $sol->solicitacao_id, 'fornecedor_id' => $p->fornecedor_cli, 'id_centro_custo' => $leg->id_centro_custo, 'id_conta' => $p->conta_id, 'nr_pedido' => $nr, 'data_pedido' => date('Y-m-d'),
            'data_entrega' => $p->data_entrega, 'status' => 'ABERTO', 'cond_pgto' => $p->cond_pgto, 'subtotal_bruto' => $p->valor_itens, 'desconto_total' => 0, 'frete' => $p->frete, 'total' => $p->total,
            'obs' => mb_substr('Suprimentos ' . $p->numero . ' — cotação adjudicada; solicitação ' . $sol->numero, 0, 250), 'created_at' => $agora, 'updated_at' => $agora]);
        $desfazer(function () use ($db, $pedId) {
            $db->table('pedido_historico')->where('pedido_id', $pedId)->delete();
            $db->table('pedido_items')->where('pedido_id', $pedId)->delete();
            $db->table('pedido')->where('id', $pedId)->delete();
        });
        foreach ($itens as $i) {
            $si = $db->table('sup_solicitacao_itens')->where('id', $i['sol_item_id'])->first();
            $li = $si && $si->solicitacao_item_id ? $db->table('solicitacao_compra_items')->where('id', $si->solicitacao_item_id)->first() : null;
            if (!$li) {
                continue;
            }
            $iid = (int) $db->table('pedido_items')->insertGetId(['pedido_id' => $pedId, 'solicitacao_compra_item_id' => $li->id, 'produto_id' => $li->produto_id, 'descricao' => mb_substr($li->descricao, 0, 255), 'und' => $li->und, 'quantidade' => $i['quantidade'],
                'valor_unitario' => $i['vlr_unit'], 'desconto_tipo' => 'V', 'desconto_valor' => 0, 'desconto_calculado' => 0, 'valor_total' => $i['valor_total'], 'quantidade_recebida' => 0, 'quantidade_saldo' => $i['quantidade'],
                'data_entrega' => $p->data_entrega, 'data_entrega_informada' => $p->data_entrega, 'created_at' => $agora, 'updated_at' => $agora]);
            $db->table('sup_pedido_itens')->where('id', $i['id'])->update(['pedido_item_id' => $iid]);
        }
        $db->table('pedido_historico')->insert(['pedido_id' => $pedId, 'evento' => 'SUPRIMENTOS_EMITIDO', 'descricao' => 'Emitido pelo módulo Suprimentos (' . $p->numero . ')', 'status_anterior' => null, 'status_novo' => 'ABERTO', 'usuario_id' => auth()->id(), 'created_at' => $agora]);
        return ['pedido_id' => $pedId];
    }

    /** Cancela a cópia do pedido. Recusa se o cadastro antigo já mexeu no pedido ou recebeu mercadoria. */
    public function exigirPedidoCancelavel($p): void
    {
        if (!self::ativo() || !$p->pedido_id) {
            return;
        }
        $db = $this->db;
        $leg = $db->table('pedido')->where('id', $p->pedido_id)->lockForUpdate()->first();
        if (!$leg) {
            throw new TerrenoException('O pedido não existe mais no cadastro de compras.');
        }
        if ($leg->status !== 'ABERTO') {
            throw new TerrenoException('O pedido está "' . $leg->status . '" no cadastro de compras: só se cancela com status ABERTO.');
        }
        if ($this->temRecebimento((int) $p->pedido_id)) {
            throw new TerrenoException('O pedido já teve recebimento de mercadoria: não pode ser cancelado.');
        }
    }

    public function cancelarPedido($p): void
    {
        if (!self::ativo() || !$p->pedido_id) {
            return;
        }
        $db = $this->db; $agora = date('Y-m-d H:i:s');
        $db->table('pedido')->where('id', $p->pedido_id)->update(['status' => 'CANCELADO', 'updated_at' => $agora]);
        $db->table('pedido_historico')->insert(['pedido_id' => $p->pedido_id, 'evento' => 'SUPRIMENTOS_CANCELADO', 'descricao' => 'Cancelado pelo módulo Suprimentos (' . $p->numero . ')', 'status_anterior' => 'ABERTO', 'status_novo' => 'CANCELADO', 'usuario_id' => auth()->id(), 'created_at' => $agora]);
    }

    /** O número já existe em pedido (cadastro antigo)? Só consulta se o espelho está ligado. */
    public function nrPedidoExiste(string $nr): bool
    {
        return self::ativo() && $this->db->table('pedido')->where('nr_pedido', $nr)->exists();
    }

    // ------------------------------------------------------------------ nota fiscal e recebimento (etapa 4)

    /** A chave da NF-e já foi importada no cadastro antigo e a nota ainda existe lá? */
    public function chaveImportada(string $chave): bool
    {
        if (!self::ativo()) {
            return false;
        }
        $r = $this->db->table('nfc_xml')->where('chave', $chave)->first();
        return $r && $r->id_nfc && $this->db->table('nfc')->where('Id', $r->id_nfc)->exists();
    }

    /** Quanto cada item de pedido (id legado) já recebeu por notas lançadas NA TELA ANTIGA (fora as que o módulo espelhou). */
    public function recebidoLegadoPorItem(array $legItemIds): array
    {
        $legItemIds = array_values(array_filter(array_map('intval', $legItemIds)));
        if (!self::ativo() || !$legItemIds) {
            return [];
        }
        $proprias = $this->db->table('sup_notas')->whereNotNull('nfc_id')->pluck('nfc_id')->all();
        $q = $this->db->table('nfc_itens as ni')->join('nfc as n', 'n.Id', '=', 'ni.id_nfc')->whereIn('ni.pedido_item_id', $legItemIds)
            ->where(function ($w) { $w->whereNull('n.tipo_nota')->orWhere('n.tipo_nota', '<>', 'Devolução'); });
        if ($proprias) {
            $q->whereNotIn('ni.id_nfc', $proprias);
        }
        return $q->groupBy('ni.pedido_item_id')->selectRaw('ni.pedido_item_id as pid, SUM(ni.qtd) as q')->pluck('q', 'pid')->map(function ($v) { return (float) $v; })->all();
    }

    /**
     * Copia a nota lançada no módulo para o cadastro antigo (nfc, nfc_itens, pedido_recebimentos, nfc_xml) e deixa o pedido legado
     * recalculado, para os relatórios fiscais e o recebimento antigos enxergarem a nota. Devolve nfc.Id (ou null se desligado).
     */
    public function espelharNota(int $notaId, callable $desfazer): ?int
    {
        if (!self::ativo()) {
            return null;
        }
        $db = $this->db; $agora = date('Y-m-d H:i:s');
        $n = $db->table('sup_notas')->where('id', $notaId)->first();
        $itens = $db->table('sup_nota_itens')->where('nota_id', $notaId)->orderBy('id')->get();
        $peds = $db->table('sup_pedido_itens as i')->join('sup_pedidos as p', 'p.id', '=', 'i.pedido_id')->whereIn('i.id', $itens->pluck('pedido_item_id')->all() ?: [0])->get(['i.id', 'i.pedido_item_id as leg_item', 'p.pedido_id as leg_pedido'])->keyBy('id');
        $legPed = $peds->pluck('leg_pedido')->filter()->unique()->values();
        $nfc = (int) $db->table('nfc')->insertGetId(['id_fornecedor' => $n->fornecedor_cli, 'dt_emissao' => $n->emissao, 'dt_chegada' => $n->entrada, 'nr_nota' => mb_substr($n->numero, 0, 50), 'vl_despesas' => (float) $n->frete + (float) $n->outras_despesas,
            'vl_desconto' => $n->desconto, 'vl_total' => $n->valor_total, 'id_centro_custo' => $n->ca_cod, 'id_conta' => $n->conta_id, 'nr_serie' => mb_substr($n->serie ?: 'CONTA', 0, 5), 'cond_pagamento' => null, 'nf_id_origem' => 0,
            'tipo_nota' => 'Compra', 'pedido_id' => $legPed->first(), 'created_at' => $agora, 'updated_at' => $agora]);
        $criados = ['itens' => [], 'rec' => []];
        $desfazer(function () use ($db, $nfc) {
            $db->table('pedido_recebimentos')->where('nfc_id', $nfc)->delete();
            $db->table('nfc_itens')->where('id_nfc', $nfc)->delete();
            $db->table('nfc')->where('Id', $nfc)->delete();
            $db->table('nfc_xml')->where('id_nfc', $nfc)->update(['id_nfc' => null, 'status' => 'conferencia']);
        });
        $db->table('sup_notas')->where('id', $notaId)->update(['nfc_id' => $nfc]);
        $nfcItemPorPedItem = [];
        foreach ($itens as $i) {
            $p = $peds[$i->pedido_item_id] ?? null;
            $legItem = $p && $p->leg_item ? (int) $p->leg_item : null;
            $iid = (int) $db->table('nfc_itens')->insertGetId(['id_nfc' => $nfc, 'id_prod' => $i->prod_id, 'und' => mb_substr($i->unidade, 0, 20), 'qtd' => $i->quantidade, 'vl_unt' => $i->vlr_unit, 'vl_total' => $i->valor_total,
                'vl_despesa_rateada' => $i->despesa_rateada, 'vl_desconto_item' => $i->desconto, 'vl_custo_operacao' => round((float) $i->valor_total - (float) $i->desconto + (float) $i->despesa_rateada, 2), 'id_centro_custo' => $n->ca_cod,
                'nf_id_origem' => 0, 'nf_itens_id_origem' => 0, 'und_xml' => $i->und_xml, 'qtd_xml' => $i->qtd_xml, 'conversor' => $i->conversor, 'pedido_id' => $p ? $p->leg_pedido : null, 'pedido_item_id' => $legItem, 'created_at' => $agora, 'updated_at' => $agora]);
            $nfcItemPorPedItem[$i->pedido_item_id] = $nfcItemPorPedItem[$i->pedido_item_id] ?? $iid;
        }
        foreach ($db->table('sup_recebimentos')->where('nota_id', $notaId)->where('situacao', 'REGISTRADO')->get() as $r) {
            foreach ($db->table('sup_recebimento_itens as ri')->join('sup_pedido_itens as pi', 'pi.id', '=', 'ri.pedido_item_id')->join('sup_pedidos as p', 'p.id', '=', 'pi.pedido_id')->where('ri.recebimento_id', $r->id)->get(['ri.*', 'pi.pedido_item_id as leg_item', 'pi.quantidade as qtd_pedida', 'p.pedido_id as leg_pedido']) as $ri) {
                if (!$ri->leg_item || !$ri->leg_pedido) {
                    continue;
                }
                $db->table('pedido_recebimentos')->insert(['pedido_id' => $ri->leg_pedido, 'pedido_item_id' => $ri->leg_item, 'nfc_id' => $nfc, 'nfc_item_id' => $nfcItemPorPedItem[$ri->pedido_item_id] ?? null, 'qtd_pedida' => $ri->qtd_pedida,
                    'qtd_saldo_anterior' => $ri->saldo_anterior, 'qtd_nota' => $ri->quantidade, 'qtd_saldo_posterior' => $ri->saldo_posterior, 'qtd_excesso' => $ri->excesso, 'valor_unit_pedido' => $ri->valor_unit_pedido, 'valor_unit_nota' => (float) $ri->valor_unit_nota,
                    'divergencia_preco' => $ri->divergencia_preco, 'justificativa' => $ri->justificativa, 'usuario_id' => auth()->id(), 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }
        if ($n->chave_acesso) {
            $x = $db->table('nfc_xml')->where('chave', $n->chave_acesso)->first();
            $dados = ['hash_sha256' => $n->xml_hash, 'arquivo' => mb_substr(basename((string) $n->xml_caminho), 0, 120), 'numero_nf' => mb_substr($n->numero, 0, 12), 'cnpj_emitente' => null, 'fornecedor_id' => $n->fornecedor_cli, 'vl_nf' => $n->valor_total, 'id_nfc' => $nfc, 'status' => 'gravada', 'usuario_id' => auth()->id(), 'updated_at' => $agora];
            if ($x) {
                $db->table('nfc_xml')->where('id', $x->id)->update($dados);
            } else {
                $db->table('nfc_xml')->insert($dados + ['chave' => $n->chave_acesso, 'created_at' => $agora]);
            }
        }
        $this->recalcularPedidosLegados($legPed->all());
        return $nfc;
    }

    /** Desfaz a cópia da nota no cadastro antigo (como a exclusão de nota de lá) e recalcula os pedidos afetados. */
    public function removerNota(int $nfcId): void
    {
        if (!self::ativo() || !$nfcId) {
            return;
        }
        $db = $this->db;
        $peds = $db->table('nfc_itens')->where('id_nfc', $nfcId)->whereNotNull('pedido_id')->distinct()->pluck('pedido_id')->all();
        $db->table('pedido_recebimentos')->where('nfc_id', $nfcId)->delete();
        $db->table('nfc_itens')->where('id_nfc', $nfcId)->delete();
        $db->table('nfc')->where('Id', $nfcId)->delete();
        $db->table('nfc_xml')->where('id_nfc', $nfcId)->update(['id_nfc' => null, 'status' => 'conferencia', 'updated_at' => now()]);
        $this->recalcularPedidosLegados($peds);
    }

    /** O recalculo do pedido antigo é o do próprio cadastro antigo (PedidoRecebimentoService): o espelho só o aciona. */
    private function recalcularPedidosLegados(array $ids): void
    {
        $svc = app(\App\Services\Pedido\PedidoRecebimentoService::class);
        foreach (array_unique(array_filter(array_map('intval', $ids))) as $pid) {
            $svc->recalcular($pid);
        }
    }

    /** Encerra o pedido na cópia antiga (com a mesma justificativa). */
    public function encerrarPedidoLegado($p, string $justificativa): void
    {
        if (!self::ativo() || !$p->pedido_id) {
            return;
        }
        app(\App\Services\Pedido\PedidoRecebimentoService::class)->encerrar((int) $p->pedido_id, $justificativa);
    }

    // ------------------------------------------------------------------ leitura (o que o cadastro antigo sabe e sup_* ainda não: recebimento)

    public function temRecebimento(int $pedidoId): bool
    {
        if (!self::ativo()) {
            return false;
        }
        return (float) $this->db->table('pedido_items')->where('pedido_id', $pedidoId)->sum('quantidade_recebida') > 0.0005 || $this->db->table('pedido_recebimentos')->where('pedido_id', $pedidoId)->exists();
    }

    public function pedidos(array $ids): Collection
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        return self::ativo() && $ids ? $this->db->table('pedido')->whereIn('id', $ids)->get()->keyBy('id') : collect();
    }

    public function itensDosPedidos(array $ids): Collection
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        return self::ativo() && $ids ? $this->db->table('pedido_items')->whereIn('pedido_id', $ids)->get()->groupBy('pedido_id') : collect();
    }

    /** pedido_items por id (quantidade recebida e valor unitário). */
    public function recebimentoPorItem(array $itemIds): Collection
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds)));
        return self::ativo() && $itemIds ? $this->db->table('pedido_items')->whereIn('id', $itemIds)->get(['id', 'quantidade_recebida', 'valor_unitario'])->keyBy('id') : collect();
    }

    public function notasDoPedido(int $pedidoId): array
    {
        return self::ativo() ? $this->db->table('pedido_recebimentos')->where('pedido_id', $pedidoId)->whereNotNull('nfc_id')->distinct()->pluck('nfc_id')->all() : [];
    }

    public function statusSolicitacoes(array $legIds): Collection
    {
        $legIds = array_values(array_filter(array_map('intval', $legIds)));
        return self::ativo() && $legIds ? $this->db->table('solicitacao_compras')->whereIn('id', $legIds)->pluck('status', 'id') : collect();
    }

    /** Quantos pedidos existem no cadastro antigo por solicitação (id legado => n). */
    public function pedidosPorSolicitacao(array $legIds): array
    {
        $legIds = array_values(array_filter(array_map('intval', $legIds)));
        return self::ativo() && $legIds ? $this->db->table('pedido')->whereIn('solicitacao_compra_id', $legIds)->selectRaw('solicitacao_compra_id as sid, COUNT(*) as n')->groupBy('solicitacao_compra_id')->pluck('n', 'sid')->all() : [];
    }

    private function q($v): string
    {
        return number_format((float) $v, 4, ',', '.');
    }
}
