<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desconto por item, frete e totais do pedido gerado pela analise da
 * solicitacao de compra. `pedido_items.valor_total` passa a ser o total
 * liquido do item (quantidade x valor unitario - desconto); a entrega do item
 * e do pedido ja usa as colunas `data_entrega` existentes.
 */
class DescontoFreteEntregaPedidoCompra extends Migration
{
    public function up()
    {
        Schema::table('pedido_items', function (Blueprint $table) {
            // V = valor em R$, P = percentual
            $table->string('desconto_tipo', 1)->nullable()->after('valor_unitario');
            $table->decimal('desconto_valor', 15, 2)->default(0)->after('desconto_tipo');
            $table->decimal('desconto_calculado', 15, 2)->default(0)->after('desconto_valor');
        });

        Schema::table('pedido', function (Blueprint $table) {
            $table->decimal('subtotal_bruto', 15, 2)->default(0)->after('cond_pgto');
            $table->decimal('desconto_total', 15, 2)->default(0)->after('subtotal_bruto');
            $table->decimal('frete', 15, 2)->default(0)->after('desconto_total');
        });
    }

    public function down()
    {
        Schema::table('pedido', function (Blueprint $table) {
            $table->dropColumn(['subtotal_bruto', 'desconto_total', 'frete']);
        });

        Schema::table('pedido_items', function (Blueprint $table) {
            $table->dropColumn(['desconto_tipo', 'desconto_valor', 'desconto_calculado']);
        });
    }
}
