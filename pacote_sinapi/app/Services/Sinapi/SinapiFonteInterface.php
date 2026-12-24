<?php

namespace App\Services\Sinapi;

/**
 * Fonte dos arquivos mensais do SINAPI. A implementacao oficial (SinapiArquivoCaixaService) le a pagina da CAIXA configurada;
 * em testes pode ser substituida por uma fonte local (config sinapi.fonte_classe).
 */
interface SinapiFonteInterface
{
    /**
     * Publicacoes encontradas: cada item ['competencia' => 'AAAA-MM', 'nome' => string, 'url' => string].
     * Nao depende de URL fixa: a lista vem do que a fonte oficial publica no momento.
     */
    public function listar(): array;

    /** Assinatura barata do arquivo remoto (tamanho|etag|ultima modificacao) para detectar retificacao sem baixar; null se indisponivel. */
    public function assinatura(string $url): ?string;

    /**
     * Baixa o arquivo para $destino (HTTPS, dominio permitido, limite de tamanho).
     * Retorna ['tamanho' => int, 'mime' => string, 'sha256' => string, 'nome' => string].
     */
    public function baixar(string $url, string $destino, int $timeout, int $maxBytes): array;
}
