<?php

namespace App\Support;

/**
 * Valida o `return_url` das telas de solicitacao de compra (Analise/Edicao): so
 * aceita a propria listagem (geral ou Minhas), no mesmo host, e devolve apenas
 * caminho + query string. Qualquer outra coisa cai na URL padrao.
 */
class RetornoListagem
{
    private const PERMITIDOS = ['/solicitacao-compra', '/solicitacao-compra/minhas', '/suprimentos'];

    public static function url($valor, string $padrao): string
    {
        $valor = trim((string) $valor);
        if ($valor === '' || preg_match('/[\x00-\x1f]/', $valor) || strpos($valor, chr(92)) !== false) return $padrao;
        $partes = parse_url($valor);
        if ($partes === false) return $padrao;
        if (!empty($partes['scheme']) && !in_array(strtolower($partes['scheme']), ['http', 'https'], true)) return $padrao;
        if (!empty($partes['host']) && strcasecmp($partes['host'], request()->getHost()) !== 0) return $padrao;
        $caminho = rtrim($partes['path'] ?? '', '/');
        if (!in_array($caminho, self::PERMITIDOS, true)) return $padrao;
        return $caminho . (!empty($partes['query']) ? '?' . $partes['query'] : '');
    }
}
