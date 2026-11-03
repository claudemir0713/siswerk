<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSolicitacaoComprasTable extends Migration
{
    public function up()
    {
        Schema::create('solicitacao_compras', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('nr_solicitacao', 60)->unique();
            $table->unsignedBigInteger('id_centro_custo');
            $table->unsignedBigInteger('id_conta');
            $table->date('data_solicitacao');
            $table->date('data_necessidade');
            $table->string('status', 30)->default('SOLICITADO');
            $table->text('obs')->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamp('enviada_em')->nullable();
            $table->timestamp('atendida_em')->nullable();
            $table->timestamp('cancelada_em')->nullable();
            $table->timestamps();

            $table->index('id_centro_custo', 'idx_sc_centro_custo');
            $table->index('id_conta', 'idx_sc_conta');
            $table->index('usuario_id', 'idx_sc_usuario');
            $table->index('data_solicitacao', 'idx_sc_data_solicitacao');
            $table->index('data_necessidade', 'idx_sc_data_necessidade');
            $table->index('status', 'idx_sc_status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('solicitacao_compras');
    }
}
