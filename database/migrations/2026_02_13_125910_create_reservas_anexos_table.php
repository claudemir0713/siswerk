<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReservasAnexosTable extends Migration
{
    public function up()
    {
        Schema::create('reservas_anexos', function (Blueprint $table) {
            $table->id();
            $table->integer('reserva_id')->index();
            $table->string('titulo',200)->nullable();
            $table->string('anexo',255)->nullable();
            $table->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('reservas_anexos');
    }
}
