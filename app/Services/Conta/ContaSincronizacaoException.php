<?php

namespace App\Services\Conta;

/** Bloqueio de regra no cadastro sincronizado de conta (422) ou falha na gravacao (500). */
class ContaSincronizacaoException extends \RuntimeException
{
    public function __construct(string $mensagem, int $status = 422)
    {
        parent::__construct($mensagem, $status);
    }
}
