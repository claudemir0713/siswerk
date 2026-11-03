<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSolicitacaoCompraItemsTable extends Migration
{
    public function up()
    {
        Schema::create('solicitacao_compra_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('solicitacao_compra_id');
            $table->string('produto_id', 60)->nullable();
            $table->text('descricao');
            $table->string('und', 20);
            $table->decimal('quantidade', 15, 3);
            $table->decimal('quantidade_atendida', 15, 3)->default(0);
            $table->decimal('quantidade_saldo', 15, 3);
            $table->date('data_necessidade')->nullable();
            $table->string('status', 30)->default('PENDENTE');
            $table->text('obs')->nullable();
            $table->timestamps();

            $table->foreign('solicitacao_compra_id', 'fk_sci_solicitacao')
                ->references('id')
                ->on('solicitacao_compras')
                ->onDelete('cascade');

            $table->index('produto_id', 'idx_sci_produto');
            $table->index('data_necessidade', 'idx_sci_data_necessidade');
            $table->index('status', 'idx_sci_status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('solicitacao_compra_items');
    }
}
