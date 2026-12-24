<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Projetos e Licencas" e "Permissoes de Projetos" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario (ou ao salvar permissoes na propria tela).
 *
 * php artisan db:seed --class=MenuProjetosSeeder
 */
class MenuProjetosSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'prj.index'],
            ['ordem' => '01.040', 'descricao' => 'Projetos e Licenças', 'tipo' => 'Link', 'icone' => 'fas fa-drafting-compass']
        );
        menu::firstOrCreate(
            ['rota' => 'prj.permissoes'],
            ['ordem' => '01.041', 'descricao' => 'Permissões de Projetos', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
