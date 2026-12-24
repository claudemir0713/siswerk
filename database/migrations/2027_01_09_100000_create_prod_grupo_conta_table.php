<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conta (plano de contas) padrao por grupo / subgrupo de produto, usada ao gerar pedidos para nao informar a conta toda vez.
 * Tabela separada de prod_grupo / prod_sub_grupo, que sao sincronizadas entre as bases. sub_cod = 0 significa "o grupo todo".
 * So cria a tabela nas bases que ja tem prod_grupo e conta.
 */
class CreateProdGrupoContaTable extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if (!$s->hasTable('prod_grupo') || !$s->hasTable('conta') || $s->hasTable('prod_grupo_conta')) {
                    continue;
                }
                $s->create('prod_grupo_conta', function (Blueprint $t) {
                    $t->id();
                    $t->unsignedInteger('gru_cod');
                    $t->unsignedInteger('sub_cod')->default(0);
                    $t->unsignedInteger('id_conta');
                    $t->unsignedBigInteger('usuario_id')->nullable();
                    $t->timestamps();
                    $t->unique(['gru_cod', 'sub_cod'], 'prod_grupo_conta_unico');
                });
            } catch (\Throwable $e) {
                // base inacessivel: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}
