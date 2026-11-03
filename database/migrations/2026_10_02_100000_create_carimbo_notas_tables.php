<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCarimboNotasTables extends Migration
{
    public function up()
    {
        // um lote = um envio de varias notas de uma vez
        Schema::create('carimbo_lotes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();
        });

        Schema::create('carimbo_notas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('lote_id');
            $table->unsignedBigInteger('ca_cod');
            $table->string('obra', 120);
            $table->date('data_carimbo');
            $table->string('quantidade', 2)->default('C');
            $table->string('quantidade_obs', 120)->nullable();
            $table->string('nota', 2)->default('C');
            $table->string('nota_obs', 120)->nullable();
            $table->string('qualidade', 2)->default('C');
            $table->string('qualidade_obs', 120)->nullable();
            $table->string('nome_original', 255);
            $table->string('arquivo_original', 255);
            $table->string('arquivo_carimbado', 255)->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->timestamps();

            $table->index('lote_id', 'idx_cn_lote');
            $table->index('ca_cod', 'idx_cn_ca');
            $table->index('data_carimbo', 'idx_cn_data');
        });
    }

    public function down()
    {
        Schema::dropIfExists('carimbo_notas');
        Schema::dropIfExists('carimbo_lotes');
    }
}
