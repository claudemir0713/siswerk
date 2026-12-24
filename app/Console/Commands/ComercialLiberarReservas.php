<?php

namespace App\Console\Commands;

use App\Services\Comercial\ComReservaService;
use Illuminate\Console\Command;

/**
 * Libera as reservas vencidas. Reservas com sinal recebido, análise cadastral aprovada ou exceção registrada NÃO são
 * liberadas: ficam sinalizadas para decisão manual. Uso: php artisan comercial:liberar-reservas {base}
 * Não está agendado: a inclusão no Kernel depende de aprovação (arquivo fora do escopo do módulo).
 */
class ComercialLiberarReservas extends Command
{
    protected $signature = 'comercial:liberar-reservas {base : Nome da base/empresa}';
    protected $description = 'Libera reservas comerciais vencidas respeitando sinal, análise e exceções';

    public function handle(): int
    {
        $base = (string) $this->argument('base');
        if (!\App\Support\BaseEmpresa::valida($base)) { $this->error('Base inválida.'); return 1; }
        session(['base' => $base]);
        $r = app(ComReservaService::class)->liberarVencidas(null, 'JOB');
        $this->info($r['liberadas'] . ' reserva(s) liberada(s); ' . $r['pendentes'] . ' aguardando decisão manual.');
        return 0;
    }
}