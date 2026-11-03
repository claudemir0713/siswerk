<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSolicitacaoCompraLinksToPedidoTables extends Migration
{
    public function up()
    {
        Schema::table('pedido', function (Blueprint $table) {
            $table->unsignedBigInteger('solicitacao_compra_id')->nullable()->after('id');
            $table->index('solicitacao_compra_id', 'idx_pedido_solicitacao_compra');
        });

        Schema::table('pedido_items', function (Blueprint $table) {
            $table->unsignedBigInteger('solicitacao_compra_item_id')->nullable()->after('pedido_id');
            $table->index('solicitacao_compra_item_id', 'idx_pedido_item_solicitacao_item');
        });
    }

    public function down()
    {
        Schema::table('pedido_items', function (Blueprint $table) {
            $table->dropIndex('idx_pedido_item_solicitacao_item');
            $table->dropColumn('solicitacao_compra_item_id');
        });

        Schema::table('pedido', function (Blueprint $table) {
            $table->dropIndex('idx_pedido_solicitacao_compra');
            $table->dropColumn('solicitacao_compra_id');
        });
    }
}
