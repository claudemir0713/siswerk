<?php

namespace App\Services\NovaBase;

/** Falha esperada da rotina "Criar nova base": a mensagem e segura para o usuario. */
class NovaBaseException extends \RuntimeException
{
    /** @var string[] */
    public $erros = [];

    public static function com(array $erros): self
    {
        $e = new self(implode(' ', $erros));
        $e->erros = $erros;
        return $e;
    }
}
