<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReservaContratosTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('reservas_contrato', function (Blueprint $table) {
            $table->id();
            $table->integer('reserva_id')->index();
            $table->date('data')->nullable();
            $table->string('nr_contrato',50)->nullable();
            $table->longText('contrato')->nullable();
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
        Schema::dropIfExists('reservas_contrato');
    }
}
