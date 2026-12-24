<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiPublicacaoService;
use App\Services\Terreno\TerrenoException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Base dos jobs da automacao SINAPI: fila exclusiva "sinapi", 3 tentativas com backoff de 60/300/900 s, rastreio em sinapi_execucoes
 * e guarda de estado (um job duplicado ou fora de ordem e ignorado sem efeito colateral = idempotencia).
 */
abstract class SinapiJobBase implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 3;
    public $timeout = 600;
    public $failOnTimeout = true;
    public $base;
    public $pubId;
    public $extra;

    public function __construct(string $base, ?int $pubId = null, array $extra = [])
    {
        $this->base = $base;
        $this->pubId = $pubId;
        $this->extra = $extra;
        $this->tries = (int) config('sinapi.fila.tentativas', 3);
        $this->timeout = (int) (config('sinapi.fila.timeouts')[$this->etapa()] ?? 600);
        $this->onQueue((string) config('sinapi.fila.nome', 'sinapi'));
        if ($c = config('sinapi.fila.conexao')) {
            $this->onConnection($c);
        }
    }

    public function backoff(): array
    {
        return (array) config('sinapi.fila.backoff', [60, 300, 900]);
    }

    /** Nome curto da etapa: verificar, baixar, validar, preparar, importar, publicar. */
    abstract protected function etapa(): string;

    /** Executa a etapa. Pode lancar TerrenoException (falha de negocio, sem nova tentativa) ou qualquer outra (nova tentativa). */
    abstract protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string;

    public function handle()
    {
        // planilhas oficiais grandes (13 MB de XLSX): sem limite de tempo e com memoria folgada, inclusive quando roda em sync dentro da requisicao
        @set_time_limit(0);
        @ini_set('memory_limit', '2048M');
        $svc = new SinapiPublicacaoService($this->base);
        if ($this->pubId) {
            $p = $svc->pub($this->pubId);
            $entrada = SinapiPublicacaoService::ENTRADA[$this->etapa()] ?? null;
            if ($entrada && !in_array($p->estado, $entrada, true)) {
                $svc->log($this->pubId, 'INFO', 'Etapa "' . $this->etapa() . '" ignorada: a publicação está em ' . $p->estado . '.');
                return;
            }
        }
        $exec = $svc->iniciarExecucao($this->pubId, class_basename(static::class), $this->attempts());
        try {
            $msg = $this->executar($svc, $exec);
            $svc->finalizarExecucao($exec, true, $msg);
        } catch (\Throwable $e) {
            if ($this->canceladaDuranteExecucao($svc)) {
                $svc->finalizarExecucao($exec, true, 'Interrompida: a publicação foi cancelada durante o processamento.');
                $svc->log($this->pubId, 'INFO', 'Etapa "' . $this->etapa() . '" interrompida: a publicação foi cancelada durante o processamento.');
                return;
            }
            if (!($e instanceof TerrenoException)) {
                $svc->finalizarExecucao($exec, false, $e->getMessage());
                $svc->log($this->pubId, 'WARN', 'Etapa "' . $this->etapa() . '" falhou na tentativa ' . $this->attempts() . '/' . $this->tries . ': ' . $e->getMessage());
                throw $e;                                           // volta para a fila com backoff
            }
            $svc->finalizarExecucao($exec, false, $e->getMessage());
            $this->falhaDeNegocio($svc, $e);
        }
    }

    private function canceladaDuranteExecucao(SinapiPublicacaoService $svc): bool
    {
        return $this->pubId && $svc->pub($this->pubId)->estado === 'CANCELADA';
    }

    /** Falha de negocio: sem nova tentativa. Por padrao vira ERRO; validar/preparar sobrescrevem para ARQUIVO_INVALIDO. */
    protected function falhaDeNegocio(SinapiPublicacaoService $svc, TerrenoException $e): void
    {
        if ($this->pubId) {
            $svc->falhar($this->pubId, $this->etapa(), implode(' ', $e->erros()));
        }
    }

    /** Esgotou as tentativas (ou estourou o timeout). */
    public function failed(\Throwable $e)
    {
        try {
            $svc = new SinapiPublicacaoService($this->base);
            if ($this->pubId) {
                $svc->falhar($this->pubId, $this->etapa(), $e->getMessage());
            } else {
                $svc->log(null, 'ERRO', 'Falha na etapa "' . $this->etapa() . '": ' . $e->getMessage());
                (new \App\Services\Sinapi\SinapiNotificador($this->base))->avisar('SINAPI: falha na verificação', $e->getMessage());
            }
        } catch (\Throwable $e2) {
        }
    }
}
