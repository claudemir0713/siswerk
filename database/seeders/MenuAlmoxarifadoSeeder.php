<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Solicitar compra" (tela simples do almoxarifado) no grupo Compras SEM truncar o menu
 * (o MenuSeeder apaga e recria tudo). Idempotente. Nao libera para ninguem: isso se faz em Menu Usuario.
 *
 * /c/xampp82/php/php.exe artisan db:seed --class=MenuAlmoxarifadoSeeder
 */
class MenuAlmoxarifadoSeeder extends Seeder
{
    public function run()
    {
        menu::firstOrCreate(
            ['rota' => 'solicitacaoCompra.almoxarifado'],
            ['ordem' => '03.0011', 'descricao' => 'Solicitar compra', 'tipo' => 'Link', 'icone' => 'fas fa-dolly-flatbed']
        );
    }
}
