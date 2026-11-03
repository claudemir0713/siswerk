<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Item de menu "Cobranca Bancaria" (banco central schmitt_acesso). Quem enxerga e quem recebe a permissao na tela
 * Menu > Permissoes; a rota tambem confere a permissao (FinanceiroEscopo::autorizar).
 * Rodar com: php artisan migrate --path=database/migrations/acesso
 */
class MenuCobrancaBancaria extends Migration
{
    public function up()
    {
        $c = DB::connection(config('database.default'));
        if (!$c->getSchemaBuilder()->hasTable('menu')) {
            return;
        }
        $ref = $c->table('menu')->where('rota', 'financeiro.listAll')->value('ordem');
        $itens = [
            ['cobranca.index', 'Cobrança Bancária', 'fas fa-barcode', '5'],
        ];
        foreach ($itens as [$rota, $desc, $icone, $sufixo]) {
            if ($c->table('menu')->where('rota', $rota)->exists()) {
                continue;
            }
            $c->table('menu')->insert([
                'ordem' => $ref !== null ? $ref . $sufixo : '99' . $sufixo,
                'descricao' => $desc,
                'tipo' => 'Link',
                'rota' => $rota,
                'icone' => $icone,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down()
    {
        DB::connection(config('database.default'))->table('menu')->whereIn('rota', ['cobranca.index', 'cobranca.configuracao'])->delete();
    }
}
