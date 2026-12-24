<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiPublicacaoService;

/** Baixa o ZIP oficial (HTTPS, dominio permitido, limite de tamanho), calcula o SHA-256 e preserva o original. Timeout de 300 s. */
class SinapiBaixarArquivoJob extends SinapiJobBase
{
    protected function etapa(): string { return 'baixar'; }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        $seguir = $svc->baixar($this->pubId, function ($pct) use ($svc, $execId) { $svc->progresso($execId, $this->pubId, $pct); });
        if ($seguir) {
            $svc->despachar('SinapiValidarArquivoJob', $this->pubId);
        }
        return $seguir ? 'Arquivo baixado.' : 'Sem alteração em relação à revisão existente.';
    }
}
