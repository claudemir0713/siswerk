<?php

namespace App\Jobs\Cobranca;

use App\Services\Cobranca\CobrancaService;

/** Envia um boleto ao banco. Idempotente: se ja houve tentativa, o banco e consultado antes de qualquer reenvio. */
class EmitirBoleto extends TrabalhoCobranca
{
    public function __construct(string $base, public int $tituloId, public int $tentativa = 1)
    {
        parent::__construct($base);
    }

    protected function executar(): void
    {
        $r = app(CobrancaService::class)->transmitir($this->tituloId, 'job');
        if (! $this->encadear() || empty($r['retentar_em'])) {
            return;
        }
        if ($r['estado'] === 'processando') {
            self::consultarDepois($this->base, $this->tituloId, (int) $r['retentar_em']);
        } elseif ($this->tentativa < 8) {   // indefinido/adiado: tenta de novo (transmitir consulta antes de reenviar)
            self::dispatch($this->base, $this->tituloId, $this->tentativa + 1)->delay(now()->addSeconds((int) $r['retentar_em']))->onQueue(config('cobranca.fila'));
        }
    }

    private static function consultarDepois(string $base, int $id, int $segundos): void
    {
        ConsultarBoleto::dispatch($base, $id, 'job')->delay(now()->addSeconds($segundos))->onQueue(config('cobranca.fila'));
    }
}
