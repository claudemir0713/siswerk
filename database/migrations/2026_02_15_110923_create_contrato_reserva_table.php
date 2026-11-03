<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateContratoReservaTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('contrato_reserva', function (Blueprint $table) {
            $table->id();
            $table->integer('contrato_id')->index()->nullable();
            $table->integer('reserva_id')->index()->nullable();
            $table->double('valor_negociado')->nullable();
            $table->double('valor_cub')->nullable();
            $table->double('valor_moeda')->nullable();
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
        Schema::dropIfExists('contrato_reserva');
    }
}
