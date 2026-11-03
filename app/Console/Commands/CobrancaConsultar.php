<?php

namespace App\Console\Commands;

use App\Jobs\Cobranca\ConsultarLiquidacoes;
use App\Support\BaseEmpresa;
use App\Support\ConexoesBases;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Consulta, em cada empresa, os boletos em aberto no banco e baixa os pagos (Itau/Caixa so assim; Inter/Bradesco como contingencia). */
class CobrancaConsultar extends Command
{
    protected $signature = 'cobranca:consultar {--base= : so esta empresa (nome da base)} {--agora : roda na hora, sem fila}';

    protected $description = 'Consulta os boletos em aberto nos bancos e baixa os pagos (cobranca bancaria)';

    public function handle(): int
    {
        ConexoesBases::registrar();
        $bases = $this->option('base') ? [$this->option('base')] : DB::connection(config('database.default'))->table('bases')->pluck('base')->all();
        foreach ($bases as $base) {
            if (! BaseEmpresa::valida($base)) {
                $this->warn("Base ignorada: {$base}");

                continue;
            }
            try {
                if (! Schema::connection($base)->hasTable('cobranca_configuracoes')) {
                    continue;
                }
            } catch (\Throwable $e) {
                $this->warn("Base {$base} inacessível.");

                continue;
            }
            $this->option('agora') ? ConsultarLiquidacoes::dispatchSync($base) : ConsultarLiquidacoes::dispatch($base)->onQueue(config('cobranca.fila'));
            $this->info("Consulta de cobrança {$base}: ".($this->option('agora') ? 'executada' : 'enfileirada').'.');
        }

        return self::SUCCESS;
    }
}
