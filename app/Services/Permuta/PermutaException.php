<?php

namespace App\Services\Permuta;

/** Falha de regra da Gestao de Permutas: carrega a lista de mensagens que a tela mostra no SweetAlert. */
class PermutaException extends \RuntimeException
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
