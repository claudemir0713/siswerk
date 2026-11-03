<?php

namespace App\Jobs\Cobranca;

use App\Models\Cobranca\TituloCobranca;
use App\Services\Cobranca\CobrancaService;

/**
 * Consulta UM boleto no banco e sincroniza (conclui "processando", detecta pagamento e baixa pela LiquidacaoService).
 * E o que o webhook dispara: a notificacao nunca baixa nada sozinha, so manda consultar.
 */
class ConsultarBoleto extends TrabalhoCobranca
{
    public function __construct(string $base, public int $tituloId, public string $origem = 'job', public int $tentativa = 1)
    {
        parent::__construct($base);
    }

    protected function executar(): void
    {
        $t = TituloCobranca::find($this->tituloId);
        if (! $t) {
            return;
        }
        $svc = app(CobrancaService::class);
        $svc->consultar($t, $this->origem);
        $depois = $t->fresh();
        // ainda sem situacao final: volta a consultar com espera crescente (ate ~12 vezes)
        if ($this->encadear() && in_array($depois->status, ['processando', 'indefinido'], true) && $this->tentativa < 12) {
            self::dispatch($this->base, $this->tituloId, $this->origem, $this->tentativa + 1)->delay(now()->addSeconds(min(600, 15 * $this->tentativa ** 2)))->onQueue(config('cobranca.fila'));
        }
    }
}
