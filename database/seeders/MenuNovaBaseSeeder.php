<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui o item "Criar Nova Base" no menu SEM truncar a tabela (o MenuSeeder
 * apaga e recria tudo, o que quebraria os ids em menu_usuario). Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario.
 *
 * php artisan db:seed --class=MenuNovaBaseSeeder
 */
class MenuNovaBaseSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'baseNova.index'],
            ['ordem' => '01.014', 'descricao' => 'Criar Nova Base', 'tipo' => 'Link', 'icone' => 'fas fa-database']
        );
    }
}
