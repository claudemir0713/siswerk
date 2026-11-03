<?php

namespace App\Services\BotCompras;

/**
 * Celulares do bot. O cadastro guarda o que foi digitado (so os digitos); a
 * comparacao com o numero que o Telegram manda usa a chave, que ignora o 9 a
 * mais do celular: conta antiga no Telegram pode estar sem ele.
 */
class Telefone
{
    public static function limpar(?string $numero): ?string
    {
        $digitos = ltrim(preg_replace('/\D/', '', (string) $numero), '0');
        return $digitos === '' ? null : $digitos;
    }

    /** 55 + DDD + 8 ultimos digitos; null se nao parecer celular brasileiro com DDD. */
    public static function chave(?string $numero): ?string
    {
        $digitos = self::limpar($numero);
        if ($digitos === null) return null;
        if (strlen($digitos) === 10 || strlen($digitos) === 11) $digitos = '55' . $digitos;
        if (strpos($digitos, '55') !== 0 || strlen($digitos) < 12 || strlen($digitos) > 13) return null;
        return substr($digitos, 0, 4) . substr($digitos, -8);
    }

    public static function formatar(?string $numero): string
    {
        $digitos = self::limpar($numero);
        if ($digitos === null) return '';
        if (strlen($digitos) > 11 && strpos($digitos, '55') === 0) $digitos = substr($digitos, 2);
        if (strlen($digitos) === 11) return '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 5) . '-' . substr($digitos, 7);
        if (strlen($digitos) === 10) return '(' . substr($digitos, 0, 2) . ') ' . substr($digitos, 2, 4) . '-' . substr($digitos, 6);
        return $digitos;
    }
}
