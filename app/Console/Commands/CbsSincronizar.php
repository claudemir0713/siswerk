<?php

namespace App\Console\Commands;

use App\Services\Cbs\CbsException;
use App\Services\Cbs\CbsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Apuracao CBS: atualiza as consultas pendentes (importa as concluidas) e, com --consultar, envia nova consulta de debitos e creditos.
 * A Receita limita a 4 chamadas por API/credencial/dia; a consulta automatica usa no maximo CBS_COTA_AUTOMATICA.
 *
 *   php artisan cbs:sincronizar --consultar          (agendado todo dia)
 *   php artisan cbs:sincronizar                      (so acompanha as pendentes)
 *   php artisan cbs:sincronizar --base=schmitt --consultar
 */
class CbsSincronizar extends Command
{
    protected $signature = 'cbs:sincronizar {--base= : Conexão (empresa); padrão: todas com credencial} {--consultar : Envia nova consulta de débitos e créditos} {--rebaixar= : Id da consulta concluída a baixar de novo (exige --base)}';

    protected $description = 'Sincroniza a apuração CBS (débitos e créditos) com a Receita Federal';

    public function handle(): int
    {
        if (!config('cbs.ativo')) {
            $this->warn('CBS desativada (CBS_ATIVO=false).');

            return self::SUCCESS;
        }
        if ($this->option('rebaixar')) {
            $base = (string) $this->option('base');
            if (!\App\Support\BaseEmpresa::valida($base)) {
                $this->error('Informe --base com uma conexão válida.');

                return self::FAILURE;
            }
            try {
                $svc = new CbsService($base);
                $n = $svc->rebaixar((int) $this->option('rebaixar'));
                $this->info("[$base] arquivo guardado em storage/app/".$svc->arquivoGuardado((int) $this->option('rebaixar'))." ($n documento(s)).");

                return self::SUCCESS;
            } catch (CbsException $e) {
                $this->error("[$base] ".$e->getMessage());

                return self::FAILURE;
            }
        }
        $falhou = false;
        foreach ($this->bases() as $base) {
            $svc = new CbsService($base);
            try {
                if ($this->option('consultar')) {
                    foreach (array_keys(config('cbs.tipos')) as $tipo) {
                        try {
                            $svc->solicitar($tipo, true);
                            $this->info("[$base] consulta de $tipo enviada.");
                        } catch (CbsException $e) {
                            $this->line("[$base] $tipo: ".$e->getMessage());
                        }
                    }
                }
                $r = $svc->atualizar();
                $this->info("[$base] pendentes atualizadas: {$r['atualizadas']}, importadas: {$r['importadas']}.");
                foreach ($r['erros'] as $e) {
                    $this->warn("[$base] $e");
                }
            } catch (\Throwable $e) {
                $falhou = true;
                report($e);
                $this->error("[$base] ".($e instanceof CbsException ? $e->getMessage() : 'falha inesperada (veja o log).'));
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    private function bases(): array
    {
        $cand = (array) ($this->option('base') ? [$this->option('base')] : config('cbs.bases'));
        if (!$cand) {
            try {
                $cand = DB::connection(config('database.default'))->table('bases')->pluck('base')->all();
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $ok = [];
        foreach (array_unique($cand) as $b) {
            try {
                if (\App\Support\BaseEmpresa::valida($b) && Schema::connection($b)->hasTable('cbs_credenciais')
                    && DB::connection($b)->table('cbs_credenciais')->where('ativo', 1)->exists()) {
                    $ok[] = $b;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $ok;
    }
}
