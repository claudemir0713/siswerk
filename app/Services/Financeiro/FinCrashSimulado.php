<?php

namespace App\Services\Financeiro;

/** Só para teste e smoke: simula a queda do processo no meio da baixa (nenhuma compensação roda). Nunca é lançada em produção. */
class FinCrashSimulado extends \Exception
{
}
