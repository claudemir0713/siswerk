<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Visão Financeira" e "Fluxo Previsto" no menu SEM truncar a tabela (o MenuSeeder
 * apaga e recria tudo, o que quebraria os ids em menu_usuario). Idempotente: pode rodar mais de uma vez.
 * Nao libera o menu para ninguem: isso se faz em Menu Usuario.
 *
 * php artisan db:seed --class=MenuFinanceiroSeeder
 */
class MenuFinanceiroSeeder extends Seeder
{
    public function run()
    {
        $itens = [
            ['rota' => 'visaoFinanceira.index', 'ordem' => '04.007', 'descricao' => 'Visão Financeira', 'icone' => 'fas fa-chart-pie'],
            ['rota' => 'fluxoPrevisto.index', 'ordem' => '04.008', 'descricao' => 'Fluxo Previsto', 'icone' => 'fas fa-chart-line'],
            ['rota' => 'conferenciaFinanceira.index', 'ordem' => '04.009', 'descricao' => 'Conferência Financeira', 'icone' => 'fas fa-clipboard-check'],
            ['rota' => 'pagarFinanceiro.index', 'ordem' => '04.010', 'descricao' => 'Contas a Pagar', 'icone' => 'fas fa-file-invoice-dollar'],
        ];

        foreach ($itens as $i) {
            menu::firstOrCreate(
                ['rota' => $i['rota']],
                ['ordem' => $i['ordem'], 'descricao' => $i['descricao'], 'tipo' => 'Link', 'icone' => $i['icone']]
            );
        }
    }
}
