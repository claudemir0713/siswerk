<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateContratoFinanceiroTable extends Migration
{
    public function up()
    {
        Schema::create('contrato_financeiro', function (Blueprint $table) {
            $table->id();
            $table->integer('contrato_id')->index()->nullable();
            $table->integer('tipo_pagamento_id')->index()->nullable();
            $table->date('data_compe')->nullable();
            $table->date('data_vencimento')->nullable();
            $table->double('valor')->nullable();
            $table->double('valor_cub')->nullable();
            $table->integer('moeda_id')->index()->nullable();
            $table->double('valor_moeda')->nullable();
            $table->longText('obs')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('contrato_financeiro');
    }
}
