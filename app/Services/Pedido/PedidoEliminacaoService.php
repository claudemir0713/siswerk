<?php

namespace App\Services\Pedido;

use App\Services\BotCompras\Avisos;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Elimina um pedido de compra e, se ele veio de uma solicitacao, devolve as
 * quantidades a ela e recalcula o status. Tudo o que importa e lido de novo do
 * banco dentro da transacao; o navegador so informa o id do pedido.
 *
 * Tabelas: pedido (cabecalho, solicitacao_compra_id), pedido_items
 * (pedido_id, solicitacao_compra_item_id, quantidade, quantidade_recebida),
 * solicitacao_compras e solicitacao_compra_items (quantidade, quantidade_atendida,
 * quantidade_saldo, status). Recebimento: nfc_itens.pedido_id / pedido_item_id
 * (a nota gera o estoque e o financeiro `fluxo` por id_nfc).
 */
class PedidoEliminacaoService
{
    const STATUS_ELIMINAVEL = 'ABERTO';
    const MSG_STATUS = 'Somente pedidos com status ABERTO podem ser eliminados.';
    const MSG_BLOQUEIO = 'Este pedido não pode ser eliminado porque possui recebimento, nota fiscal ou movimentação vinculada. Desfaça primeiro as movimentações posteriores.';

    /**
     * @return array dados para o JSON de sucesso
     * @throws PedidoEliminacaoException (bloqueio de regra, HTTP 422 / nao encontrado, 404)
     */
    public function eliminar(string $conexao, int $pedidoId): array
    {
        $db = DB::connection($conexao);
        $db->beginTransaction();
        try {
            $pedido = $db->table('pedido')->where('id', $pedidoId)->lockForUpdate()->first();
            if (!$pedido) throw new PedidoEliminacaoException('Pedido não encontrado.', 404);

            // Status real do banco (nunca o do navegador): so ABERTO pode ser eliminado.
            if ((string) $pedido->status !== self::STATUS_ELIMINAVEL) throw new PedidoEliminacaoException(self::MSG_STATUS, 422);

            $itens = $db->table('pedido_items')->where('pedido_id', $pedidoId)->lockForUpdate()->get();
            $this->validarSemMovimentacao($db, $pedidoId, $itens);

            $solicitacaoId = (int) ($pedido->solicitacao_compra_id ?? 0);
            $solicitacao = $solicitacaoId ? $db->table('solicitacao_compras')->where('id', $solicitacaoId)->lockForUpdate()->first() : null;

            // Quantidade que ESTE pedido gerou, por item da solicitacao (lida do banco).
            $impacto = [];
            if ($solicitacao) {
                foreach ($itens as $item) {
                    if (empty($item->solicitacao_compra_item_id)) continue;
                    $impacto[(int) $item->solicitacao_compra_item_id] = ($impacto[(int) $item->solicitacao_compra_item_id] ?? 0) + (float) $item->quantidade;
                }
            }

            $db->table('pedido_items')->where('pedido_id', $pedidoId)->delete();
            $db->table('pedido')->where('id', $pedidoId)->delete();

            $resultado = ['success' => true, 'pedido_id' => $pedidoId, 'solicitacao_id' => $solicitacao ? $solicitacaoId : null, 'status_solicitacao' => null, 'itens_reabertos' => 0, 'quantidades_recalculadas' => []];
            if ($solicitacao) $resultado = array_merge($resultado, $this->recalcularSolicitacao($db, $solicitacao, $impacto));

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        if (!empty($resultado['solicitacao_id'])) {
            try { app(Avisos::class)->statusSolicitacao($conexao, (int) $resultado['solicitacao_id'], Auth::id()); }
            catch (\Throwable $e) { Log::warning('Eliminar pedido: aviso de status falhou: ' . $e->getMessage()); }
        }
        return $resultado;
    }

    /** Bloqueia se houver recebimento, nota (e, por ela, estoque e financeiro). */
    private function validarSemMovimentacao($db, int $pedidoId, $itens): void
    {
        $idsItens = $itens->pluck('id')->all();
        $recebido = $itens->contains(function ($i) { return (float) $i->quantidade_recebida > 0; });
        $nota = $db->table('nfc_itens')->where(function ($q) use ($pedidoId, $idsItens) {
            $q->where('pedido_id', $pedidoId);
            if ($idsItens) $q->orWhereIn('pedido_item_id', $idsItens);
        })->exists();
        if ($recebido || $nota) throw new PedidoEliminacaoException(self::MSG_BLOQUEIO, 422);
    }

    /**
     * Recalcula quantidade_atendida / saldo / status de cada item da solicitacao e o
     * status da solicitacao. atendida = o maior entre (a) a soma dos itens dos
     * pedidos que restaram e (b) o atendido anterior menos o impacto do pedido
     * eliminado: (a) corrige divergencias e (b) preserva o atendido que veio de
     * nota gerada direto pela analise (sem pedido). Nunca fica negativa nem passa da
     * quantidade solicitada.
     */
    private function recalcularSolicitacao($db, $solicitacao, array $impacto): array
    {
        $itens = $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $solicitacao->id)->orderBy('id')->lockForUpdate()->get();
        $somaPedidos = $db->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')
            ->where('p.solicitacao_compra_id', $solicitacao->id)->whereNotNull('pi.solicitacao_compra_item_id')
            ->groupBy('pi.solicitacao_compra_item_id')->selectRaw('pi.solicitacao_compra_item_id as item, SUM(pi.quantidade) as total')->pluck('total', 'item');

        $recalculadas = [];
        $reabertos = 0;
        $totalAtendido = 0;
        $temSaldo = false;
        foreach ($itens as $item) {
            $quantidade = (float) $item->quantidade;
            $atual = (float) $item->quantidade_atendida;
            $atendida = max((float) ($somaPedidos[$item->id] ?? 0), $atual - ($impacto[$item->id] ?? 0));
            $atendida = max(0, min($quantidade, $atendida));
            $saldo = max(0, min($quantidade, $quantidade - $atendida));
            $status = $saldo <= 0 ? 'ATENDIDO' : ($atendida > 0 ? 'PARCIAL' : 'PENDENTE');
            $totalAtendido += $atendida;
            if ($saldo > 0) $temSaldo = true;
            if (isset($impacto[$item->id])) {
                if ($saldo > 0) $reabertos++;
                $recalculadas[] = ['item_id' => (int) $item->id, 'quantidade' => $quantidade, 'quantidade_atendida' => $atendida, 'quantidade_saldo' => $saldo, 'status' => $status];
            }
            if (abs($atual - $atendida) > 0.00001 || abs((float) $item->quantidade_saldo - $saldo) > 0.00001 || $item->status !== $status) {
                $db->table('solicitacao_compra_items')->where('id', $item->id)->update(['quantidade_atendida' => $atendida, 'quantidade_saldo' => $saldo, 'status' => $status, 'updated_at' => now()]);
            }
        }

        $pedidosRestantes = $db->table('pedido')->where('solicitacao_compra_id', $solicitacao->id)->count();
        $statusAtual = (string) $solicitacao->status;
        if ($statusAtual === 'CANCELADO') {
            $novoStatus = $statusAtual; // solicitacao cancelada: nao reabre sozinha
        } elseif ($pedidosRestantes === 0 && $totalAtendido <= 0) {
            $novoStatus = 'EM ANALISE';
        } elseif ($temSaldo) {
            $novoStatus = 'PARCIAL';
        } else {
            $novoStatus = $pedidosRestantes > 0 ? 'PEDIDO GERADO' : 'NOTA GERADA';
        }
        $db->table('solicitacao_compras')->where('id', $solicitacao->id)->update([
            'status' => $novoStatus,
            'atendida_em' => $temSaldo || $novoStatus === 'EM ANALISE' ? null : ($solicitacao->atendida_em ?: now()),
            'updated_at' => now(),
        ]);

        return ['status_solicitacao' => $novoStatus, 'itens_reabertos' => $reabertos, 'quantidades_recalculadas' => $recalculadas, 'pedidos_restantes' => $pedidosRestantes];
    }

    public static function mensagemSucesso(array $r): string
    {
        if (empty($r['solicitacao_id'])) return 'Pedido eliminado com sucesso.';
        if ($r['status_solicitacao'] === 'EM ANALISE') return 'Pedido eliminado e solicitação reaberta em EM ANÁLISE.';
        return 'Pedido eliminado e solicitação recalculada com sucesso.';
    }
}
