<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiImportacaoService;
use App\Services\Sinapi\SinapiNotificador;
use App\Services\Sinapi\SinapiPublicacaoService;

/** Libera a competencia para NOVOS orcamentos. Nunca recalcula nem altera orcamentos existentes. */
class SinapiPublicarCompetenciaJob extends SinapiJobBase
{
    protected function etapa(): string
    {
        return 'publicar';
    }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        (new SinapiImportacaoService($this->base))->publicar($this->pubId);
        $p = $svc->pub($this->pubId);
        $svc->estado($this->pubId, 'PUBLICADA', 'Competência ' . $p->competencia . ($p->revisao ? ' R' . $p->revisao : '') . ' publicada para novos orçamentos.', ['publicada_em' => now(), 'progresso' => 100]);
        (new SinapiNotificador($this->base))->avisar('SINAPI: competência publicada', 'A competência ' . $p->competencia . ($p->revisao ? ' (revisão R' . $p->revisao . ')' : '') . ' foi publicada para novos orçamentos.');
        return 'Competência publicada.';
    }
}
