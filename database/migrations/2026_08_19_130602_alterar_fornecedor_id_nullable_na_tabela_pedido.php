<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AlterarFornecedorIdNullableNaTabelaPedido extends Migration
{
    public function up()
    {
        DB::statement("ALTER TABLE pedido MODIFY fornecedor_id INT NULL");
    }

    public function down()
    {
        /*
         * Antes de voltar para NOT NULL, troca registros NULL por 0.
         * Isso evita erro no rollback caso existam pedidos sem fornecedor.
         */
        DB::statement("UPDATE pedido SET fornecedor_id = 0 WHERE fornecedor_id IS NULL");

        DB::statement("ALTER TABLE pedido MODIFY fornecedor_id INT NOT NULL");
    }
}