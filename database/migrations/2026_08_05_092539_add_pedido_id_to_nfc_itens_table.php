<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPedidoIdToNfcItensTable extends Migration
{
    public function up()
    {
        Schema::table('nfc_itens', function (Blueprint $table) {
            if (!Schema::hasColumn('nfc_itens', 'pedido_id')) {
                $table->unsignedBigInteger('pedido_id')
                    ->nullable()
                    ->after('nf_itens_id_origem');

                $table->index('pedido_id', 'idx_nfc_itens_pedido_id');
            }
        });
    }

    public function down()
    {
        Schema::table('nfc_itens', function (Blueprint $table) {
            if (Schema::hasColumn('nfc_itens', 'pedido_id')) {
                $table->dropIndex('idx_nfc_itens_pedido_id');
                $table->dropColumn('pedido_id');
            }
        });
    }
}
