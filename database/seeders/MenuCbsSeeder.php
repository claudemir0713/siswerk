<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Apuração CBS" no menu (grupo Financeiro, 04.xxx) SEM truncar a tabela. Idempotente.
 * Nao libera para ninguem: o acesso vem de Menu Usuario.
 *
 * php artisan db:seed --class=MenuCbsSeeder
 */
class MenuCbsSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'cbs.index'],
            ['ordem' => '04.020', 'descricao' => 'Apuração CBS', 'tipo' => 'Link', 'icone' => 'fas fa-balance-scale']
        );
    }
}
