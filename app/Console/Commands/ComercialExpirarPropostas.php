<?php

namespace App\Console\Commands;

use App\Services\Comercial\ComPropostaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Expira as propostas vencidas (validade < hoje) e devolve a unidade ao espelho.
 * Uso: php artisan comercial:expirar-propostas {base}  (a base é o nome da conexão da empresa, ex.: financeiro).
 * Não está agendado: a inclusão no Kernel é feita junto com o job de reservas vencidas (etapa 3), mediante aprovação.
 */
class ComercialExpirarPropostas extends Command
{
    protected $signature = 'comercial:expirar-propostas {base : Nome da base/empresa}';
    protected $description = 'Expira propostas comerciais vencidas e libera as unidades';

    public function handle(): int
    {
        $base = (string) $this->argument('base');
        if (!\App\Support\BaseEmpresa::valida($base)) { $this->error('Base inválida.'); return 1; }
        session(['base' => $base]);
        $n = app(ComPropostaService::class)->expirarVencidas();
        $this->info($n . ' proposta(s) expirada(s).');
        return 0;
    }
}