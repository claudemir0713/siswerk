<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Estruturacao do Empreendimento" e "Permissoes de Empreendimento" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario (ou ao salvar permissoes na propria tela).
 *
 * php artisan db:seed --class=MenuEmpreendimentoSeeder
 */
class MenuEmpreendimentoSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'emp.index'],
            ['ordem' => '01.030', 'descricao' => 'Estruturação do Empreendimento', 'tipo' => 'Link', 'icone' => 'fas fa-building']
        );
        menu::firstOrCreate(
            ['rota' => 'emp.permissoes'],
            ['ordem' => '01.031', 'descricao' => 'Permissões de Empreendimento', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}
