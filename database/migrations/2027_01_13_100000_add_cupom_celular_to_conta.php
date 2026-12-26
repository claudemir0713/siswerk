<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marca, no cadastro de contas (despesas), quais aparecem como botões na tela do celular do cupom fiscal.
 * Só acrescenta a coluna cupom_celular (0/1) onde a tabela conta existe; idempotente; não altera dados existentes.
 */
class AddCupomCelularToConta extends Migration
{
    public function up()
    {
        foreach (config('database.connections') as $nome => $cfg) {
            if (($cfg['driver'] ?? '') !== 'mysql') {
                continue;
            }
            try {
                $s = Schema::connection($nome);
                if ($s->hasTable('conta') && !$s->hasColumn('conta', 'cupom_celular')) {
                    $s->table('conta', function (Blueprint $t) {
                        $t->tinyInteger('cupom_celular')->default(0);
                    });
                }
            } catch (\Throwable $e) {
                // base inacessivel ou sem permissao: segue para a proxima
            }
        }
    }

    public function down()
    {
    }
}
