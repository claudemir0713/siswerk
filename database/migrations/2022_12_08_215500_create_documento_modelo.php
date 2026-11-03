<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDocumentoModelo extends Migration
{

    public function up()
    {
        Schema::create('documento_modelo', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('descricao',100)->nullable();
            $table->string('tamanho',50)->nullable();
            $table->string('tipo',255)->nullable();
            $table->string('botaoCor',255)->nullable();
            $table->string('botaoImagem',255)->nullable();
            $table->integer('ordem')->default(0);
            $table->integer('margin_left')->default(0);
            $table->integer('margin_rigth')->default(0);
            $table->integer('margin_top')->default(0);
            $table->integer('margin_bottom')->default(0);
            $table->integer('margin_header')->default(0);
            $table->integer('margin_footer')->default(0);
            $table->string('informa_filial',1)->default('N');

            $table->longText('modelo')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('documento_modelo');
    }
}
