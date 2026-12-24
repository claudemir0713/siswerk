<?php

namespace App\Services\Cbs;

/** Erro de negocio/integracao da apuracao CBS. A mensagem e segura para exibir ao usuario (nunca leva token, secret ou URL assinada). */
class CbsException extends \RuntimeException
{
    public ?string $codigoApi;

    public function __construct(string $mensagem, ?string $codigoApi = null, int $http = 0)
    {
        parent::__construct($mensagem, $http);
        $this->codigoApi = $codigoApi;
    }
}
