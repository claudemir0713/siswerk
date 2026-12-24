<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Aquisicao de Terreno" e "Permissoes de Terreno" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario.
 *
 * php artisan db:seed --class=MenuTerrenoSeeder
 */
class MenuTerrenoSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'terrenos.index'],
            ['ordem' => '01.020', 'descricao' => 'Aquisição de Terreno', 'tipo' => 'Link', 'icone' => 'fas fa-map-marked-alt']
        );
        menu::firstOrCreate(
            ['rota' => 'terrenos.permissoes'],
            ['ordem' => '01.021', 'descricao' => 'Permissões de Terreno', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
