<?php

namespace App\Services\Pedido;

/** Regra de negocio que impede a eliminacao (422) ou pedido inexistente (404). */
class PedidoEliminacaoException extends \RuntimeException
{
    public function __construct(string $mensagem, int $status = 422)
    {
        parent::__construct($mensagem, $status);
    }
}
