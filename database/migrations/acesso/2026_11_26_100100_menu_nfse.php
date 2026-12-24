<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Item de menu "NFS-e" (banco central de acesso), logo depois de Cobranca Bancaria no grupo do Financeiro. Quem enxerga e quem recebe a
 * permissao na tela Menu > Permissoes; a rota tambem confere a permissao (FinanceiroEscopo::autorizar).
 * Rodar com: php artisan migrate --path=database/migrations/acesso
 */
class MenuNfse extends Migration
{
    public function up()
    {
        $c = DB::connection(config('database.default'));
        if (!$c->getSchemaBuilder()->hasTable('menu')) {
            return;
        }
        if ($c->table('menu')->where('rota', 'nfse.index')->exists()) {
            return;
        }
        $ref = $c->table('menu')->where('rota', 'financeiro.listAll')->value('ordem');
        $c->table('menu')->insert([
            'ordem' => $ref !== null ? $ref . '6' : '996',
            'descricao' => 'NFS-e',
            'tipo' => 'Link',
            'rota' => 'nfse.index',
            'icone' => 'fas fa-file-invoice',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        DB::connection(config('database.default'))->table('menu')->where('rota', 'nfse.index')->delete();
    }
}
