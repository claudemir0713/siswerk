<?php

namespace App\Console;

use App\Jobs\job_verifica_comissao;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->call(function(){
            job_verifica_comissao::dispatch();
        })->everyMinute(0.6);

        // cobranca bancaria: consulta os boletos em aberto e baixa os pagos (precisa de fila real em QUEUE_CONNECTION)
        $schedule->command('cobranca:consultar')->everyFifteenMinutes()->withoutOverlapping();

        // SINAPI: verificacao diaria da publicacao mensal (06:20 por padrao, SINAPI_HORARIO). Cada base vai para a fila exclusiva "sinapi".
        // Requer o scheduler (schedule:run a cada minuto) e, em producao, QUEUE_CONNECTION=database com o worker da fila sinapi.
        $schedule->call(function () {
            \App\Services\Sinapi\SinapiAgendador::disparar();
        })->name('sinapi:verificar-publicacao')->dailyAt((string) config('sinapi.agenda.horario', '06:20'))->withoutOverlapping()->onOneServer();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
