<?php

namespace App\Services;

/**
 * Proximo numero da solicitacao de compra de um centro de custo: "2004/0004".
 * Cada centro tem sequencia propria. Deve ser chamado dentro de uma transacao:
 * a linha do centro fica bloqueada ate o commit, entao duas gravacoes
 * simultaneas nunca recebem o mesmo numero. O contador nunca volta, mesmo que
 * a solicitacao seja excluida ou cancelada.
 */
class SolicitacaoCompraNumeracao
{
    /** @param \Illuminate\Database\ConnectionInterface $db  @return array{codigo_centro: string, sequencia: int, numero: string} */
    public static function proximo($db, $codigoCentro): array
    {
        $codigo = trim((string) $codigoCentro);
        if ($codigo === '') throw new \Exception('Informe o centro de custo para gerar o número da solicitação.');
        $agora = date('Y-m-d H:i:s');

        // Primeira vez do centro: parte da maior sequencia ja gravada (0 se nao houver).
        $semente = (int) $db->table('solicitacao_compras')->where('codigo_centro', $codigo)->max('sequencia_centro');
        $db->table('solicitacao_compra_sequencias')->insertOrIgnore([
            'codigo_centro' => $codigo, 'ultima_sequencia' => $semente, 'created_at' => $agora, 'updated_at' => $agora,
        ]);

        $linha = $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $codigo)->lockForUpdate()->first();
        $sequencia = (int) $linha->ultima_sequencia + 1;
        $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $codigo)->update(['ultima_sequencia' => $sequencia, 'updated_at' => $agora]);

        return ['codigo_centro' => $codigo, 'sequencia' => $sequencia, 'numero' => $codigo . '/' . str_pad((string) $sequencia, 4, '0', STR_PAD_LEFT)];
    }
}
