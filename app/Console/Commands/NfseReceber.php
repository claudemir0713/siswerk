<?php

namespace App\Console\Commands;

use App\Services\Nfse\NfseDistribuicaoService;
use App\Services\Nfse\NfseException;
use App\Support\BaseEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Busca as NFS-e recebidas no Ambiente de Dados Nacional (somente leitura) para as bases com certificado A1 ativo.
 *
 *   php artisan nfse:receber
 *   php artisan nfse:receber --base=financeiro --lotes=500
 */
class NfseReceber extends Command
{
    protected $signature = 'nfse:receber {--base= : Conexão (empresa); padrão: todas com certificado} {--lotes=200 : Máximo de lotes de 50 por empresa}';

    protected $description = 'Busca as NFS-e recebidas no Ambiente Nacional';

    public function handle(): int
    {
        $falhou = false;
        foreach ($this->bases() as $base) {
            // o certificado A1 e lido pela base da sessao
            session(['base' => $base]);
            BaseEmpresa::usar($base);
            try {
                $svc = new NfseDistribuicaoService($base);
                $restam = max(1, (int) $this->option('lotes'));
                $notas = 0;
                do {
                    $r = $svc->sincronizar(1);
                    $notas += $r['notas'];
                    $this->line("[$base] NSU {$r['ultimo_nsu']}: {$r['notas']} nota(s), {$r['eventos']} evento(s)");
                    if ($r['mais']) {
                        sleep(1);
                    }
                } while ($r['mais'] && --$restam > 0);
                $this->info("[$base] $notas nota(s) gravada(s).".($r['mais'] ? ' Ainda há documentos: rode novamente.' : ''));
            } catch (\Throwable $e) {
                $falhou = true;
                report($e);
                $this->error("[$base] ".($e instanceof NfseException ? $e->getMessage() : 'falha inesperada (veja o log).'));
            } finally {
                BaseEmpresa::limpar();
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    private function bases(): array
    {
        if ($this->option('base')) {
            $cand = [$this->option('base')];
        } else {
            try {
                $cand = DB::connection(config('database.default'))->table('bases')->pluck('base')->all();
            } catch (\Throwable $e) {
                report($e);
                $cand = [];
            }
        }
        $ok = [];
        foreach (array_unique($cand) as $b) {
            try {
                if (BaseEmpresa::valida($b) && Schema::connection($b)->hasTable('nfse_recebidas') && Schema::connection($b)->hasTable('empresa_certificado')
                    && DB::connection($b)->table('empresa_certificado')->where('ativo', 1)->exists()) {
                    $ok[] = $b;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $ok;
    }
}
