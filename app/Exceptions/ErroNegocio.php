<?php

namespace App\Exceptions;

use RuntimeException;

/** Erro de regra de negócio com mensagem pronta para a pessoa (ex.: importação de extrato). */
class ErroNegocio extends RuntimeException
{
    private $status;

    public function __construct(string $mensagem, int $status = 422)
    {
        parent::__construct($mensagem);
        $this->status = $status;
    }

    public function status(): int
    {
        return $this->status;
    }
}
