<?php

namespace App\Services\Nfse;

/** Erro de negocio da emissao de NFS-e: a mensagem e segura para mostrar ao usuario. */
class NfseException extends \RuntimeException
{
    /** @var array<int, array{Codigo:string, Descricao:string}> */
    public array $erros = [];

    public static function comErros(string $mensagem, array $erros): self
    {
        $e = new self($mensagem);
        $e->erros = $erros;

        return $e;
    }
}
