<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiPublicacaoService;

/** Consulta a fonte oficial, detecta nova competencia ou retificacao e dispara o download. Roda diariamente (scheduler) ou sob demanda. */
class SinapiVerificarPublicacaoJob extends SinapiJobBase
{
    protected function etapa(): string { return 'verificar'; }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        $svc->log(null, 'INFO', 'Verificação da publicação SINAPI iniciada.');
        $ids = $svc->detectar($execId);
        return $ids ? count($ids) . ' publicação(ões) detectada(s).' : 'Nenhuma novidade.';
    }
}
