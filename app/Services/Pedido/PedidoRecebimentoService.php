<?php

namespace App\Services\Pedido;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Varias notas fiscais para o mesmo pedido, vinculadas POR ITEM.
 *
 * Fonte da verdade do recebimento: nfc_itens.pedido_item_id (+ nfc.tipo_nota <> 'Devolução').
 * pedido_items.quantidade_recebida / quantidade_saldo e pedido.status sao sempre RECALCULADOS a partir dela,
 * por isso excluir ou editar uma nota nunca duplica nem perde recebimento.
 *
 * Situacao do pedido (valor gravado em pedido.status, compativel com as telas atuais):
 *   ABERTO     = aguardando (nada recebido)
 *   PARCIAL    = recebido parcialmente
 *   ATENDIDO   = integral (todos os itens com saldo zero)
 *   DIVERGENTE = recebido acima do pedido ou com valor unitario divergente
 *   ENCERRADO  = encerrado manualmente (com justificativa); o recalculo nao o reabre
 */
class PedidoRecebimentoService
{
    const EPS = 0.0005;
    const TOLERANCIA_PRECO = 0.01;

    const ROTULOS = [
        'ABERTO' => 'Aguardando', 'PARCIAL' => 'Parcial', 'ATENDIDO' => 'Integral',
        'DIVERGENTE' => 'Divergente', 'ENCERRADO' => 'Encerrado',
    ];

    private function db()
    {
        return DB::connection(session()->has('base') ? session('base') : config('database.default'));
    }

    private function num($v): float
    {
        if (is_string($v)) {
            $v = trim($v);
            if (strpos($v, ',') !== false) {
                $v = str_replace(',', '.', str_replace('.', '', $v));
            }
        }
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /* ------------------------------------------------------------------ recebido / saldo */

    /** Quantidade ja recebida de um item de pedido por notas de compra (opcionalmente ignorando uma nota). */
    public function recebidoDoItem(int $pedidoItemId, ?int $ignorarNfc = null): float
    {
        $q = $this->db()->table('nfc_itens as ni')->join('nfc as n', 'n.Id', '=', 'ni.id_nfc')
            ->where('ni.pedido_item_id', $pedidoItemId)
            ->where(function ($w) { $w->whereNull('n.tipo_nota')->orWhere('n.tipo_nota', '<>', 'Devolução'); });
        if ($ignorarNfc) {
            $q->where('ni.id_nfc', '<>', $ignorarNfc);
        }
        return (float) $q->sum('ni.qtd');
    }

    /* ------------------------------------------------------------------ candidatos (importacao XML / chooser) */

    /**
     * Pedidos compativeis: mesmo fornecedor, produto e com saldo (descontando o que a PROPRIA nota ja tinha lancado).
     * Nunca decide sozinho: devolve as opcoes para selecao explicita.
     */
    public function candidatos(int $fornecedor, array $produtoIds, ?int $centroCusto = null, ?int $nfcId = null): array
    {
        $produtoIds = array_values(array_unique(array_filter(array_map('intval', $produtoIds))));
        if (!$fornecedor || !$produtoIds) {
            return [];
        }
        $itens = $this->db()->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')
            ->where('p.fornecedor_id', $fornecedor)
            ->whereIn('pi.produto_id', $produtoIds)
            ->where(function ($w) { $w->whereNull('p.status')->orWhere('p.status', '<>', 'ENCERRADO'); })
            ->orderBy('p.data_pedido', 'desc')->orderBy('p.id', 'desc')
            ->select('pi.id as pedido_item_id', 'pi.pedido_id', 'pi.produto_id', 'pi.descricao', 'pi.und', 'pi.quantidade', 'pi.valor_unitario', 'pi.valor_total',
                'p.nr_pedido', 'p.obra', 'p.etapa', 'p.status', 'p.id_centro_custo', 'p.data_pedido')
            ->limit(300)->get();

        $saida = [];
        foreach ($itens as $i) {
            $recebida = $this->recebidoDoItem((int) $i->pedido_item_id, $nfcId);
            $saldo = (float) $i->quantidade - $recebida;
            $jaDaNota = $nfcId ? $this->db()->table('nfc_itens')->where('id_nfc', $nfcId)->where('pedido_item_id', $i->pedido_item_id)->exists() : false;
            if ($saldo <= self::EPS && !$jaDaNota) {
                continue;
            }
            $qtd = (float) $i->quantidade;
            $saida[(int) $i->produto_id][] = [
                'pedido_item_id' => (int) $i->pedido_item_id, 'pedido_id' => (int) $i->pedido_id, 'nr_pedido' => $i->nr_pedido,
                'obra' => $i->obra, 'status' => $i->status, 'data_pedido' => $i->data_pedido,
                'centro_custo' => (int) $i->id_centro_custo, 'cc_confere' => $centroCusto ? ((int) $i->id_centro_custo === $centroCusto) : null,
                'und' => trim((string) $i->und), 'qtd_pedida' => $qtd, 'qtd_recebida' => round($recebida, 3), 'saldo_anterior' => round($saldo, 3),
                'valor_unit' => $qtd > 0 ? round((float) $i->valor_total / $qtd, 4) : (float) $i->valor_unitario,
            ];
        }
        return $saida;
    }

    /* ------------------------------------------------------------------ validacao da requisicao da NF */

    /**
     * Le pedido_item_id[] / justificativa_excesso[] do request da NF (arrays posicionais iguais aos de Produto[]).
     * Retorna ['links'=>[], 'erros'=>[], 'excessos'=>[], 'precos'=>[], 'avisos'=>[]].
     */
    public function validarRequisicao(Request $r, ?int $nfcId = null): array
    {
        $out = ['links' => [], 'erros' => [], 'excessos' => [], 'precos' => [], 'avisos' => []];
        $ids = (array) $r->input('pedido_item_id', []);
        $just = (array) $r->input('justificativa_excesso', []);
        $prods = (array) $r->input('Produto', []);
        $qtds = (array) $r->input('qtd', []);
        $qtdXml = (array) $r->input('qtdXml', []);
        $totais = (array) $r->input('total', []);
        $fornecedor = (int) $r->input('fornecedor');
        $ca = (int) $r->input('Ca');
        $acumulado = [];

        foreach ($ids as $k => $pedidoItemId) {
            $pedidoItemId = (int) $pedidoItemId;
            if ($pedidoItemId <= 0) {
                continue;
            }
            $pos = $k + 1;
            $produto = (int) ($prods[$k] ?? 0);
            $qtd = $this->num($qtds[$k] ?? 0);
            if ($qtd <= 0) {
                $qtd = $this->num($qtdXml[$k] ?? 0);
            }
            $total = $this->num($totais[$k] ?? 0);
            $unitNota = $qtd > 0 ? $total / $qtd : 0;

            $pi = $this->db()->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')
                ->where('pi.id', $pedidoItemId)
                ->select('pi.*', 'p.nr_pedido', 'p.fornecedor_id', 'p.status as pedido_status', 'p.id_centro_custo as pedido_cc')->first();
            if (!$pi) {
                $out['erros'][] = "Item {$pos}: o item de pedido informado não existe.";
                continue;
            }
            if ((int) $pi->produto_id !== $produto) {
                $out['erros'][] = "Item {$pos}: o produto {$produto} não consta no pedido {$pi->nr_pedido} (o item do pedido é o produto {$pi->produto_id}).";
                continue;
            }
            if ($fornecedor && (int) $pi->fornecedor_id !== $fornecedor) {
                $out['erros'][] = "Item {$pos}: o pedido {$pi->nr_pedido} pertence a outro fornecedor.";
                continue;
            }
            if ($pi->pedido_status === 'ENCERRADO') {
                $out['erros'][] = "Item {$pos}: o pedido {$pi->nr_pedido} está encerrado.";
                continue;
            }
            if ($ca && (int) $pi->pedido_cc && (int) $pi->pedido_cc !== $ca) {
                $out['avisos'][] = "Item {$pos}: o centro de custo da nota difere do pedido {$pi->nr_pedido}.";
            }

            $recebidaOutras = $this->recebidoDoItem($pedidoItemId, $nfcId);
            $jaNaRequisicao = $acumulado[$pedidoItemId] ?? 0;
            $saldoAnterior = (float) $pi->quantidade - $recebidaOutras - $jaNaRequisicao;
            $acumulado[$pedidoItemId] = $jaNaRequisicao + $qtd;
            $saldoPosterior = $saldoAnterior - $qtd;
            $excesso = max(0, -$saldoPosterior);
            $qPed = (float) $pi->quantidade;
            $unitPed = $qPed > 0 ? (float) $pi->valor_total / $qPed : (float) $pi->valor_unitario;
            $divPreco = abs($unitNota - $unitPed) > self::TOLERANCIA_PRECO;
            $justificativa = trim((string) ($just[$k] ?? ''));

            if ($excesso > self::EPS) {
                $out['excessos'][] = ['pos' => $pos, 'pedido' => $pi->nr_pedido, 'descricao' => $pi->descricao, 'excesso' => round($excesso, 3), 'saldo' => round(max($saldoAnterior, 0), 3), 'qtd' => $qtd];
                if ($justificativa === '') {
                    $out['erros'][] = "Item {$pos}: quantidade {$qtd} acima do saldo ({$saldoAnterior}) do pedido {$pi->nr_pedido}; informe a justificativa.";
                }
            }
            if ($divPreco) {
                $out['precos'][] = ['pos' => $pos, 'pedido' => $pi->nr_pedido, 'descricao' => $pi->descricao, 'unit_pedido' => round($unitPed, 4), 'unit_nota' => round($unitNota, 4)];
            }

            $out['links'][] = [
                'pos' => $k, 'pedido_id' => (int) $pi->pedido_id, 'pedido_item_id' => $pedidoItemId, 'qtd' => $qtd,
                'qtd_pedida' => $qPed, 'saldo_anterior' => $saldoAnterior, 'saldo_posterior' => $saldoPosterior, 'excesso' => $excesso,
                'unit_pedido' => $unitPed, 'unit_nota' => $unitNota, 'divergencia_preco' => $divPreco, 'justificativa' => $justificativa !== '' ? $justificativa : null,
                'nr_pedido' => $pi->nr_pedido,
            ];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ aplicar (apos gravar nfc / nfc_itens) */

    /** Pedidos hoje ligados a uma nota (antes de editar/excluir). */
    public function pedidosDaNota(int $nfcId): array
    {
        return $this->db()->table('nfc_itens')->where('id_nfc', $nfcId)->whereNotNull('pedido_id')->where('pedido_id', '>', 0)
            ->distinct()->pluck('pedido_id')->map(function ($v) { return (int) $v; })->all();
    }

    /**
     * Liga os itens recem-gravados da nota (na ordem do formulario) aos itens de pedido escolhidos.
     * Recria os registros da nota em pedido_recebimentos (idempotente) e recalcula os pedidos afetados.
     */
    public function aplicarRequisicao(int $nfcId, Request $r, array $pedidosAnteriores = []): void
    {
        $v = $this->validarRequisicao($r, $nfcId);
        $db = $this->db();
        $nota = $db->table('nfc')->where('Id', $nfcId)->first();
        $itensNota = $db->table('nfc_itens')->where('id_nfc', $nfcId)->orderBy('Id')->pluck('Id')->all();
        $usuario = Auth::id();
        $afetados = $pedidosAnteriores;

        $db->table('pedido_recebimentos')->where('nfc_id', $nfcId)->delete();
        $db->table('nfc_itens')->where('id_nfc', $nfcId)->update(['pedido_id' => null, 'pedido_item_id' => null]);

        foreach ($v['links'] as $l) {
            $nfcItemId = $itensNota[$l['pos']] ?? null;
            if (!$nfcItemId) {
                continue;
            }
            $db->table('nfc_itens')->where('Id', $nfcItemId)->update(['pedido_id' => $l['pedido_id'], 'pedido_item_id' => $l['pedido_item_id']]);
            $db->table('pedido_recebimentos')->insert([
                'pedido_id' => $l['pedido_id'], 'pedido_item_id' => $l['pedido_item_id'], 'nfc_id' => $nfcId, 'nfc_item_id' => $nfcItemId,
                'qtd_pedida' => $l['qtd_pedida'], 'qtd_saldo_anterior' => max($l['saldo_anterior'], 0), 'qtd_nota' => $l['qtd'],
                'qtd_saldo_posterior' => max($l['saldo_posterior'], 0), 'qtd_excesso' => $l['excesso'],
                'valor_unit_pedido' => $l['unit_pedido'], 'valor_unit_nota' => $l['unit_nota'], 'divergencia_preco' => $l['divergencia_preco'] ? 1 : 0,
                'justificativa' => $l['justificativa'], 'usuario_id' => $usuario, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $afetados[] = $l['pedido_id'];
        }

        $afetados = array_values(array_unique(array_map('intval', $afetados)));
        $porPedido = [];
        foreach ($v['links'] as $l) {
            $porPedido[$l['pedido_id']][] = $l;
        }
        foreach ($porPedido as $pedidoId => $ls) {
            $qtd = array_sum(array_column($ls, 'qtd'));
            $obs = [];
            foreach ($ls as $l) {
                if ($l['excesso'] > self::EPS) { $obs[] = 'quantidade acima do saldo (' . round($l['excesso'], 3) . '): ' . $l['justificativa']; }
                if ($l['divergencia_preco']) { $obs[] = 'valor unitário divergente (pedido ' . round($l['unit_pedido'], 2) . ' × nota ' . round($l['unit_nota'], 2) . ')'; }
            }
            $this->historico($pedidoId, $nfcId, count($pedidosAnteriores) && in_array($pedidoId, $pedidosAnteriores, true) ? 'NF_EDITADA' : 'NF_VINCULADA',
                'NF ' . ($nota->nr_nota ?? $nfcId) . ' vinculada a ' . count($ls) . ' item(ns), ' . round($qtd, 3) . ' un.' . ($obs ? ' Alertas: ' . implode('; ', $obs) . '.' : ''));
        }
        // pedidos que a nota deixou de atender na edicao
        foreach (array_diff($pedidosAnteriores, array_keys($porPedido)) as $pedidoId) {
            $this->historico((int) $pedidoId, $nfcId, 'NF_DESVINCULADA', 'NF ' . ($nota->nr_nota ?? $nfcId) . ' deixou de atender este pedido (edição da nota).');
        }
        foreach ($afetados as $pedidoId) {
            $this->recalcular($pedidoId);
        }
    }

    /** Antes de apagar a nota: guarda os pedidos afetados. Depois de apagar: recalcula e registra. */
    public function aoExcluirNota(int $nfcId, array $pedidos, string $nrNota): void
    {
        $db = $this->db();
        $db->table('pedido_recebimentos')->where('nfc_id', $nfcId)->delete();
        foreach ($db->table('nfc_anexos')->where('nfc_id', $nfcId)->get() as $a) {
            $arq = storage_path('app/' . $a->caminho);
            if (is_file($arq)) { @unlink($arq); }
        }
        $db->table('nfc_anexos')->where('nfc_id', $nfcId)->delete();
        foreach (array_unique($pedidos) as $pedidoId) {
            $this->historico((int) $pedidoId, $nfcId, 'NF_EXCLUIDA', "NF {$nrNota} excluída; saldo do pedido recalculado.");
            $this->recalcular((int) $pedidoId);
        }
    }

    /* ------------------------------------------------------------------ recalculo / status */

    public function recalcular(int $pedidoId): ?string
    {
        $db = $this->db();
        $pedido = $db->table('pedido')->where('id', $pedidoId)->first();
        if (!$pedido) {
            return null;
        }
        $itens = $db->table('pedido_items')->where('pedido_id', $pedidoId)->get();
        $temExcesso = false;
        $temRecebido = false;
        $temSaldo = false;
        foreach ($itens as $i) {
            $recebida = $this->recebidoDoItem((int) $i->id);
            $saldo = max(0, (float) $i->quantidade - $recebida);
            if ($recebida > (float) $i->quantidade + self::EPS) { $temExcesso = true; }
            if ($recebida > self::EPS) { $temRecebido = true; }
            if ($saldo > self::EPS) { $temSaldo = true; }
            if (abs((float) $i->quantidade_recebida - $recebida) > 0.00001 || abs((float) $i->quantidade_saldo - $saldo) > 0.00001) {
                $db->table('pedido_items')->where('id', $i->id)->update(['quantidade_recebida' => $recebida, 'quantidade_saldo' => $saldo, 'updated_at' => now()]);
            }
        }
        $divPreco = $db->table('pedido_recebimentos')->where('pedido_id', $pedidoId)->where('divergencia_preco', 1)->exists();

        if ($pedido->status === 'ENCERRADO') {
            return 'ENCERRADO';
        }
        if (!$temRecebido) { $novo = 'ABERTO'; }
        elseif ($temExcesso || $divPreco) { $novo = 'DIVERGENTE'; }
        elseif (!$temSaldo && count($itens)) { $novo = 'ATENDIDO'; }
        else { $novo = 'PARCIAL'; }

        if ($novo !== $pedido->status) {
            $db->table('pedido')->where('id', $pedidoId)->update(['status' => $novo, 'updated_at' => now()]);
            $this->historico($pedidoId, null, 'STATUS', 'Situação do pedido: ' . (self::ROTULOS[$pedido->status] ?? $pedido->status) . ' → ' . self::ROTULOS[$novo], $pedido->status, $novo);
        }
        return $novo;
    }

    public function encerrar(int $pedidoId, string $justificativa): void
    {
        $db = $this->db();
        $p = $db->table('pedido')->where('id', $pedidoId)->first();
        if (!$p) { throw new \RuntimeException('Pedido não encontrado.'); }
        if (trim($justificativa) === '') { throw new \RuntimeException('Informe a justificativa do encerramento.'); }
        $db->table('pedido')->where('id', $pedidoId)->update(['status' => 'ENCERRADO', 'updated_at' => now()]);
        $this->historico($pedidoId, null, 'ENCERRADO', 'Pedido encerrado manualmente: ' . trim($justificativa), $p->status, 'ENCERRADO');
    }

    public function reabrir(int $pedidoId, string $justificativa): void
    {
        $db = $this->db();
        $p = $db->table('pedido')->where('id', $pedidoId)->first();
        if (!$p || $p->status !== 'ENCERRADO') { throw new \RuntimeException('O pedido não está encerrado.'); }
        if (trim($justificativa) === '') { throw new \RuntimeException('Informe a justificativa da reabertura.'); }
        $db->table('pedido')->where('id', $pedidoId)->update(['status' => 'ABERTO', 'updated_at' => now()]);
        $this->historico($pedidoId, null, 'REABERTO', 'Pedido reaberto: ' . trim($justificativa), 'ENCERRADO', 'ABERTO');
        $this->recalcular($pedidoId);
    }

    public function historico(int $pedidoId, ?int $nfcId, string $evento, string $descricao, ?string $de = null, ?string $para = null): void
    {
        try {
            $this->db()->table('pedido_historico')->insert([
                'pedido_id' => $pedidoId, 'nfc_id' => $nfcId, 'evento' => $evento, 'descricao' => mb_substr($descricao, 0, 2000),
                'status_anterior' => $de, 'status_novo' => $para, 'usuario_id' => Auth::id(), 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('pedido_historico: ' . $e->getMessage());
        }
    }

    /* ------------------------------------------------------------------ resumo do pedido (aba "Notas e recebimentos") */

    public function resumo(int $pedidoId): array
    {
        $db = $this->db();
        $p = $db->table('pedido as p')->leftJoin('cli', 'cli.Cod', '=', 'p.fornecedor_id')->leftJoin('ca', 'ca.Cod', '=', 'p.id_centro_custo')
            ->where('p.id', $pedidoId)->select('p.*', 'cli.Razao as fornecedor', 'ca.Ca as centro_custo')->first();
        if (!$p) {
            throw new \RuntimeException('Pedido não encontrado.');
        }
        $itens = $db->table('pedido_items')->where('pedido_id', $pedidoId)->orderBy('id')->get();
        $links = $db->table('nfc_itens as ni')->join('nfc as n', 'n.Id', '=', 'ni.id_nfc')->where('ni.pedido_id', $pedidoId)
            ->select('ni.Id as nfc_item_id', 'ni.id_nfc', 'ni.pedido_item_id', 'ni.qtd', 'ni.vl_unt', 'ni.vl_total', 'n.nr_nota', 'n.tipo_nota')->get();

        $linhas = [];
        $totalFaturado = 0;
        foreach ($itens as $i) {
            $notas = [];
            $recebida = 0;
            foreach ($links->where('pedido_item_id', $i->id) as $l) {
                if ($l->tipo_nota === 'Devolução') { continue; }
                $recebida += (float) $l->qtd;
                $totalFaturado += (float) $l->vl_total;
                $notas[] = ['nfc_id' => (int) $l->id_nfc, 'nr_nota' => $l->nr_nota, 'qtd' => (float) $l->qtd, 'valor' => (float) $l->vl_total];
            }
            $q = (float) $i->quantidade;
            $linhas[] = [
                'id' => (int) $i->id, 'produto_id' => (int) $i->produto_id, 'descricao' => $i->descricao, 'und' => trim((string) $i->und),
                'pedida' => $q, 'recebida' => round($recebida, 3), 'saldo' => round(max($q - $recebida, 0), 3), 'excesso' => round(max($recebida - $q, 0), 3),
                'valor_unit' => $q > 0 ? round((float) $i->valor_total / $q, 4) : (float) $i->valor_unitario, 'valor_total' => (float) $i->valor_total,
                'notas' => $notas,
            ];
        }

        $nfcIds = $links->pluck('id_nfc')->unique()->values()->all();
        $notas = [];
        foreach ($db->table('nfc')->whereIn('Id', $nfcIds ?: [0])->orderBy('dt_chegada')->orderBy('Id')->get() as $n) {
            $meus = $links->where('id_nfc', $n->Id);
            $outros = $db->table('nfc_itens as ni')->join('pedido as p2', 'p2.id', '=', 'ni.pedido_id')->where('ni.id_nfc', $n->Id)->where('ni.pedido_id', '<>', $pedidoId)->distinct()->pluck('p2.nr_pedido')->all();
            $xml = $db->table('nfc_xml')->where('id_nfc', $n->Id)->first();
            $anexos = $db->table('nfc_anexos')->where('nfc_id', $n->Id)->orderBy('id')->get(['id', 'nome_original', 'tamanho', 'created_at']);
            $fluxo = $db->table('fluxo')->where('id_nfc', $n->Id)->orderBy('DataVenc')->get(['Dpl', 'DataVenc', 'Valor', 'DataPagto']);
            $notas[] = [
                'id' => (int) $n->Id, 'nr_nota' => $n->nr_nota, 'dt_emissao' => $n->dt_emissao, 'dt_chegada' => $n->dt_chegada, 'vl_total' => (float) $n->vl_total,
                'valor_do_pedido' => round($meus->sum('vl_total'), 2), 'itens_vinculados' => $meus->count(), 'outros_pedidos' => $outros,
                'origem' => $xml ? 'XML' : 'Manual', 'chave' => $xml->chave ?? null,
                'anexos' => $anexos->map(function ($a) { return ['id' => (int) $a->id, 'nome' => $a->nome_original, 'tamanho' => (int) $a->tamanho, 'data' => $a->created_at]; })->all(),
                'financeiro' => [
                    'total' => round(abs($fluxo->sum('Valor')), 2),
                    'parcelas' => $fluxo->map(function ($f) { return ['dpl' => $f->Dpl, 'vencimento' => $f->DataVenc, 'valor' => round(abs((float) $f->Valor), 2), 'pago' => !empty($f->DataPagto)]; })->all(),
                ],
            ];
        }

        $divergencias = [];
        foreach ($db->table('pedido_recebimentos as r')->join('pedido_items as pi', 'pi.id', '=', 'r.pedido_item_id')->join('nfc as n', 'n.Id', '=', 'r.nfc_id')
            ->where('r.pedido_id', $pedidoId)->where(function ($w) { $w->where('r.divergencia_preco', 1)->orWhere('r.qtd_excesso', '>', 0); })
            ->select('r.*', 'pi.descricao', 'n.nr_nota')->orderBy('r.id')->get() as $d) {
            if ((float) $d->qtd_excesso > self::EPS) {
                $divergencias[] = ['tipo' => 'Quantidade acima do saldo', 'nr_nota' => $d->nr_nota, 'nfc_id' => (int) $d->nfc_id, 'descricao' => $d->descricao, 'detalhe' => 'Excesso de ' . round((float) $d->qtd_excesso, 3) . ' (saldo era ' . round((float) $d->qtd_saldo_anterior, 3) . ').', 'justificativa' => $d->justificativa];
            }
            if ($d->divergencia_preco) {
                $divergencias[] = ['tipo' => 'Valor unitário divergente', 'nr_nota' => $d->nr_nota, 'nfc_id' => (int) $d->nfc_id, 'descricao' => $d->descricao, 'detalhe' => 'Pedido R$ ' . number_format((float) $d->valor_unit_pedido, 2, ',', '.') . ' × nota R$ ' . number_format((float) $d->valor_unit_nota, 2, ',', '.') . '.', 'justificativa' => $d->justificativa];
            }
        }

        $hist = $db->table('pedido_historico as h')->leftJoin('nfc as n', 'n.Id', '=', 'h.nfc_id')->where('h.pedido_id', $pedidoId)
            ->orderByDesc('h.id')->select('h.*', 'n.nr_nota')->limit(200)->get();
        $usuarios = DB::connection('mysql')->table('users')->whereIn('id', $hist->pluck('usuario_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id');

        $qtdTotal = array_sum(array_column($linhas, 'pedida'));
        $qtdRec = 0;
        foreach ($linhas as $l) { $qtdRec += min($l['recebida'], $l['pedida']); }

        return [
            'pedido' => [
                'id' => (int) $p->id, 'nr_pedido' => $p->nr_pedido, 'fornecedor' => $p->fornecedor, 'centro_custo' => $p->centro_custo, 'obra' => $p->obra, 'etapa' => $p->etapa,
                'data_pedido' => $p->data_pedido, 'status' => $p->status, 'rotulo' => self::ROTULOS[$p->status] ?? $p->status, 'total' => (float) $p->total, 'obs' => $p->obs,
            ],
            'resumo' => [
                'notas' => count($notas), 'itens' => count($linhas), 'faturado' => round($totalFaturado, 2), 'saldo_valor' => round(max((float) $p->total - $totalFaturado, 0), 2),
                'percentual' => $qtdTotal > 0 ? round($qtdRec / $qtdTotal * 100, 1) : 0, 'divergencias' => count($divergencias),
            ],
            'itens' => $linhas, 'notas' => $notas, 'divergencias' => $divergencias,
            'historico' => $hist->map(function ($h) use ($usuarios) {
                return ['data' => $h->created_at, 'evento' => $h->evento, 'descricao' => $h->descricao, 'nr_nota' => $h->nr_nota, 'nfc_id' => $h->nfc_id, 'usuario' => $usuarios[$h->usuario_id] ?? null];
            })->all(),
        ];
    }
}
