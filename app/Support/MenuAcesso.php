<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Libera uma rota do menu para um usuario junto com o Titulo (grupo) a que ela pertence.
 * O menu lateral so desenha um item dentro do grupo certo se o Titulo tambem estiver em menu_usuario.
 * Idempotente: restaura registros removidos (deleted_at) e nao duplica.
 */
class MenuAcesso
{
    public static function liberar(int $usuarioId, string $rota): void
    {
        $c = DB::connection(config('database.default'));
        $item = $c->table('menu')->where('rota', $rota)->whereNull('deleted_at')->first(['id', 'ordem']);
        if (!$item) {
            return;
        }
        $titulo = $c->table('menu')->whereIn('tipo', ['Título', 'TÃ­tulo'])->whereNull('deleted_at')
            ->where('ordem', '<=', $item->ordem)->orderByDesc('ordem')->first(['id']);
        foreach (array_filter([$titulo->id ?? null, $item->id]) as $menuId) {
            $reg = $c->table('menu_usuario')->where('usuarioId', $usuarioId)->where('menuId', $menuId)->first();
            if (!$reg) {
                $c->table('menu_usuario')->insert(['usuarioId' => $usuarioId, 'menuId' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            } elseif ($reg->deleted_at !== null) {
                $c->table('menu_usuario')->where('id', $reg->id)->update(['deleted_at' => null, 'updated_at' => now()]);
            }
        }
    }
}
