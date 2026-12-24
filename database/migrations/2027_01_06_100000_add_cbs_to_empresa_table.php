<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Parametros da CBS no cadastro da empresa: aliquota usada na cotacao e se a empresa se credita. So acrescenta colunas, nas bases que ja tem empresa. */
class AddCbsToEmpresaTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('empresa') || !$s->hasTable('solicitacao_compras')) {
                    continue;
                }
                if (!$s->hasColumn('empresa', 'cbs_aliquota')) {
                    $s->table('empresa', function (Blueprint $t) {
                        $t->decimal('cbs_aliquota', 6, 3)->default(8.8);
                    });
                }
                if (!$s->hasColumn('empresa', 'cbs_credita')) {
                    $s->table('empresa', function (Blueprint $t) {
                        $t->boolean('cbs_credita')->default(true);
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}
