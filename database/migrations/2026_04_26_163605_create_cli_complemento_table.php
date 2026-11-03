<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCliComplementoTable extends Migration
{
    public function up()
    {
        Schema::create('cli_complemento', function (Blueprint $table) {
            $table->id();
            $table->integer('cli_cod')->index();
            $table->string('nome',255)->nullable();
            $table->date('data_nascimento')->nullable();
            $table->string('naturalidade',100)->nullable();
            $table->string('profissao',100)->nullable();
            $table->string('cpf',50)->nullable();
            $table->string('ci',100)->nullable();
            $table->string('cnh',100)->nullable();
            $table->string('estado_civil',100)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('cli_complemento');
    }
}
