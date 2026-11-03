<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Avisos do bot pelo Telegram: para quem compra (users.avisos_compra), cada
 * solicitacao nova, venha do bot ou do sistema; para quem pediu, cada mudanca de
 * status. Chamado de dentro das telas de compra, entao nunca lanca erro: sem
 * Telegram configurado nao faz nada, e falha vai para o log.
 */
class Avisos
{
    const STATUS = [
        'EM ANALISE' => '👀 Sua solicitação nº %s (%s) está em análise.',
        'PARCIAL' => '🛒 Solicitação nº %s (%s): parte dos itens já foi pedida.',
        'PEDIDO GERADO' => '🛒 Solicitação nº %s (%s): pedido feito.',
        'NOTA GERADA' => '✅ Solicitação nº %s (%s): compra registrada.',
        'CANCELADO' => '❌ Solicitação nº %s (%s) foi cancelada.',
    ];

    private $telegram;

    public function __construct(Telegram $telegram)
    {
        $this->telegram = $telegram;
    }

    public function novaSolicitacao(string $base, int $id): void
    {
        if (!$this->telegram->configurado()) return;
        try {
            $solicitacao = $this->solicitacao($base, $id);
            if (!$solicitacao) return;
            $compradores = DB::connection(config('database.default'))->table('users')
                ->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')
                ->where('usuario_base.base', $base)
                ->where('users.avisos_compra', 1)->where('users.ativo', 'S')->whereNotNull('users.telegram_id')
                ->where('users.id', '<>', (int) $solicitacao->usuario_id)
                ->distinct()->pluck('users.telegram_id');
            if ($compradores->isEmpty()) return;

            $itens = DB::connection($base)->table('solicitacao_compra_items')->where('solicitacao_compra_id', $id)->orderBy('id')->get(['descricao', 'quantidade', 'und']);
            $linhas = ['🆕 <b>Nova solicitação nº ' . e($solicitacao->nr_solicitacao) . '</b> — ' . e($solicitacao->obra) . ' (' . e($solicitacao->empresa) . ')'];
            $linhas[] = 'Por: ' . e($solicitacao->solicitante ?: 'sem usuário') . ' · para ' . Formato::data($solicitacao->data_necessidade) . (stripos((string) $solicitacao->obs, 'URGENTE') === 0 ? ' · <b>URGENTE</b>' : '');
            foreach ($itens as $i => $item) {
                $linhas[] = ($i + 1) . '. ' . e($item->descricao) . ' — ' . Formato::quantidade($item->quantidade) . ' ' . e($item->und);
            }
            $teclado = Telegram::botoes([[Telegram::link('Abrir no sistema', route('empresa.abrirSolicitacaoCompra', ['base' => $base, 'id' => $id]))]]);
            foreach ($compradores as $chatId) {
                $this->telegram->enviar($chatId, implode("\n", $linhas), $teclado);
            }
        } catch (\Throwable $e) {
            Log::warning('Bot de compras: aviso de solicitacao nova falhou: ' . $e->getMessage());
        }
    }

    /** Avisa quem pediu o status atual da solicitacao. $autorId: quem mudou (nao avisa a si mesmo). */
    public function statusSolicitacao(string $base, int $id, ?int $autorId = null): void
    {
        if (!$this->telegram->configurado()) return;
        try {
            $solicitacao = $this->solicitacao($base, $id);
            if (!$solicitacao || !$solicitacao->telegram_id || !isset(self::STATUS[$solicitacao->status])) return;
            if ($autorId !== null && (int) $solicitacao->usuario_id === $autorId) return;

            $texto = sprintf(self::STATUS[$solicitacao->status], e($solicitacao->nr_solicitacao), e($solicitacao->obra));
            if (in_array($solicitacao->status, ['PARCIAL', 'PEDIDO GERADO'], true)) {
                $fornecedores = DB::connection($base)->table('pedido as p')->leftJoin('Cli as c', 'c.Cod', '=', 'p.fornecedor_id')
                    ->where('p.solicitacao_compra_id', $id)->distinct()->pluck('c.Razao')->filter();
                if ($fornecedores->isNotEmpty()) $texto .= "\nFornecedor: " . e($fornecedores->implode(', '));
            }
            $this->telegram->enviar($solicitacao->telegram_id, $texto);
        } catch (\Throwable $e) {
            Log::warning('Bot de compras: aviso de status falhou: ' . $e->getMessage());
        }
    }

    private function solicitacao(string $base, int $id)
    {
        $solicitacao = DB::connection($base)->table('solicitacao_compras as s')->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')
            ->where('s.id', $id)->first(['s.id', 's.nr_solicitacao', 's.status', 's.data_necessidade', 's.obs', 's.usuario_id', 'c.Ca as obra']);
        if (!$solicitacao) return null;
        $acesso = DB::connection(config('database.default'));
        $usuario = $solicitacao->usuario_id ? $acesso->table('users')->where('id', $solicitacao->usuario_id)->first(['name', 'telegram_id', 'ativo']) : null;
        $solicitacao->solicitante = $usuario->name ?? null;
        $solicitacao->telegram_id = ($usuario && $usuario->ativo === 'S') ? $usuario->telegram_id : null;
        $solicitacao->empresa = $acesso->table('bases')->where('base', $base)->value('nome') ?: $base;
        return $solicitacao;
    }
}
