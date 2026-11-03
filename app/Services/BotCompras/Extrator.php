<?php

namespace App\Services\BotCompras;

/**
 * Le a mensagem de quem pede e devolve o pedido em dados. E a unica parte do
 * bot que usa IA; qual IA e configuracao (bot_compras.ia).
 */
interface Extrator
{
    public function configurado(): bool;

    /** Nome para mostrar na tela de acessos e no teste, ex.: "Claude (claude-opus-5-5)". */
    public function descricao(): string;

    /**
     * @param array $contexto ['hoje' => 'AAAA-MM-DD', 'obras' => [nome, ...], 'unidades' => [codigo => descricao]]
     * @param array|null $rascunho pedido em andamento, no formato do retorno (sem 'intencao' e 'pergunta')
     * @return array{intencao: string, obra: ?string, obra_candidatas: string[], data_necessidade: ?string,
     *               urgente: bool, itens: array<int, array{descricao: string, quantidade: ?float, und: string}>,
     *               observacao: ?string, pergunta: ?string}
     */
    public function extrair(string $mensagem, array $contexto, ?array $rascunho = null): array;

    /** Tokens da ultima chamada: ['entrada' => int, 'saida' => int]. */
    public function uso(): array;
}
