<?php

namespace App\Services\Cobranca;

/** Timeout/queda: o pedido PODE ter chegado ao banco. Nunca reenviar as cegas: consultar antes. */
class RespostaIndefinida extends \RuntimeException
{
}
