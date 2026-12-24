<?php

namespace App\Services\Terreno;

/** Falha de regra da Aquisicao de Terreno: carrega a lista de mensagens que a tela mostra no SweetAlert. */
class TerrenoException extends \RuntimeException
{
    /** @var string[] */
    private $erros;

    public function __construct($erros, int $status = 422)
    {
        $this->erros = array_values((array) $erros);
        parent::__construct($this->erros[0] ?? 'Erro', $status);
    }

    public function erros(): array
    {
        return $this->erros;
    }
}
