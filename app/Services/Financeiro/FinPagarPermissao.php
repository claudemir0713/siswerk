<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComPermissao;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Permissão por ação do Contas a Pagar. Reaproveita o que já existe: o acesso à tela vem do menu (menu_usuario), a empresa é a do
 * usuário e cada ação exige uma linha em com_permissoes DA EMPRESA ATIVA (a mesma tabela do Comercial e da Conferência Financeira).
 * Administradores do Comercial passam em todas as ações. O acesso por empreendimento continua sendo o de com_acessos.
 */
class FinPagarPermissao
{
    public static function pode(string $acao): bool
    {
        if (strpos($acao, 'fin_pagar_') !== 0 || !isset(config('comercial.acoes')[$acao]) || !ComPermissao::empresaValida()) {
            return false;
        }
        if (!ComPermissao::menuLiberado(config('financeiro.rota_menu_pagar'))) {
            return false;
        }
        if (ComPermissao::admin()) {
            return true;
        }
        return DB::connection((string) session('base'))->table('com_permissoes')->where('usuario_id', Auth::id())->where('acao', $acao)->exists();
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
        foreach (array_keys(config('comercial.acoes')) as $a) {
            if (strpos($a, 'fin_pagar_') === 0) { $r[$a] = self::pode($a); }
        }
        return $r;
    }
}
