<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiNotificador;
use App\Services\Sinapi\SinapiPreparacaoService;
use App\Services\Sinapi\SinapiPublicacaoService;
use App\Services\Terreno\TerrenoException;

/** Filtra Santa Catarina para tabelas de staging e compara com a competencia anterior. NAO altera a base publicada. */
class SinapiPrepararImportacaoJob extends SinapiJobBase
{
    protected function etapa(): string
    {
        return 'preparar';
    }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        $svc->estado($this->pubId, 'PREPARANDO', 'Preparação dos dados de ' . config('sinapi.uf') . ' iniciada.');
        $r = (new SinapiPreparacaoService($this->base))->preparar($this->pubId, function ($pct) use ($svc, $execId) {
            $svc->progresso($execId, $this->pubId, $pct);
        });
        $c = $r['comparacao'];
        $alertas = (int) ($c['variacoes_alerta'] ?? 0);
        $svc->estado($this->pubId, 'AGUARDANDO_APROVACAO', 'Preparação concluída: aguardando aprovação humana. ' . $alertas . ' variação(ões) acima do limite.');
        $p = $svc->pub($this->pubId);
        (new SinapiNotificador($this->base))->avisar('SINAPI: competência aguardando aprovação', 'A competência ' . $p->competencia . ' foi preparada e aguarda aprovação humana. Variações acima do limite: ' . $alertas . '.');
        return 'Preparação concluída.';
    }

    protected function falhaDeNegocio(SinapiPublicacaoService $svc, TerrenoException $e): void
    {
        $texto = implode(' ', $e->erros());
        $svc->estado($this->pubId, 'ARQUIVO_INVALIDO', 'Dados inválidos para importação: ' . $texto, ['erro' => mb_substr($texto, 0, 2000)]);
        (new SinapiNotificador($this->base))->avisar('SINAPI: dados inválidos', $texto);
    }
}
