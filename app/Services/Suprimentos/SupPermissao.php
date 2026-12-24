<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;
use App\Services\Terreno\TerrenoPermissao;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Permissao por acao, por empresa (base) e por empreendimento do modulo Suprimentos e Contratos.
 * O acesso a tela vem de menu/menu_usuario (central); cada acao exige uma linha em sup_permissoes DA BASE ATIVA.
 * Acesso por empreendimento: se o usuario tem linhas em sup_acessos, so enxerga esses empreendimentos; sem linhas, todos.
 */
class SupPermissao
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
        return in_array((int) Auth::id(), config('suprimentos.administradores', []), true);
    }

    public static function empresaValida(): bool
    {
        return TerrenoPermissao::empresaValida();
    }

    public static function menuLiberado(string $rota): bool
    {
        $k = 'smenu|' . Auth::id() . '|' . $rota;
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
        $k = 'sacoes|' . Auth::id() . '|' . self::base();
        if (!isset(self::$cache[$k])) {
            self::$cache[$k] = DB::connection(self::base())->table('sup_permissoes')->where('usuario_id', Auth::id())->get()->keyBy('acao')->all();
        }
        return self::$cache[$k];
    }

    public static function pode(string $acao): bool
    {
        if (!self::empresaValida() || !self::menuLiberado(config('suprimentos.rota_menu'))) {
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

    /** Empreendimentos liberados ao usuario: null = todos. */
    public static function empreendimentos(): ?array
    {
        if (self::admin()) {
            return null;
        }
        $k = 'semps|' . Auth::id() . '|' . self::base();
        if (!isset(self::$cache[$k])) {
            $ids = DB::connection(self::base())->table('sup_acessos')->where('usuario_id', Auth::id())->pluck('emp_id')->map(function ($x) { return (int) $x; })->all();
            self::$cache[$k] = $ids ?: null;
        }
        return self::$cache[$k];
    }

    public static function podeEmp(int $empId): bool
    {
        $l = self::empreendimentos();
        return $l === null || in_array($empId, $l, true);
    }

    public static function todas(): array
    {
        $r = [];
        foreach (array_keys(config('suprimentos.acoes')) as $a) {
            $r[$a] = self::pode($a);
        }
        return $r;
    }

    public static function podeAdministrar(): bool
    {
        return self::empresaValida() && self::menuLiberado(config('suprimentos.rota_permissoes'));
    }
}
