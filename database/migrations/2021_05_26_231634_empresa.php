<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Empresa extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('empresa', function (Blueprint $table) {
            $table->increments('id');
            $table->string('cnpj',20)->nullable();
            $table->string('insc_est',20)->nullable();
            $table->string('razao',255)->nullable();
            $table->string('fantasia',255)->nullable();
            $table->string('cep',15)->nullable();
            $table->string('endereco',255)->nullable();
            $table->string('bairro',50)->nullable();
            $table->string('uf',2)->nullable();
            $table->string('cidade',100)->nullable();
            $table->string('pais',50)->nullable();
            $table->string('telefone',100)->nullable();
            $table->string('email',255)->nullable();
            $table->string('logo',255)->nullable();
            $table->string('representante_legal',255)->nullable();
            $table->double('perc_lucro');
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
        Schema::dropIfExists('empresa');
    }
}
