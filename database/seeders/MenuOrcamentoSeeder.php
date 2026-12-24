<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Orcamento Executivo" e "Permissoes de Orcamento" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario (ou ao salvar permissoes na propria tela).
 *
 * php artisan db:seed --class=MenuOrcamentoSeeder
 */
class MenuOrcamentoSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'orc.index'],
            ['ordem' => '01.504', 'descricao' => 'Orçamento Executivo', 'tipo' => 'Link', 'icone' => 'fas fa-calculator']
        );
        menu::firstOrCreate(
            ['rota' => 'orc.permissoes'],
            ['ordem' => '09.008', 'descricao' => 'Permissões de Orçamento', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
