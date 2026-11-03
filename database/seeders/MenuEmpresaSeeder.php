<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Dados da empresa" no menu SEM truncar a tabela (o MenuSeeder apaga e recria tudo, o que
 * quebraria os ids em menu_usuario). Idempotente. Nao libera o menu para ninguem: isso se faz em Menu Usuario.
 *
 * php artisan db:seed --class=MenuEmpresaSeeder
 */
class MenuEmpresaSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'empresa.edit'],
            ['ordem' => '01.015', 'descricao' => 'Dados da empresa', 'tipo' => 'Link', 'icone' => 'fas fa-building']
        );
    }
}
