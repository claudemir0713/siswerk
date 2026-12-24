<?php

namespace App\Services\Terreno;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Permissao por acao e por empresa (base). O acesso a tela continua vindo de menu/menu_usuario (central);
 * dentro dela, cada acao exige uma linha em terreno_permissoes DA BASE ATIVA. Usuarios listados em
 * config('terreno.administradores') tem todas as acoes (necessario para configurar a primeira vez).
 */
class TerrenoPermissao
{
    private static $cache = [];

    private static function base(): string
    {
        return (string) session('base');
    }

    public static function limpar(): void
    {
        self::$cache = [];
    }

    public static function admin(): bool
    {
        return in_array((int) Auth::id(), config('terreno.administradores', []), true);
    }

    /** O usuario precisa pertencer a empresa (usuario_base) em uso: nunca confia so na sessao. */
    public static function empresaValida(): bool
    {
        $base = self::base();
        if ($base === '') {
            return false;
        }
        $k = 'emp|' . Auth::id() . '|' . $base;
        if (!isset(self::$cache[$k])) {
            self::$cache[$k] = DB::connection(config('database.default'))->table('usuario_base')
                ->join('bases', 'bases.id', '=', 'usuario_base.base_id')
                ->where('usuario_base.usuario_id', Auth::id())->where('bases.base', $base)->exists();
        }
        return self::$cache[$k];
    }

    public static function menuLiberado(string $rota): bool
    {
        $k = 'menu|' . Auth::id() . '|' . $rota;
        if (!isset(self::$cache[$k])) {
            self::$cache[$k] = self::admin() || DB::connection(config('database.default'))->table('menu_usuario')
                ->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
                ->where('menu_usuario.usuarioId', Auth::id())->where('menu.rota', $rota)
                ->whereNull('menu_usuario.deleted_at')->exists();
        }
        return self::$cache[$k];
    }

    private static function linhas(): array
    {
        $k = 'acoes|' . Auth::id() . '|' . self::base();
        if (!isset(self::$cache[$k])) {
            self::$cache[$k] = DB::connection(self::base())->table('terreno_permissoes')->where('usuario_id', Auth::id())->get()->keyBy('acao')->all();
        }
        return self::$cache[$k];
    }

    public static function pode(string $acao): bool
    {
        if (!self::empresaValida() || !self::menuLiberado(config('terreno.rota_menu'))) {
            return false;
        }
        return self::admin() || isset(self::linhas()[$acao]);
    }

    /** Alcada da acao: null = sem limite. */
    public static function limite(string $acao): ?float
    {
        if (self::admin()) {
            return null;
        }
        $l = self::linhas()[$acao] ?? null;
        return ($l && $l->valor_limite !== null) ? (float) $l->valor_limite : null;
    }

    public static function exigir(string $acao): void
    {
        if (!self::pode($acao)) {
            throw new TerrenoException('Você não tem permissão para esta ação nesta empresa.', 403);
        }
    }

    public static function todas(): array
    {
        $r = [];
        foreach (array_keys(config('terreno.acoes')) as $a) {
            $r[$a] = self::pode($a);
        }
        return $r;
    }

    public static function podeAdministrar(): bool
    {
        return self::empresaValida() && self::menuLiberado(config('terreno.rota_permissoes'));
    }
}
