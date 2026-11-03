<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateContratoTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('contrato', function (Blueprint $table) {
            $table->id();
            $table->integer('nr')->nullable();
            $table->integer('ano')->nullable();
            $table->integer('cliente_id')->index()->nullable();
            $table->string('tipo',1)->nullable();
            $table->string('cliente',255)->nullable();
            $table->string('cpf_cnpj',255)->nullable();
            $table->string('endereco',255)->nullable();
            $table->string('estado_civil',100)->nullable();
            $table->string('representante_legal',255)->nullable();
            $table->double('valor_contrato')->nullable();
            $table->integer('indice_correcao_id')->index()->nullable();
            $table->double('cotacao')->nullable();
            $table->double('valor_moeda')->nullable();
            $table->date('data_contrato')->nullable();
            $table->integer('indice_correcao_entrega_id')->index()->nullable();
            $table->date('data_entrega')->nullable();
            $table->date('data_assinatura')->nullable();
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
        Schema::dropIfExists('contrato');
    }
}
