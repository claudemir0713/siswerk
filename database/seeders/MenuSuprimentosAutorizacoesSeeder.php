<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Inclui "Autorizações de Pagamento" no grupo Compras (logo depois de Suprimentos e Contratos), SEM truncar o menu. Idempotente.
 * Libera o item só para quem já tem "Suprimentos e Contratos"; o que cada pessoa faz na tela continua nas Permissões de Suprimentos.
 *
 * /c/xampp82/php/php.exe artisan db:seed --class=MenuSuprimentosAutorizacoesSeeder
 */
class MenuSuprimentosAutorizacoesSeeder extends Seeder
{
    public function run()
    {
        $item = menu::firstOrCreate(
            ['rota' => 'sup.autorizacoes'],
            ['ordem' => '03.0003', 'descricao' => 'Autorizações de Pagamento', 'tipo' => 'Link', 'icone' => 'fas fa-file-signature']
        );
        $sup = menu::where('rota', 'sup.index')->value('id');
        if (!$sup) { return; }
        $usuarios = DB::table('menu_usuario')->where('menuId', $sup)->whereNull('deleted_at')->pluck('usuarioId');
        foreach ($usuarios as $uid) {
            DB::table('menu_usuario')->updateOrInsert(['usuarioId' => $uid, 'menuId' => $item->id], ['deleted_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
