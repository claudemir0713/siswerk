<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiImportacaoService;
use App\Services\Sinapi\SinapiPublicacaoService;

/** Importacao definitiva em transacao, somente apos a aprovacao humana. Timeout de 1.800 s. */
class SinapiImportarDadosJob extends SinapiJobBase
{
    protected function etapa(): string
    {
        return 'importar';
    }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        $svc->estado($this->pubId, 'IMPORTANDO', 'Importação definitiva iniciada.');
        $r = (new SinapiImportacaoService($this->base))->importar($this->pubId, function ($pct) use ($svc, $execId) {
            $svc->progresso($execId, $this->pubId, $pct);
        });
        $svc->estado($this->pubId, 'IMPORTADA', 'Importação concluída' . (!empty($r['ja_importada']) ? ' (já estava importada).' : ': ' . ($r['linhas'] ?? 0) . ' linha(s).'));
        $svc->despachar('SinapiPublicarCompetenciaJob', $this->pubId);
        return 'Importação concluída.';
    }
}
