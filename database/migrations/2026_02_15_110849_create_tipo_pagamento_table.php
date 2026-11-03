<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTipoPagamentoTable extends Migration
{
    public function up()
    {
        Schema::create('tipo_pagamento', function (Blueprint $table) {
            $table->id();
            $table->string('descricao',100)->nullable();
            $table->string('tipo',100)->nullable();
            $table->integer('banco_id')->index()->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('tipo_pagamento');
    }
}
