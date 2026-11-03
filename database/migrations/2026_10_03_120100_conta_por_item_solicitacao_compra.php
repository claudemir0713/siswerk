<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A conta contabil passa a ser definida por quem compra, na analise: quem pede
 * (pelo sistema ou pelo bot do Telegram) nao precisa saber. A conta do
 * cabecalho vira a conta padrao, opcional, e cada item pode ter a sua; ao gerar,
 * sai um pedido por fornecedor e por conta, porque cada nota tem uma conta so.
 */
class ContaPorItemSolicitacaoCompra extends Migration
{
    public function up()
    {
        // MODIFY direto: o projeto nao tem doctrine/dbal, que o ->change() exige.
        DB::statement('ALTER TABLE solicitacao_compras MODIFY id_conta BIGINT UNSIGNED NULL');

        Schema::table('solicitacao_compra_items', function (Blueprint $table) {
            $table->unsignedBigInteger('id_conta')->nullable()->after('und');
        });
    }

    public function down()
    {
        Schema::table('solicitacao_compra_items', function (Blueprint $table) {
            $table->dropColumn('id_conta');
        });

        DB::statement('UPDATE solicitacao_compras SET id_conta = 0 WHERE id_conta IS NULL');
        DB::statement('ALTER TABLE solicitacao_compras MODIFY id_conta BIGINT UNSIGNED NOT NULL');
    }
}
