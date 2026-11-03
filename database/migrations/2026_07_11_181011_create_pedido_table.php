<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePedidoTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('pedido', function (Blueprint $table) {
            $table->id();
            $table->integer('fornecedor_id')->index();
            $table->integer('id_centro_custo')->index();
            $table->integer('id_conta')->index();
            $table->string('nr_pedido', 50)->unique();
            $table->string('obra', 255)->nullable();
            $table->string('etapa', 255)->nullable();
            $table->date('data_pedido')->nullable();
            $table->date('data_entrega')->nullable();
            $table->string('status', 50)->default('ABERTO');
            $table->string('cond_pgto', 100)->nullable();
            $table->decimal('total', 15, 2)->default(0);
            $table->string('obs', 255)->nullable();
            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('pedido');
    }
}
