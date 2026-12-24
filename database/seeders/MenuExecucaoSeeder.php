<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Execução e Diário de Obra" e "Permissões de Execução" no menu SEM truncar a tabela. Idempotente.
 * Não libera o menu para ninguém: isso se faz em Menu Usuário (ou ao salvar permissões na própria tela).
 *
 * php artisan db:seed --class=MenuExecucaoSeeder
 */
class MenuExecucaoSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'exe.index'],
            ['ordem' => '01.506', 'descricao' => 'Execução e Diário de Obra', 'tipo' => 'Link', 'icone' => 'fas fa-hard-hat']
        );
        menu::firstOrCreate(
            ['rota' => 'exe.permissoes'],
            ['ordem' => '09.011', 'descricao' => 'Permissões de Execução', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
