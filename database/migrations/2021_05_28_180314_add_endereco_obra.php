<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddEnderecoObra extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('Ca', function($table) {
            $table->integer('contrato_id')->index();
            $table->string('cep',15)->nullable();
            $table->string('uf',2)->nullable();
            $table->string('cidade',255)->nullable();
            $table->string('endereco',255)->nullable();
            $table->string('bairro',255)->nullable();
            $table->string('cnpj',50)->nullable();
            $table->string('nome_obra',255)->nullable();
            $table->string('incorporacao',255)->nullable();
            $table->date('prev_conclusao')->nullable();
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
        //
    }
}
