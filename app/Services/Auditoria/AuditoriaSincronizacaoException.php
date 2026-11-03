<?php

namespace App\Services\Auditoria;

/** Geracao bloqueada por regra (422) ou falha ao gravar na base faltante (500). */
class AuditoriaSincronizacaoException extends \RuntimeException
{
    public function __construct(string $mensagem, int $status = 422)
    {
        parent::__construct($mensagem, $status);
    }
}
