<?php

namespace App\Jobs\Cobranca;

use App\Services\Cobranca\CobrancaService;

/** Consulta agendada dos boletos em aberto de uma empresa (unico caminho de baixa do Itau/Caixa; contingencia do Inter/Bradesco). */
class ConsultarLiquidacoes extends TrabalhoCobranca
{
    public int $timeout = 600;

    protected function executar(): void
    {
        app(CobrancaService::class)->consultarAbertos(null, 'job');
    }
}
