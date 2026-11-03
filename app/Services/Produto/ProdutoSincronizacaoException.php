<?php

namespace App\Services\Produto;

/** Bloqueio de regra no cadastro sincronizado (422) ou falha na gravacao (500). */
class ProdutoSincronizacaoException extends \RuntimeException
{
    public function __construct(string $mensagem, int $status = 422)
    {
        parent::__construct($mensagem, $status);
    }
}
