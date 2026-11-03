<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CriaDiario extends Migration
{
    public function up()
    {
        Schema::create('diarioObra', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('cod_cc')->nullable();
            $table->string('no_apto',30)->nullable();
            $table->longText('texto')->nullable();
            $table->string('anexo',255)->nullable();

            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('diarioObra');
    }

}
