<?php

namespace Database\Seeders;

use App\Models\menu;
use App\Support\MenuAcesso;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Inclui "NF-e ABI" no grupo Financeiro SEM truncar a tabela. Idempotente.
 * Libera somente para quem já tem a tela de NFS-e (quem já cuida da emissão fiscal).
 *
 * php artisan db:seed --class=MenuNfeAbiSeeder
 */
class MenuNfeAbiSeeder extends Seeder
{
    public function run()
    {
        menu::updateOrCreate(
            ['rota' => 'nfeabi.index'],
            ['ordem' => '04.0017', 'descricao' => 'NF-e ABI (imóveis)', 'tipo' => 'Link', 'icone' => 'fas fa-file-invoice']
        );
        $usuarios = DB::connection(config('database.default'))->table('menu_usuario')->join('menu', 'menu.id', '=', 'menu_usuario.menuId')
            ->where('menu.rota', 'nfse.index')->whereNull('menu_usuario.deleted_at')->pluck('menu_usuario.usuarioId');
        foreach ($usuarios as $u) {
            MenuAcesso::liberar((int) $u, 'nfeabi.index');
        }
    }
}
