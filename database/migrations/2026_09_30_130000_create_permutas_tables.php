<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePermutasTables extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('permutas')) {
            Schema::create('permutas', function (Blueprint $table) {
                $table->engine = 'MyISAM';
                $table->charset = 'latin1';
                $table->collation = 'latin1_swedish_ci';

                $table->increments('id');
                $table->string('codigo', 30)->nullable();
                $table->integer('id_reserva')->nullable();
                $table->integer('grupo_id')->nullable();
                $table->integer('cod_cliente')->nullable();
                $table->integer('centro_custo')->nullable();
                $table->integer('nf')->nullable();
                $table->date('data_permuta')->nullable();
                $table->double('valor')->default(0);
                $table->string('tipo_bem', 60)->nullable();
                $table->string('descricao', 255)->nullable();
                $table->string('identificacao', 120)->nullable();
                $table->string('cartorio', 160)->nullable();
                $table->string('endereco', 255)->nullable();
                $table->date('data_entrega')->nullable();
                $table->string('situacao', 40)->default('Pendente de recebimento');
                $table->integer('conta_entrada')->nullable();
                $table->integer('conta_saida')->nullable();
                $table->unsignedInteger('fluxo_entrada_id')->nullable();
                $table->unsignedInteger('fluxo_saida_id')->nullable();
                $table->double('valor_atual')->nullable();
                $table->text('observacoes')->nullable();
                $table->string('usuario', 100)->nullable();
                $table->timestamps();

                $table->unique(['id_reserva', 'nf', 'cod_cliente'], 'uq_permuta_origem');
                $table->index('situacao', 'idx_permuta_situacao');
                $table->index('cod_cliente', 'idx_permuta_cliente');
            });
        }

        if (!Schema::hasTable('permuta_historicos')) {
            Schema::create('permuta_historicos', function (Blueprint $table) {
                $table->engine = 'MyISAM';
                $table->charset = 'latin1';
                $table->collation = 'latin1_swedish_ci';

                $table->increments('id');
                $table->unsignedInteger('permuta_id');
                $table->string('acao', 80);
                $table->longText('dados_anteriores')->nullable();
                $table->longText('dados_novos')->nullable();
                $table->string('usuario', 100)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('permuta_id', 'idx_permuta_hist');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('permuta_historicos');
        Schema::dropIfExists('permutas');
    }
}
