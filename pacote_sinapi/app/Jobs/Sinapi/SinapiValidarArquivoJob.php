<?php

namespace App\Jobs\Sinapi;

use App\Services\Sinapi\SinapiNotificador;
use App\Services\Sinapi\SinapiPublicacaoService;
use App\Services\Sinapi\SinapiValidacaoService;

/** Valida origem, formato, MIME, assinatura ZIP, conteudo seguro, cabecalhos e competencia; extrai os XLSX. Compartilhado com a importacao manual. */
class SinapiValidarArquivoJob extends SinapiJobBase
{
    protected function etapa(): string
    {
        return 'validar';
    }

    protected function executar(SinapiPublicacaoService $svc, ?int $execId): ?string
    {
        $svc->estado($this->pubId, 'EM_VALIDACAO', 'Validação do arquivo iniciada.');
        $r = (new SinapiValidacaoService($this->base))->validar($this->pubId, function ($pct) use ($svc, $execId) {
            $svc->progresso($execId, $this->pubId, $pct);
        });
        if (!$r['ok']) {
            $erros = [];
            foreach ($r['verificacoes'] as $v) {
                if ($v['status'] === 'ERRO') {
                    $erros[] = $v['titulo'] . ': ' . $v['detalhe'];
                }
            }
            $texto = implode(' | ', $erros);
            $svc->estado($this->pubId, 'ARQUIVO_INVALIDO', 'Arquivo inválido. ' . $texto, ['erro' => mb_substr($texto, 0, 2000)]);
            (new SinapiNotificador($this->base))->avisar('SINAPI: arquivo inválido', implode("\n", $erros));
            return 'Arquivo inválido.';
        }
        $svc->despachar('SinapiPrepararImportacaoJob', $this->pubId);
        return 'Arquivo válido.';
    }
}
