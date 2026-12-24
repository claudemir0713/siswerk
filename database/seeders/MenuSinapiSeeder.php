<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Automacao SINAPI" no menu (grupo Incorporacao) SEM truncar a tabela. Idempotente.
 * Nao libera para ninguem: o acesso vem de Menu Usuario e das acoes "Automacao SINAPI" em Permissoes de Orcamento.
 *
 * php artisan db:seed --class=MenuSinapiSeeder
 */
class MenuSinapiSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'orc.sinapi.index'],
            ['ordem' => '01.505', 'descricao' => 'Automação SINAPI', 'tipo' => 'Link', 'icone' => 'fas fa-sync-alt']
        );
    }
}
