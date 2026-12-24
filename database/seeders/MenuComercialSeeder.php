<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Comercial e Vendas" e "Permissoes do Comercial" no menu SEM truncar a tabela. Idempotente.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario (ou ao salvar permissoes na propria tela).
 *
 * php artisan db:seed --class=MenuComercialSeeder
 */
class MenuComercialSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'com.index'],
            ['ordem' => '02.010', 'descricao' => 'Comercial e Vendas', 'tipo' => 'Link', 'icone' => 'fas fa-handshake']
        );
        menu::firstOrCreate(
            ['rota' => 'com.permissoes'],
            ['ordem' => '09.009', 'descricao' => 'Permissões do Comercial', 'tipo' => 'Link', 'icone' => 'fas fa-user-lock']
        );
    }
}