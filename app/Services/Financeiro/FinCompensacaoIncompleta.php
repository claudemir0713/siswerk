<?php

namespace App\Services\Financeiro;

use App\Services\Terreno\TerrenoException;

/** A transação foi desfeita, mas desfazer o fluxo (MyISAM) falhou em algum passo: a baixa fica PENDENTE para a recuperação. */
class FinCompensacaoIncompleta extends TerrenoException
{
}
