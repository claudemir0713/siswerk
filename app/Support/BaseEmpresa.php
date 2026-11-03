<?php

namespace App\Support;

/**
 * Base (empresa) em uso. Na tela vem da sessao; em jobs, comandos e webhooks nao ha sessao, entao a base e
 * definida explicitamente aqui. Todos os models da cobranca bancaria resolvem a conexao por esta classe.
 */
class BaseEmpresa
{
    private static ?string $forcada = null;

    public static function nome(): string
    {
        if (self::$forcada) {
            return self::$forcada;
        }
        try {
            if (function_exists('session') && session()->has('base')) {
                return (string) session('base');
            }
        } catch (\Throwable $e) {
            // sem sessao (CLI/fila)
        }

        return (string) config('database.default');
    }

    /** Fixa a base para o resto do processo (job, comando, webhook). */
    public static function usar(string $base): void
    {
        self::$forcada = $base;
    }

    public static function forcada(): ?string
    {
        return self::$forcada;
    }

    public static function limpar(): void
    {
        self::$forcada = null;
    }

    /** Uma base so e aceita se for uma conexao conhecida: evita nome vindo de fora virar conexao arbitraria. */
    public static function valida(?string $base): bool
    {
        return is_string($base) && $base !== '' && preg_match('/^[a-z][a-z0-9_]{1,47}$/', $base) && (bool) config('database.connections.' . $base);
    }
}
