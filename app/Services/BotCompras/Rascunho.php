<?php

namespace App\Services\BotCompras;

/**
 * O pedido em andamento de uma conversa. Formato (JSON em bot_compras_conversas):
 *
 *   mensagens        textos que a pessoa mandou (vao para a observacao da solicitacao)
 *   obra             ['base', 'empresa', 'cod', 'nome'] ou null
 *   obra_candidatas  nomes, quando a mensagem servia para mais de uma obra
 *   data_necessidade AAAA-MM-DD ou null
 *   urgente, itens, observacao   como devolvidos pelo Extrator
 *   token            vale para os botoes da ultima pergunta/resumo enviados
 */
class Rascunho
{
    /** Junta a leitura da IA ao pedido em andamento. Usado tambem pelo bot-compras:testar. */
    public static function juntar(?array $rascunho, array $lido, array $obras, string $mensagem): array
    {
        $novo = $rascunho ?? ['mensagens' => [], 'obra' => null, 'obra_candidatas' => [], 'data_necessidade' => null];
        $novo['mensagens'][] = $mensagem;
        // A IA devolve o pedido inteiro; se ela esquecer os itens numa correcao
        // ("pra segunda"), fica o que ja havia.
        if ($lido['itens'] || !$rascunho) $novo['itens'] = $lido['itens'];
        $novo['urgente'] = $lido['urgente'];
        $novo['observacao'] = $lido['observacao'] ?? ($rascunho['observacao'] ?? null);
        if ($lido['data_necessidade']) $novo['data_necessidade'] = $lido['data_necessidade'];

        $obra = $lido['obra'] ? self::acharObra($obras, $lido['obra']) : null;
        if ($obra) {
            $novo['obra'] = $obra;
            $novo['obra_candidatas'] = [];
        } elseif ($lido['obra_candidatas']) {
            $novo['obra'] = null;
            $novo['obra_candidatas'] = $lido['obra_candidatas'];
        }
        return $novo;
    }

    public static function acharObra(array $obras, string $nome): ?array
    {
        foreach ($obras as $obra) {
            if ($obra['nome'] === $nome) return $obra;
        }
        return null;
    }

    /** O que a IA precisa ver do pedido em andamento. */
    public static function paraExtrator(array $rascunho): array
    {
        return [
            'obra' => $rascunho['obra']['nome'] ?? null,
            'obra_candidatas' => $rascunho['obra_candidatas'] ?? [],
            'data_necessidade' => $rascunho['data_necessidade'] ?? null,
            'urgente' => (bool) ($rascunho['urgente'] ?? false),
            'itens' => $rascunho['itens'] ?? [],
            'observacao' => $rascunho['observacao'] ?? null,
        ];
    }
}
