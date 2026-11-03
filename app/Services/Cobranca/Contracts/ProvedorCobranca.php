<?php

namespace App\Services\Cobranca\Contracts;

use App\Models\Cobranca\ConfiguracaoCobranca;
use App\Models\Cobranca\TituloCobranca;

/**
 * Contrato comum de um banco na cobranca. Cada banco tem o seu adaptador (autenticacao, payload e leitura de resposta
 * proprios); servico, fila, liquidacao, telas e rotas sao unicos.
 *
 * Situacoes normalizadas devolvidas por consultar():
 *   processando - o banco aceitou mas ainda nao concluiu o registro (emissao assincrona)
 *   aberto      - registrado e a receber
 *   pago        - liquidado (com `pagamento` quando o banco informa valor e data)
 *   baixado     - encerrado/cancelado sem pagamento
 *   desconhecida- o banco respondeu algo que nao sabemos classificar (nunca vira baixa)
 */
interface ProvedorCobranca
{
    public function codigo(): string;

    public function rotulo(): string;

    /** Campos da tela de configuracao: [['nome','rotulo','grupo'=>coluna|cred|opcao,'tipo'=>texto|secreto|arquivo|bool|select,'ajuda','opcoes'?]]. */
    public function campos(): array;

    /** O que ainda impede operar com esta configuracao (vazio = pronta). */
    public function faltando(ConfiguracaoCobranca $c): array;

    /**
     * Previa/corpo da emissao, sem enviar nada.
     *
     * @param  array  $t  seu_numero, vencimento (Y-m-d), emissao, valor, regras{multa{percentual}, juros{percentual}}, nosso_numero?
     * @param  array  $p  pagador: nome, documento, logradouro, numero, complemento, cep, bairro, municipio, uf, email, fone
     * @return array{payload:array, erros:string[]}
     */
    public function montar(ConfiguracaoCobranca $c, array $t, array $p): array;

    /**
     * Envia o payload guardado em $t->regras['payload'].
     *
     * @return array{estado:string, mensagem:string, dados?:array}  estado: registrado | processando | simulado | recusado | adiado
     *
     * @throws \App\Services\Cobranca\RespostaIndefinida timeout/5xx: pode ter chegado ao banco
     */
    public function emitir(ConfiguracaoCobranca $c, TituloCobranca $t): array;

    /**
     * Procura no banco um boleto igual que ja foi aceito (idempotencia apos timeout). null = nao encontrado.
     *
     * @return ?array{codigo_externo?:string, nosso_numero?:string}
     */
    public function localizar(ConfiguracaoCobranca $c, TituloCobranca $t): ?array;

    /**
     * @return array{existe:bool, situacao:string, mensagem:string, dados:array, pagamento:?array{valor:float,data:?string}}
     *
     * @throws \App\Services\Cobranca\RespostaIndefinida
     */
    public function consultar(ConfiguracaoCobranca $c, TituloCobranca $t): array;

    /** CANCELAMENTO NO BANCO (nao baixa o titulo financeiro). @return array{ok:bool, mensagem:string} */
    public function cancelar(ConfiguracaoCobranca $c, TituloCobranca $t): array;

    /** PDF pronto do banco (base64) ou null quando o banco nao fornece (o sistema imprime a 2a via). */
    public function pdf(ConfiguracaoCobranca $c, TituloCobranca $t): ?string;

    /** Valida so a autenticacao (token), sem enviar titulo. @return array{ok:bool, mensagem:string} */
    public function testar(ConfiguracaoCobranca $c): array;

    /**
     * Notificacao do banco => boletos a CONSULTAR (a notificacao nunca baixa nada sozinha).
     *
     * @return array<int, array{codigo_externo?:string, nosso_numero?:string}>
     */
    public function identificarNotificacao(array $corpo): array;

    /** Nosso numero gerado pelo sistema a partir da sequencia da conta; null quando o proprio banco gera. */
    public function nossoNumeroLocal(ConfiguracaoCobranca $c, int $sequencia): ?string;

    /** Minutos que o banco impede boleto igual (idempotencia); 0 = nao ha janela conhecida. */
    public function janelaReenvio(): int;
}
