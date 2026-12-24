<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComPermissao;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Permissão por ação da Conferência Financeira. Reaproveita o que já existe: o acesso à tela vem do menu (menu_usuario),
 * a empresa é a do usuário e cada ação exige uma linha em com_permissoes DA EMPRESA ATIVA (a mesma tabela do Comercial).
 * Administradores do Comercial passam em todas as ações, mas a regra "quem propõe não aprova" vale para todos.
 */
class FinConferenciaPermissao
{
    public static function pode(string $acao): bool
    {
        if (!isset(config('fin_conferencia.acoes')[$acao]) || !ComPermissao::empresaValida()) {
            return false;
        }
        if (!ComPermissao::menuLiberado(config('fin_conferencia.rota_menu'))) {
            return false;
        }
        if (ComPermissao::admin()) {
            return true;
        }
        return DB::connection((string) session('base'))->table('com_permissoes')
            ->where('usuario_id', Auth::id())->where('acao', $acao)->exists();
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
        foreach (array_keys(config('fin_conferencia.acoes')) as $a) {
            $r[$a] = self::pode($a);
        }
        return $r;
    }
}
