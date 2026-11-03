<?php

namespace App\Jobs\Cobranca;

use App\Support\BaseEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Base dos jobs da cobranca. O job carrega o NOME da base (empresa), nao o model: na fila nao ha sessao, entao a base e
 * fixada aqui e restaurada ao fim (importante com a fila "sync", que roda dentro da requisicao).
 */
abstract class TrabalhoCobranca implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public string $base)
    {
    }

    abstract protected function executar(): void;

    public function handle(): void
    {
        if (! BaseEmpresa::valida($this->base)) {
            $this->fail(new \InvalidArgumentException('Base inválida no job de cobrança.'));

            return;
        }
        $anterior = BaseEmpresa::forcada();
        BaseEmpresa::usar($this->base);
        try {
            $this->executar();
        } finally {
            $anterior ? BaseEmpresa::usar($anterior) : BaseEmpresa::limpar();
        }
    }

    /** Com a fila "sync" nao se encadeia nova tentativa (rodaria na hora, em loop): a consulta agendada retoma. */
    protected function encadear(): bool
    {
        return config('queue.default') !== 'sync';
    }
}
