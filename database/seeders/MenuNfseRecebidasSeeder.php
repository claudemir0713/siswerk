<?php

namespace Database\Seeders;

use App\Models\menu;
use App\Support\MenuAcesso;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Inclui "NFS-e Recebidas" no grupo Compras SEM truncar a tabela. Idempotente.
 * Libera o item somente para quem ja tem a tela de NFS-e (que ja dava acesso as recebidas): nao amplia acesso.
 *
 * php artisan db:seed --class=MenuNfseRecebidasSeeder
 */
class MenuNfseRecebidasSeeder extends Seeder
{
    public function run()
    {
        // 03.0041 = logo abaixo de Notas de Compra (03.004); updateOrCreate reposiciona quem ja tinha o item
        menu::updateOrCreate(
            ['rota' => 'nfse.recebidas'],
            ['ordem' => '03.0041', 'descricao' => 'NFS-e Recebidas', 'tipo' => 'Link', 'icone' => 'fas fa-file-download']
        );
        $c = DB::connection(config('database.default'));
        $usuarios = $c->table('menu_usuario')->join('menu', 'menu.id', '=', 'menu_usuario.menuId')->where('menu.rota', 'nfse.index')
            ->whereNull('menu_usuario.deleted_at')->pluck('menu_usuario.usuarioId');
        foreach ($usuarios as $u) {
            MenuAcesso::liberar((int) $u, 'nfse.recebidas');
        }
    }
}
