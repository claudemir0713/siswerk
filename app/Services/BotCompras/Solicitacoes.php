<?php

namespace App\Services\BotCompras;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Solicitacoes de compra gravadas e consultadas pelo bot, direto na base da
 * obra: o bot nao tem sessao, entao nao serve a conexao de session('base') que
 * os models usam. A gravacao segue a do formulario do sistema
 * (solicitacaoCompraController@store): mesmo numero sequencial e mesmos status.
 */
class Solicitacoes
{
    const STATUS = [
        'SOLICITADO' => 'aguardando a compra',
        'EM ANALISE' => 'em análise',
        'PARCIAL' => 'parte já pedida',
        'PEDIDO GERADO' => 'pedido feito',
        'NOTA GERADA' => 'comprado',
        'CANCELADO' => 'cancelada',
    ];

    /** @return array{id: int, nr: string} */
    public function criar(string $base, int $usuarioId, array $rascunho): array
    {
        $db = DB::connection($base);
        return $db->transaction(function () use ($db, $usuarioId, $rascunho) {
            $gerado = \App\Services\SolicitacaoCompraNumeracao::proximo($db, $rascunho['obra']['cod']);
            $numero = $gerado['numero'];
            $agora = now();
            $id = $db->table('solicitacao_compras')->insertGetId([
                'nr_solicitacao' => $numero,
                'codigo_centro' => $gerado['codigo_centro'],
                'sequencia_centro' => $gerado['sequencia'],
                'id_centro_custo' => $rascunho['obra']['cod'],
                'id_conta' => null,
                'data_solicitacao' => $agora->toDateString(),
                'data_necessidade' => $rascunho['data_necessidade'],
                'status' => 'SOLICITADO',
                'obs' => $this->observacao($rascunho),
                'usuario_id' => $usuarioId,
                'enviada_em' => $agora,
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);
            foreach ($rascunho['itens'] as $item) {
                $db->table('solicitacao_compra_items')->insert([
                    'solicitacao_compra_id' => $id,
                    'produto_id' => null,
                    'descricao' => $item['descricao'],
                    'und' => $item['und'],
                    'quantidade' => $item['quantidade'],
                    'quantidade_atendida' => 0,
                    'quantidade_saldo' => $item['quantidade'],
                    'data_necessidade' => $rascunho['data_necessidade'],
                    'status' => 'PENDENTE',
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ]);
            }
            return ['id' => (int) $id, 'nr' => $numero];
        });
    }

    /** Urgencia e observacao da IA, mais o texto original: quem compra confere o que a IA entendeu. */
    private function observacao(array $rascunho): string
    {
        $linhas = [];
        if (!empty($rascunho['urgente'])) $linhas[] = 'URGENTE';
        if (!empty($rascunho['observacao'])) $linhas[] = $rascunho['observacao'];
        $linhas[] = 'Pedido pelo Telegram: "' . implode('" / "', $rascunho['mensagens'] ?? []) . '"';
        return implode("\n", $linhas);
    }

    /** Ultimas solicitacoes da pessoa, somando as bases dela. */
    public function doUsuario(int $usuarioId, array $bases, int $limite = 5): array
    {
        $lista = [];
        foreach ($bases as $base => $empresa) {
            try {
                $linhas = DB::connection($base)->table('solicitacao_compras as s')
                    ->leftJoin('ca as c', 'c.Cod', '=', 's.id_centro_custo')
                    ->where('s.usuario_id', $usuarioId)
                    ->orderBy('s.id', 'desc')->limit($limite)
                    ->get(['s.id', 's.nr_solicitacao', 's.status', 's.data_necessidade', 's.created_at', 'c.Ca as obra']);
            } catch (\Throwable $e) {
                Log::warning('Bot de compras: nao consegui ler as solicitacoes da base ' . $base . ': ' . $e->getMessage());
                continue;
            }
            foreach ($linhas as $linha) {
                $linha->base = $base;
                $linha->empresa = $empresa;
                $lista[] = $linha;
            }
        }
        usort($lista, function ($a, $b) { return strcmp((string) $b->created_at, (string) $a->created_at); });
        return array_slice($lista, 0, $limite);
    }
}
