<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Suprimentos e Contratos" e "Permissoes de Suprimentos" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario (ou ao salvar permissoes na propria tela).
 *
 * php artisan db:seed --class=MenuSuprimentosSeeder
 */
class MenuSuprimentosSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'sup.index'],
            ['ordem' => '03.0001', 'descricao' => 'Suprimentos e Contratos', 'tipo' => 'Link', 'icone' => 'fas fa-truck-loading']
        );
        menu::firstOrCreate(
            ['rota' => 'sup.permissoes'],
            ['ordem' => '09.010', 'descricao' => 'Permissões de Suprimentos', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
