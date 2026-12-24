<?php

namespace Database\Seeders;

use App\Models\menu;
use Illuminate\Database\Seeder;

/**
 * Inclui "Grupos de produto" (cadastro de grupos/subgrupos e conta de cada um) em Cadastros SEM truncar o menu; se ja existir (era "Conta por grupo" em Compras), move e renomeia. Idempotente.
 * Nao libera para ninguem: isso se faz em Menu Usuario.
 *
 * /c/xampp82/php/php.exe artisan db:seed --class=MenuContaPorGrupoSeeder
 */
class MenuContaPorGrupoSeeder extends Seeder
{
    public function run()
    {
        $m = menu::where('rota', 'prod.grupoConta')->first();
        if ($m) {
            $m->update(['ordem' => '01.0029', 'descricao' => 'Grupos de produto']);
        } else {
            menu::create(['rota' => 'prod.grupoConta', 'ordem' => '01.0029', 'descricao' => 'Grupos de produto', 'tipo' => 'Link', 'icone' => 'fas fa-sitemap']);
        }
        // "Classificar produtos" virou aba dentro de Grupos de produto: nao ha mais item de menu proprio.
    }
}
