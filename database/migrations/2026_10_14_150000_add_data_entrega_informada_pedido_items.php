<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data de entrega informada na analise da solicitacao, por item do pedido.
 * `pedido_items.data_entrega` e sobrescrita com a data de chegada ao receber a
 * nota; esta coluna guarda o que foi informado ao gerar o pedido. Pedidos
 * antigos recebem a entrega do proprio pedido (que nao e sobrescrita).
 */
class AddDataEntregaInformadaPedidoItems extends Migration
{
    public function up()
    {
        Schema::table('pedido_items', function (Blueprint $table) {
            $table->date('data_entrega_informada')->nullable()->after('data_entrega');
        });

        DB::statement('UPDATE pedido_items pi INNER JOIN pedido p ON p.id = pi.pedido_id SET pi.data_entrega_informada = p.data_entrega WHERE pi.data_entrega_informada IS NULL');
    }

    public function down()
    {
        Schema::table('pedido_items', function (Blueprint $table) {
            $table->dropColumn('data_entrega_informada');
        });
    }
}
